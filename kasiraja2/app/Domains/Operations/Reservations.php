<?php

namespace App\Domains\Operations;

use App\Domains\Platform\PlatformSettings;
use App\Domains\Subscription\TenantEntitlements;
use App\Events\ReservationChanged;
use Carbon\CarbonImmutable as C;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Reservations
{
    public function settings(Request $r, int $merchant)
    {
        app(CashAccess::class)->merchant($r, $merchant, $r->isMethod('GET') ? 'reservations.view' : 'reservations.settings');
        if (! $r->isMethod('GET')) {
            $d = $r->validate(['enabled' => 'required|boolean', 'duration_minutes' => 'required|integer|between:30,360|multiple_of:30', 'grace_minutes' => 'required|integer|between:0,120', 'schedule' => 'required|array|size:7', 'schedule.*.day' => 'required|integer|between:0,6|distinct', 'schedule.*.closed' => 'required|boolean', 'schedule.*.open' => 'required|date_format:H:i', 'schedule.*.close' => 'required|date_format:H:i']);
            foreach ($d['schedule'] as $day) {
                abort_if(! $day['closed'] && $day['close'] <= $day['open'], 422, 'Jam tutup harus setelah jam buka.');
            }DB::table('reservation_settings')->updateOrInsert(['merchant_id' => $merchant], [...$d, 'schedule' => json_encode($d['schedule']), 'updated_at' => now(), 'created_at' => now()]);
        }

        return $this->configuration($merchant);
    }

    public function configuration(int $merchant): array
    {
        $s = DB::table('reservation_settings')->where('merchant_id', $merchant)->first();

        return ['enabled' => (bool) ($s->enabled ?? false), 'duration_minutes' => $s->duration_minutes ?? 90, 'grace_minutes' => $s->grace_minutes ?? 15, 'schedule' => $s ? json_decode($s->schedule, true) : array_map(fn ($day) => ['day' => $day, 'closed' => false, 'open' => '09:00', 'close' => '22:00'], range(0, 6))];
    }

    public function index(Request $r, int $merchant)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'reservations.view');
        $r->validate(['date' => 'nullable|date_format:Y-m-d', 'history' => 'sometimes|boolean']);
        $shop = DB::table('merchants')->find($merchant);
        $q = DB::table('table_reservations')->where('merchant_id', $merchant);
        $history = $r->boolean('history');
        $q->whereIn('status', $history ? ['completed', 'cancelled', 'rejected', 'no_show'] : ['pending', 'confirmed', 'arrived']);
        if ($r->query('date')) {
            $day = C::parse($r->query('date'), $shop->timezone);
            $q->where('starts_at', '>=', $day->utc())->where('starts_at', '<', $day->addDay()->utc());
        }

        return ['reservations' => $q->orderBy('starts_at')->paginate(20), 'tables' => DB::table('dining_tables')->where('merchant_id', $merchant)->whereNull('archived_at')->get(['id', 'name', 'capacity']), 'timezone' => $shop->timezone, 'settings' => $this->configuration($merchant)];
    }

    public function create(Request $r, int $merchant)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'reservations.create');

        return $this->store($r, $merchant);
    }

    private function openForNew(int $merchant): void
    {
        $m = DB::table('merchants')->where('id', $merchant)->whereNull('archived_at')->firstOrFail();
        $sandbox = app(PlatformSettings::class)->sandbox($m->tenant_id);
        abort_if(! $sandbox && app(PlatformSettings::class)->maintaining(), 503, 'Reservasi baru sedang tidak tersedia selama maintenance.');
        abort_unless(app(TenantEntitlements::class)->catalogWritable($m->tenant_id), 403, 'Langganan tidak aktif.');
    }

    private function interval(int $merchant, string $input): array
    {
        $shop = DB::table('merchants')->find($merchant);
        $s = $this->configuration($merchant);
        abort_unless($s['enabled'], 422, 'Reservasi belum diaktifkan toko.');
        $start = C::createFromFormat('!Y-m-d\TH:i', $input, $shop->timezone);
        abort_if($start->lt(C::now($shop->timezone)) || $start->gt(C::now($shop->timezone)->addDays(90)) || (int) $start->format('i') % 30 !== 0, 422, 'Pilih slot 30 menit dalam 90 hari berikutnya.');
        $end = $start->addMinutes($s['duration_minutes']);
        $day = collect($s['schedule'])->firstWhere('day', $start->dayOfWeek);
        abort_if(! $day || $day['closed'] || $start->format('H:i') < $day['open'] || $end->toDateString() !== $start->toDateString() || $end->format('H:i') > $day['close'], 422, 'Jadwal berada di luar jam reservasi.');

        return [$start->utc(), $end->utc()];
    }

    private function table(int $merchant, int $table, int $party, $start, $end, ?int $except = null): void
    {
        $t = DB::table('dining_tables')->where('merchant_id', $merchant)->whereNull('archived_at')->where('id', $table)->lockForUpdate()->firstOrFail();
        abort_if($party > $t->capacity, 422, 'Kapasitas meja tidak cukup.');
        abort_if(DB::table('table_reservations')->where('merchant_id', $merchant)->where('table_id', $table)->whereIn('status', ['confirmed', 'arrived'])->when($except, fn ($q) => $q->where('id', '!=', $except))->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists(), 409, 'Meja sudah dipesan pada waktu tersebut.');
    }

    private function store(Request $r, int $merchant, ?object $customer = null)
    {
        $d = $r->validate(['starts_at' => 'required|date_format:Y-m-d\TH:i', 'party_size' => 'required|integer|between:1,999', 'table_id' => 'nullable|integer|min:1', 'customer_id' => 'nullable|integer|min:1', 'customer_name' => ($customer ? 'sometimes' : 'required').'|string|max:150', 'phone' => 'nullable|string|max:40', 'notes' => 'nullable|string|max:1000']);

        return DB::transaction(function () use ($r, $merchant, $customer, $d) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $this->openForNew($merchant);
            [$start,$end] = $this->interval($merchant, $d['starts_at']);
            if (! $customer && ! empty($d['customer_id'])) {
                $customer = DB::table('customers')->where('merchant_id', $merchant)->whereNull('deleted_at')->whereNull('archived_at')->where('id', $d['customer_id'])->firstOrFail();
            }if (! empty($d['table_id'])) {
                DB::table('dining_tables')->where('merchant_id', $merchant)->whereNull('archived_at')->where('capacity', '>=', $d['party_size'])->where('id', $d['table_id'])->firstOrFail();
            }$id = DB::table('table_reservations')->insertGetId(['merchant_id' => $merchant, 'customer_id' => $customer?->id, 'customer_name' => $customer?->name ?? $d['customer_name'], 'phone' => $customer?->phone ?? ($d['phone'] ?? null), 'table_id' => $d['table_id'] ?? null, 'party_size' => $d['party_size'], 'starts_at' => $start, 'ends_at' => $end, 'notes' => $d['notes'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            $this->event($id, 'pending', $customer ? null : $r->user()?->id);

            return response()->json(DB::table('table_reservations')->find($id), 201);
        });
    }

    public function update(Request $r, int $merchant, int $reservation)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'reservations.manage');

        return $this->transition($r, $merchant, $reservation);
    }

    private function transition(Request $r, int $merchant, int $id, ?object $customer = null)
    {
        $d = $r->validate(['version' => 'required|integer|min:0', 'status' => 'required|in:confirmed,arrived,completed,cancelled,rejected,no_show,reschedule_proposed,proposal_accepted', 'table_id' => 'nullable|integer|min:1', 'starts_at' => 'nullable|date_format:Y-m-d\TH:i', 'reason' => 'nullable|string|max:500']);

        return DB::transaction(function () use ($r, $merchant, $id, $customer, $d) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $o = DB::table('table_reservations')->where('merchant_id', $merchant)->where('id', $id)->when($customer, fn ($q) => $q->where('customer_id', $customer->id))->lockForUpdate()->firstOrFail();
            abort_unless((int) $o->version === $d['version'], 409, 'Reservasi berubah. Muat ulang data.');
            $next = $d['status'];
            if ($next === 'reschedule_proposed') {
                abort_if($customer !== null, 403);
                abort_unless($o->customer_id && in_array($o->status, ['pending', 'confirmed']), 409, 'Usulan jadwal memerlukan reservasi akun pelanggan yang masih aktif.');
                abort_if(empty($d['starts_at']) || empty($d['table_id']) || trim($d['reason'] ?? '') === '', 422, 'Pilih jadwal, meja, dan alasan usulan.');
                $this->openForNew($merchant);
                [$start,$end] = $this->interval($merchant, $d['starts_at']);
                abort_if($start->eq(C::parse($o->starts_at, 'UTC')), 422, 'Pilih waktu pengganti yang berbeda.');
                $this->table($merchant, (int) $d['table_id'], $o->party_size, $start, $end, $id);
                $proposal = ['starts_at' => $start->format('Y-m-d H:i:s'), 'ends_at' => $end->format('Y-m-d H:i:s'), 'table_id' => (int) $d['table_id'], 'reason' => $d['reason'], 'created_at' => now('UTC')->toIso8601String()];
                DB::table('table_reservations')->where('id', $id)->update(['schedule_proposal' => json_encode($proposal), 'version' => $o->version + 1, 'updated_at' => now()]);
                $this->event($id, $next, $r->user()?->id, $d['reason'], ['original_starts_at' => $o->starts_at, 'proposal' => $proposal]);

                return DB::table('table_reservations')->find($id);
            }
            if ($next === 'proposal_accepted') {
                abort_unless($customer && in_array($o->status, ['pending', 'confirmed']), 403);
                $proposal = json_decode($o->schedule_proposal ?? 'null', true);
                abort_unless($proposal, 409, 'Usulan jadwal sudah tidak tersedia.');
                $this->openForNew($merchant);
                $zone = DB::table('merchants')->where('id', $merchant)->value('timezone');
                [$start,$end] = $this->interval($merchant, C::parse($proposal['starts_at'], 'UTC')->setTimezone($zone)->format('Y-m-d\TH:i'));
                $this->table($merchant, (int) $proposal['table_id'], $o->party_size, $start, $end, $id);
                DB::table('table_reservations')->where('id', $id)->update(['starts_at' => $start, 'ends_at' => $end, 'table_id' => $proposal['table_id'], 'status' => 'confirmed', 'schedule_proposal' => null, 'version' => $o->version + 1, 'updated_at' => now()]);
                $this->event($id, 'confirmed', null, 'Pelanggan menyetujui usulan jadwal.', ['original_starts_at' => $o->starts_at, 'accepted_proposal' => $proposal]);

                return DB::table('table_reservations')->find($id);
            }

            $allowed = ['pending' => ['confirmed', 'rejected', 'cancelled'], 'confirmed' => ['confirmed', 'arrived', 'cancelled', 'no_show'], 'arrived' => ['completed']];
            abort_unless(in_array($next, $allowed[$o->status] ?? []), 409, 'Perubahan status tidak tersedia.');
            if ($customer) {
                abort_unless($next === 'cancelled' && in_array($o->status, ['pending', 'confirmed']), 403, 'Reservasi tidak dapat dibatalkan.');
            }if (! $customer && in_array($next, ['cancelled', 'rejected'])) {
                abort_if(trim($d['reason'] ?? '') === '', 422, 'Alasan wajib diisi.');
            }$values = ['schedule_proposal' => null, 'status' => $next, 'version' => $o->version + 1, 'updated_at' => now()];
            if ($next === 'confirmed') {
                abort_if($o->schedule_proposal !== null, 409, 'Tunggu persetujuan pelanggan atas usulan jadwal.');
                $zone = DB::table('merchants')->where('id', $merchant)->value('timezone');
                abort_if($o->customer_id && ! empty($d['starts_at']) && $d['starts_at'] !== C::parse($o->starts_at, 'UTC')->setTimezone($zone)->format('Y-m-d\TH:i'), 409, 'Gunakan usulan jadwal agar pelanggan dapat menyetujuinya.');
                $this->openForNew($merchant);
                [$start,$end] = empty($d['starts_at']) ? [C::parse($o->starts_at, 'UTC'), C::parse($o->ends_at, 'UTC')] : $this->interval($merchant, $d['starts_at']);
                $table = $d['table_id'] ?? $o->table_id;
                abort_unless($table, 422, 'Pilih meja untuk konfirmasi.');
                $this->table($merchant, $table, $o->party_size, $start, $end, $id);
                $values += ['table_id' => $table, 'starts_at' => $start, 'ends_at' => $end];
            }if ($next === 'no_show') {
                abort_if(now('UTC')->lt(C::parse($o->starts_at, 'UTC')->addMinutes($this->configuration($merchant)['grace_minutes'])), 422, 'Masa toleransi belum berakhir.');
            }DB::table('table_reservations')->where('id', $id)->update($values);
            $this->event($id, $next, $customer ? null : $r->user()?->id, $d['reason'] ?? null, $o->schedule_proposal ? ['previous_proposal' => json_decode($o->schedule_proposal, true)] : null);

            return DB::table('table_reservations')->find($id);
        });
    }

    private function event(int $id, string $status, ?int $user, ?string $reason = null, ?array $details = null): void
    {
        DB::table('reservation_events')->insert(['reservation_id' => $id, 'user_id' => $user, 'status' => $status, 'reason' => $reason, 'details' => $details === null ? null : json_encode($details), 'created_at' => now()]);
        $merchant = DB::table('table_reservations')->where('id', $id)->value('merchant_id');
        if (config('broadcasting.default') !== 'null') {
            ReservationChanged::dispatch((int) $merchant, $id);
        }
    }

    private function universal(string $token): object
    {
        $link = app(PublicMenus::class)->resolve($token);
        abort_if($link->table_id !== null, 403, 'Reservasi hanya tersedia melalui menu universal toko.');

        return $link;
    }

    public function availability(Request $r, string $token)
    {
        $link = $this->universal($token);

        return $this->availableTimes($r, $link->merchant_id);
    }

    public function staffAvailability(Request $r, int $merchant)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'reservations.view');

        return $this->availableTimes($r, $merchant);
    }

    private function availableTimes(Request $r, int $merchant): array
    {
        $d = $r->validate(['date' => 'required_without:starts_at|date_format:Y-m-d', 'starts_at' => 'required_without:date|date_format:Y-m-d\TH:i', 'party_size' => 'required|integer|between:1,999']);
        $zone = DB::table('merchants')->where('id', $merchant)->value('timezone');
        $settings = $this->configuration($merchant);
        $tables = DB::table('dining_tables')->where('merchant_id', $merchant)->whereNull('archived_at')->where('capacity', '>=', $d['party_size'])->get(['id', 'name', 'capacity']);
        if (isset($d['starts_at'])) {
            [$start,$end] = $this->interval($merchant, $d['starts_at']);
            $busy = DB::table('table_reservations')->where('merchant_id', $merchant)->whereIn('status', ['confirmed', 'arrived'])->where('starts_at', '<', $end)->where('ends_at', '>', $start)->pluck('table_id')->all();

            return ['tables' => $tables->whereNotIn('id', $busy)->values(), 'settings' => $settings, 'timezone' => $zone];
        }
        $date = C::createFromFormat('!Y-m-d', $d['date'], $zone);
        abort_if($date->lt(C::now($zone)->startOfDay()) || $date->gt(C::now($zone)->startOfDay()->addDays(90)), 422, 'Pilih tanggal dalam 90 hari berikutnya.');
        $day = collect($settings['schedule'])->firstWhere('day', $date->dayOfWeek);
        $result = ['slots' => [], 'tables' => $tables, 'settings' => $settings, 'timezone' => $zone, 'closed' => ! $settings['enabled'] || ! $day || $day['closed']];
        if ($result['closed']) {
            return $result;
        }
        $booked = DB::table('table_reservations')->where('merchant_id', $merchant)->whereIn('status', ['confirmed', 'arrived'])->where('starts_at', '<', $date->addDay()->utc())->where('ends_at', '>', $date->utc())->get(['table_id', 'starts_at', 'ends_at']);
        $start = C::parse($d['date'].' '.$day['open'], $zone);
        $close = C::parse($d['date'].' '.$day['close'], $zone);
        if ((int) $start->format('i') % 30) {
            $start = $start->addMinutes(30 - (int) $start->format('i') % 30);
        }
        for (; $start->addMinutes($settings['duration_minutes'])->lte($close); $start = $start->addMinutes(30)) {
            if ($start->lte(C::now($zone))) {
                continue;
            }
            $end = $start->addMinutes($settings['duration_minutes']);
            $free = $tables->filter(fn ($table) => ! $booked->contains(fn ($b) => (int) $b->table_id === (int) $table->id && C::parse($b->starts_at, 'UTC')->lt($end) && C::parse($b->ends_at, 'UTC')->gt($start)))->values();
            if ($free->isNotEmpty()) {
                $result['slots'][] = ['starts_at' => $start->format('Y-m-d\TH:i'), 'label' => $start->format('H:i'), 'ends_at' => $end->format('H:i'), 'tables' => $free];
            }
        }

        return $result;
    }

    public function customer(Request $r, string $token)
    {
        $l = $this->universal($token);
        $c = app(CustomerAccess::class)->requireCustomer($r, $l->merchant_id);
        if ($r->isMethod('POST')) {
            return $this->store($r, $l->merchant_id, $c);
        }

        $rows = DB::table('table_reservations')->where('merchant_id', $l->merchant_id)->where('customer_id', $c->id)->orderByDesc('starts_at')->paginate(20);

        return response()->json([...$rows->toArray(), 'timezone' => DB::table('merchants')->where('id', $l->merchant_id)->value('timezone'), 'settings' => $this->configuration($l->merchant_id)])->header('Cache-Control', 'private,no-store');
    }

    public function cancel(Request $r, string $token, int $reservation)
    {
        $l = $this->universal($token);

        return $this->transition($r, $l->merchant_id, $reservation, app(CustomerAccess::class)->requireCustomer($r, $l->merchant_id));
    }

    public function detail(Request $r, int $merchant, int $reservation)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'reservations.view');
        $o = DB::table('table_reservations')->where('merchant_id', $merchant)->where('id', $reservation)->firstOrFail();

        $busy = DB::table('table_reservations')->where('merchant_id', $merchant)->where('id', '!=', $reservation)->whereIn('status', ['confirmed', 'arrived'])->where('starts_at', '<', $o->ends_at)->where('ends_at', '>', $o->starts_at)->pluck('table_id');
        $available = DB::table('dining_tables')->where('merchant_id', $merchant)->whereNull('archived_at')->where('capacity', '>=', $o->party_size)->whereNotIn('id', $busy)->get(['id', 'name', 'capacity']);

        return ['available_tables' => $available, 'reservation' => $o, 'events' => DB::table('reservation_events')->where('reservation_id', $reservation)->orderByDesc('id')->get()];
    }
}
