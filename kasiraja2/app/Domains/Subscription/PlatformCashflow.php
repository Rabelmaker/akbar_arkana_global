<?php

namespace App\Domains\Subscription;

use App\Domains\Operations\CashAmounts;
use App\Support\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlatformCashflow
{
    public const CATEGORIES = ['capital', 'hosting', 'ai_api', 'payroll', 'marketing', 'office', 'tax', 'other'];

    private function authorize(Request $request): void
    {
        abort_unless($request->user()?->is_platform_admin, 403);
    }

    public function index(Request $request)
    {
        $this->authorize($request);
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'include_demo' => ['nullable', 'boolean'], 'search' => ['nullable', 'string', 'max:150'], 'page' => ['nullable', 'integer', 'min:1']]);
        $now = CarbonImmutable::now(config('platform.timezone'));
        $date = $data['date'] ?? $now->toDateString();
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, $now->timezone)->utc();
        $end = $start->addDay();
        $includeDemo = false; // Accept the legacy flag, but never mix demo fixtures into business cashflow.

        return DB::transaction(function () use ($data, $date, $start, $end, $now, $includeDemo, $request) {
            $manual = $this->manual()->where('m.occurred_at', '>=', $start)->where('m.occurred_at', '<', $end)->when(! $includeDemo, fn ($q) => $q->where('m.is_demo', false));
            $automatic = DB::table('platform_subscription_events as e')->join('tenants as t', 't.id', '=', 'e.tenant_id')->join('users as owner', 'owner.id', '=', 't.owner_id')
                ->where('t.is_sandbox', false)->where('e.kind', 'payment_verified')->where('e.created_at', '>=', $start)->where('e.created_at', '<', $end)
                ->when(! $includeDemo, fn ($q) => $q->where('owner.is_demo_account', false))
                ->selectRaw("e.id, 'subscription' as source, 'Pembayaran langganan' as title, 'in' as direction, 'manual_verification' as method, 'subscription' as category,
                    e.amount_minor, e.created_at as occurred_at, e.actor_name, e.notes, e.reference, t.name as tenant_name, owner.is_demo_account as is_demo,
                    NULL as voided_at, NULL as void_reason, NULL as voided_by_name, NULL as replaces_id");
            $query = DB::query()->fromSub($manual->unionAll($automatic), 'ledger');
            $totals = (clone $query)->whereNull('voided_at')->selectRaw("COALESCE(SUM(CASE WHEN direction = 'in' THEN amount_minor ELSE 0 END), 0) as income_minor, COALESCE(SUM(CASE WHEN direction = 'out' THEN amount_minor ELSE 0 END), 0) as expense_minor")->first();
            $income = (int) $totals->income_minor;
            $expense = (int) $totals->expense_minor;
            $rows = $query->when($data['search'] ?? '', fn ($q, $term) => $q->where(fn ($q) => $q->where('title', 'like', '%'.$term.'%')->orWhere('tenant_name', 'like', '%'.$term.'%')->orWhere('reference', 'like', '%'.$term.'%')))
                ->orderByDesc('occurred_at')->orderBy('source')->orderByDesc('id');
            if ($request->boolean('export')) {
                return response()->streamDownload(function()use($rows){
                    $out=fopen('php://output','w');
                    fwrite($out,"\xEF\xBB\xBF");
                    fputcsv($out,['ID','Sumber','Catatan','Waktu UTC','Arah','Nominal minor','Referensi'],',','"','');
                    foreach($rows->cursor() as $row){
                        $cells=[$row->id,$row->source,$row->title,$row->occurred_at,$row->direction,$row->amount_minor,$row->reference];
                        $cells=array_map(fn($v)=>preg_match('/^[\s]*[=+@-]/u',(string)$v)?"'".$v:$v,$cells);
                        fputcsv($out,$cells,',','"','');
                    }
                    fclose($out);
                },'cashflow-'.$date.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
            }
            $rows=$rows->paginate(PageSize::get());

            return response()->json(['entries' => $rows, 'totals' => ['income_minor' => $income, 'expense_minor' => $expense, 'net_minor' => $income - $expense], 'date' => $date, 'timezone' => $now->timezoneName,
                'local_now' => $now->format('Y-m-d\TH:i'), 'include_demo' => $includeDemo, 'demo_actor' => (bool) $request->user()->is_demo_account])->header('Cache-Control', 'no-store');
        });
    }

    public function store(Request $request, ?int $entry = null)
    {
        $this->authorize($request);
        $data = $request->validate(['request_key' => ['required', CashAmounts::REQUEST_KEY], 'title' => ['required', 'string', 'max:150'], 'amount' => ['required', CashAmounts::RULE],
            'direction' => ['required', Rule::in(['in', 'out'])], 'method' => ['required', Rule::in(['cash', 'transfer'])], 'category' => ['required', Rule::in(self::CATEGORIES)],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'], 'notes' => ['nullable', 'string', 'max:1000'], 'reason' => [$entry ? 'required' : 'nullable', 'string', 'max:255']]);
        $amount = CashAmounts::minor($data['amount']);
        if ($amount === 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal harus lebih dari nol.']);
        }
        $values = ['title' => $data['title'], 'amount_minor' => $amount, 'direction' => $data['direction'], 'method' => $data['method'], 'category' => $data['category'],
            'notes' => $data['notes'] ?? null, 'user_id' => $request->user()->id, 'user_name' => $request->user()->name, 'is_demo' => (bool) $request->user()->is_demo_account, 'replaces_id' => $entry,
            'occurred_at' => CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['occurred_at'], config('platform.timezone'))->utc()->toDateTimeString()];
        $fingerprint = $values;
        unset($fingerprint['user_name']);
        $hash = hash('sha256', json_encode([...$fingerprint, 'reason' => $data['reason'] ?? null], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $data, $values, $hash, $entry) {
            $this->lock();
            $existing = DB::table('platform_cash_entries')->where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless($existing->request_hash === $hash, 409, 'Kunci pengiriman sudah dipakai untuk data berbeda.');

                return response()->json($this->record($existing->id));
            }
            $record = $entry ? DB::table('platform_cash_entries')->where('id', $entry)->lockForUpdate()->first() : null;
            abort_if($entry && ! $record, 404);
            abort_if($record && $record->source !== 'manual', 409, 'Pengeluaran otomatis dikelola dari sumbernya.');
            abort_if($record?->voided_at, 409, 'Catatan sudah dibatalkan atau dikoreksi.');
            if ($record) {
                $values['is_demo'] = (bool) $record->is_demo;
                $this->voidRecord($request, $entry, $data['request_key'], $data['reason']);
            }
            $id = DB::table('platform_cash_entries')->insertGetId([...$values, 'request_key' => $data['request_key'], 'request_hash' => $hash, 'created_at' => now()]);

            return response()->json($this->record($id), 201);
        }, 3);
    }

    public function void(Request $request, int $entry)
    {
        $this->authorize($request);
        $data = $request->validate(['request_key' => ['required', CashAmounts::REQUEST_KEY], 'reason' => ['required', 'string', 'max:255']]);

        return DB::transaction(function () use ($request, $entry, $data) {
            $this->lock();
            $record = DB::table('platform_cash_entries')->where('id', $entry)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_if($record->source !== 'manual', 409, 'Pengeluaran otomatis dikelola dari sumbernya.');
            if ($record->voided_at) {
                abort_unless($record->void_request_key === $data['request_key'] && $record->void_reason === $data['reason'] && (int) $record->voided_by === $request->user()->id, 409, 'Catatan sudah dibatalkan atau dikoreksi.');
            } else {
                $this->voidRecord($request, $entry, $data['request_key'], $data['reason']);
            }

            return response()->json($this->record($entry));
        }, 3);
    }

    public function show(Request $request, int $entry)
    {
        $this->authorize($request);
        $record = $this->record($entry);
        $next = DB::table('platform_cash_entries')->where('replaces_id', $entry)->value('id');

        return response()->json(['entry' => $record, 'previous' => $record->replaces_id ? $this->record($record->replaces_id) : null, 'next' => $next ? $this->record($next) : null])->header('Cache-Control', 'no-store');
    }

    private function lock(): void
    {
        DB::table('subscription_plans')->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function voidRecord(Request $request, int $entry, string $key, string $reason): void
    {
        abort_if(DB::table('platform_cash_entries')->where('void_request_key', $key)->exists(), 409, 'Kunci pembatalan sudah dipakai.');
        DB::table('platform_cash_entries')->where('id', $entry)->update(['voided_at' => now(), 'voided_by' => $request->user()->id, 'voided_by_name' => $request->user()->name, 'void_reason' => $reason, 'void_request_key' => $key]);
    }

    private function manual(): Builder
    {
        return DB::table('platform_cash_entries as m')->selectRaw('m.id, m.source, m.title, m.direction, m.method, m.category, m.amount_minor, m.occurred_at, m.user_name as actor_name, m.notes,
            NULL as reference, NULL as tenant_name, m.is_demo, m.voided_at, m.void_reason, m.voided_by_name, m.replaces_id');
    }

    private function record(int $id): object
    {
        return $this->manual()->where('m.id', $id)->firstOrFail();
    }
}
