<?php

namespace App\Domains\Operations;

use App\Domains\Subscription\TenantEntitlements;
use App\Support\PageSize;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashShifts
{
    public function __construct(
        private CashAccess $access,
        private CashLedger $ledger,
        private TenantEntitlements $entitlements,
    ) {}

    public function hasGatewayAwaiting(int $merchant): bool
    {
        return DB::table('sales_orders as o')->join('gateway_payments as g', 'g.order_id', '=', 'o.id')
            ->where('o.merchant_id', $merchant)->where('o.payment_status', 'pending')->where('o.status', 'awaiting_verification')->where('g.status', 'paid')->exists();
    }

    public function index(Request $request, int $merchant): JsonResponse
    {
        $active = $this->access->merchant($request, $merchant);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $manager = $this->access->allows($request, $merchant, 'merchant.settings.manage');
        $history = $this->shifts($merchant);
        if (! $manager) {
            $history->where('user_id', $request->user()->id);
        }
        $records = $history->orderByDesc('id')->paginate(PageSize::get());
        $records->through(fn (object $shift) => $this->view($request, $shift, $manager, false));
        $current = $this->shifts($merchant)->where('active_user_id', $request->user()->id)->first();

        return response()->json([
            'current' => $current ? $this->view($request, $current, $manager) : null,
            'history' => $records,
            'timezone' => $active->timezone,
            'can_open' => $this->entitlements->catalogWritable($active->tenant_id) || $this->hasGatewayAwaiting($merchant),
        ]);
    }

    public function show(Request $request, int $merchant, int $shift): JsonResponse
    {
        $this->access->merchant($request, $merchant);
        $manager = $this->access->allows($request, $merchant, 'merchant.settings.manage');
        $record = $this->shifts($merchant)->where('id', $shift)->firstOrFail();
        abort_unless((int) $record->user_id === $request->user()->id || $manager, 403);

        return response()->json($this->view($request, $record, $manager));
    }

    public function store(Request $request, int $merchant): JsonResponse
    {
        $this->access->merchant($request, $merchant);
        $data = $request->validate([
            'request_id' => ['required', CashAmounts::REQUEST_KEY],
            'name' => ['required', 'string', 'max:80'],
            'opening_amount' => ['required', CashAmounts::RULE],
        ]);
        $opening = CashAmounts::minor($data['opening_amount']);
        $hash = $this->fingerprint($request, ['action' => 'open', 'name' => $data['name'], 'opening_minor' => $opening]);

        return DB::transaction(function () use ($request, $merchant, $data, $opening, $hash): JsonResponse {
            $active = $this->access->lock($request, $merchant);
            [$id, $created] = $this->start($request, $active, $data['name'], $opening, $data['request_id'], $hash);
            $record = $this->shifts($merchant)->where('id', $id)->firstOrFail();

            return response()->json($this->view($request, $record, false), $created ? 201 : 200);
        }, attempts: 3);
    }

    public function close(Request $request, int $merchant, int $shift): JsonResponse
    {
        $this->access->merchant($request, $merchant);
        $data = $request->validate([
            'request_id' => ['required', CashAmounts::REQUEST_KEY],
            'actual_amount' => ['required', CashAmounts::RULE],
            'notes' => ['nullable', 'string', 'max:2000'],
            'next_shift' => ['nullable', 'array:name,opening_amount'],
            'next_shift.name' => ['required_with:next_shift', 'string', 'max:80'],
            'next_shift.opening_amount' => ['required_with:next_shift', CashAmounts::RULE],
        ]);
        $actual = CashAmounts::minor($data['actual_amount']);
        $next = isset($data['next_shift']) ? [
            'name' => $data['next_shift']['name'],
            'opening_minor' => CashAmounts::minor($data['next_shift']['opening_amount']),
        ] : null;
        $notes = $data['notes'] ?? null;
        $hash = $this->fingerprint($request, ['shift' => $shift, 'actual' => $actual, 'next' => $next, 'notes' => $notes]);

        return DB::transaction(function () use ($request, $merchant, $shift, $data, $actual, $next, $notes, $hash): JsonResponse {
            $active = $this->access->lock($request, $merchant);
            $record = $this->shifts($merchant)->where('id', $shift)->lockForUpdate()->firstOrFail();
            $manager = $this->access->allows($request, $merchant, 'merchant.settings.manage');
            $owner = (int) $record->user_id === $request->user()->id;
            abort_unless($owner || $manager, 403);
            if ($record->closed_at !== null) {
                abort_unless($record->close_request_id === $data['request_id'] && $record->close_request_hash === $hash, 409, 'Shift sudah ditutup.');

                return response()->json($this->view($request, $record, $manager));
            }
            abort_if($next !== null && ! $owner, 403, 'Ganti shift berlaku untuk shift Anda sendiri.');
            $summary = $this->ledger->summary($record);
            DB::table('cashier_shifts')->where('id', $shift)->update([
                'closed_at' => now('UTC'), 'active_user_id' => null,
                'closed_by' => $request->user()->id, 'closed_by_name' => $request->user()->name,
                'actual_minor' => $actual, 'difference_minor' => $actual - $summary['expected_cash_minor'],
                'notes' => $notes, 'closing_summary' => json_encode($summary, JSON_THROW_ON_ERROR),
                'close_request_id' => $data['request_id'], 'close_request_hash' => $hash,
            ]);
            if ($next !== null) {
                $nextKey = substr(hash('sha256', 'next:'.$data['request_id']), 0, 32);
                $nextHash = $this->fingerprint($request, ['action' => 'next', 'from' => $shift, ...$next]);
                [$nextId] = $this->start($request, $active, $next['name'], $next['opening_minor'], $nextKey, $nextHash);
                DB::table('cashier_shifts')->where('id', $shift)->update(['next_shift_id' => $nextId]);
            }

            return response()->json($this->view($request, $this->shifts($merchant)->where('id', $shift)->firstOrFail(), $manager));
        }, attempts: 3);
    }

    private function start(Request $request, object $merchant, string $name, int $opening, string $key, string $hash): array
    {
        $existing = DB::table('cashier_shifts')->where('merchant_id', $merchant->id)->where('request_id', $key)->first();
        if ($existing !== null) {
            abort_unless($existing->request_hash === $hash, 409, 'Kunci permintaan sudah digunakan.');

            return [(int) $existing->id, false];
        }
        abort_if(DB::table('cashier_shifts')->where('merchant_id', $merchant->id)
            ->where('active_user_id', $request->user()->id)->exists(), 409, 'Tutup shift aktif Anda terlebih dahulu.');
        abort_unless($this->entitlements->catalogWritable($merchant->tenant_id) || $this->hasGatewayAwaiting($merchant->id), 403, 'Langganan belum aktif untuk membuka shift.');
        $id = DB::table('cashier_shifts')->insertGetId([
            'merchant_id' => $merchant->id, 'user_id' => $request->user()->id,
            'cashier_name' => $request->user()->name, 'active_user_id' => $request->user()->id,
            'name' => $name, 'opening_minor' => $opening, 'opened_at' => now('UTC'),
            'request_id' => $key, 'request_hash' => $hash,
        ]);

        return [$id, true];
    }

    private function shifts(int $merchant): Builder
    {
        return DB::table('cashier_shifts')->where('merchant_id', $merchant);
    }

    private function fingerprint(Request $request, array $data): string
    {
        return hash('sha256', json_encode(['actor' => $request->user()->id, ...$data], JSON_THROW_ON_ERROR));
    }

    private function view(Request $request, object $shift, bool $manager, bool $includeLiveSummary = true): array
    {
        $summary = $shift->closed_at !== null || $includeLiveSummary ? $this->ledger->summary($shift) : null;
        $owner = (int) $shift->user_id === $request->user()->id;

        return [
            'id' => $shift->id, 'name' => $shift->name, 'cashier_name' => $shift->cashier_name,
            'opened_at' => $shift->opened_at, 'closed_at' => $shift->closed_at,
            'opening_minor' => (int) $shift->opening_minor,
            'actual_minor' => $shift->actual_minor === null ? null : (int) $shift->actual_minor,
            'difference_minor' => $shift->difference_minor === null ? null : (int) $shift->difference_minor,
            'closed_by_name' => $shift->closed_by_name, 'notes' => $shift->notes,
            'next_shift_id' => $shift->next_shift_id,
            'summary' => $summary,
            'can_close' => $shift->closed_at === null && ($owner || $manager),
            'can_rollover' => $shift->closed_at === null && $owner,
        ];
    }
}
