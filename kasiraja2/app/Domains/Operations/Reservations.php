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
        $d = $r->validate(['version' => 'required|integer|min:0', 'status' => 'required|in:confirmed,arrived,completed,cancelled,rejected,no_show', 'table_id' => 'nullable|integer|min:1', 'starts_at' => 'nullable|date_format:Y-m-d\TH:i', 'reason' => 'nullable|string|max:500']);

        return DB::transaction(function () use ($r, $merchant, $id, $customer, $d) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $o = DB::table('table_reservations')->where('merchant_id', $merchant)->where('id', $id)->when($customer, fn ($q) => $q->where('customer_id', $customer->id))->lockForUpdate()->firstOrFail();
            abort_unless((int) $o->version === $d['version'], 409, 'Reservasi berubah. Muat ulang data.');
            $next = $d['status'];
            $allowed = ['pending' => ['confirmed', 'rejected', 'cancelled'], 'confirmed' => ['confirmed', 'arrived', 'cancelled', 'no_show'], 'arrived' => ['completed']];
            abort_unless(in_array($next, $allowed[$o->status] ?? []), 409, 'Perubahan status tidak tersedia.');
            if ($customer) {
                abort_unless($next === 'cancelled' && in_array($o->status, ['pending', 'confirmed']), 403, 'Reservasi tidak dapat dibatalkan.');
            }if (! $customer && in_array($next, ['cancelled', 'rejected'])) {
                abort_if(trim($d['reason'] ?? '') === '', 422, 'Alasan wajib diisi.');
            }$values = ['status' => $next, 'version' => $o->version + 1, 'updated_at' => now()];
            if ($next === 'confirmed') {
                $this->openForNew($merchant);
                [$start,$end] = empty($d['starts_at']) ? [C::parse($o->starts_at, 'UTC'), C::parse($o->ends_at, 'UTC')] : $this->interval($merchant, $d['starts_at']);
                $table = $d['table_id'] ?? $o->table_id;
                abort_unless($table, 422, 'Pilih meja untuk konfirmasi.');
                $this->table($merchant, $table, $o->party_size, $start, $end, $id);
                $values += ['table_id' => $table, 'starts_at' => $start, 'ends_at' => $end];
            }if ($next === 'no_show') {
                abort_if(now('UTC')->lt(C::parse($o->starts_at, 'UTC')->addMinutes($this->configuration($merchant)['grace_minutes'])), 422, 'Masa toleransi belum berakhir.');
            }DB::table('table_reservations')->where('id', $id)->update($values);
            $this->event($id, $next, $customer ? null : $r->user()?->id, $d['reason'] ?? null);

            return DB::table('table_reservations')->find($id);
        });
    }

    private function event(int $id, string $status, ?int $user, ?string $reason = null): void
    {
        DB::table('reservation_events')->insert(['reservation_id' => $id, 'user_id' => $user, 'status' => $status, 'reason' => $reason, 'created_at' => now()]);
        $merchant = DB::table('table_reservations')->where('id', $id)->value('merchant_id');
        if (config('broadcasting.default') !== 'null') {
            ReservationChanged::dispatch((int) $merchant, $id);
        }
    }

    public function availability(Request $r, string $token)
    {
        $l = app(PublicMenus::class)->resolve($token);
        $d = $r->validate(['starts_at' => 'required|date_format:Y-m-d\TH:i', 'party_size' => 'required|integer|between:1,999']);
        [$start,$end] = $this->interval($l->merchant_id, $d['starts_at']);
        $busy = DB::table('table_reservations')->where('merchant_id', $l->merchant_id)->whereIn('status', ['confirmed', 'arrived'])->where('starts_at', '<', $end)->where('ends_at', '>', $start)->pluck('table_id');

        return ['tables' => DB::table('dining_tables')->where('merchant_id', $l->merchant_id)->whereNull('archived_at')->where('capacity', '>=', $d['party_size'])->whereNotIn('id', $busy)->get(['id', 'name', 'capacity']), 'settings' => $this->configuration($l->merchant_id), 'timezone' => DB::table('merchants')->where('id', $l->merchant_id)->value('timezone')];
    }

    public function customer(Request $r, string $token)
    {
        $l = app(PublicMenus::class)->resolve($token);
        $c = app(CustomerAccess::class)->requireCustomer($r, $l->merchant_id);
        if ($r->isMethod('POST')) {
            return $this->store($r, $l->merchant_id, $c);
        }

        $rows = DB::table('table_reservations')->where('merchant_id', $l->merchant_id)->where('customer_id', $c->id)->orderByDesc('starts_at')->paginate(20);

        return response()->json([...$rows->toArray(), 'timezone' => DB::table('merchants')->where('id', $l->merchant_id)->value('timezone'), 'settings' => $this->configuration($l->merchant_id)])->header('Cache-Control', 'private,no-store');
    }

    public function cancel(Request $r, string $token, int $reservation)
    {
        $l = app(PublicMenus::class)->resolve($token);

        return $this->transition($r, $l->merchant_id, $reservation, app(CustomerAccess::class)->requireCustomer($r, $l->merchant_id));
    }

    public function detail(Request $r, int $merchant, int $reservation)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'reservations.view');
        $o = DB::table('table_reservations')->where('merchant_id', $merchant)->where('id', $reservation)->firstOrFail();

        return ['reservation' => $o, 'events' => DB::table('reservation_events')->where('reservation_id', $reservation)->orderByDesc('id')->get()];
    }
}
