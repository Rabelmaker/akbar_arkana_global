<?php

namespace App\Domains\Operations;

use App\Support\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashEntries
{
    public const CATEGORIES = ['capital', 'repair', 'staff_meal', 'complimentary', 'spoilage', 'utility', 'other'];

    public function __construct(private CashAccess $access, private CashLedger $ledger) {}

    public function index(Request $request, int $merchant): JsonResponse
    {
        $active = $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:150'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $localNow = CarbonImmutable::now($active->timezone);
        $date = $data['date'] ?? $localNow->toDateString();
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, $active->timezone);
        $query = $this->entries($merchant)->where('cashflow_entries.occurred_at', '>=', $start->utc())
            ->where('cashflow_entries.occurred_at', '<', $start->addDay()->utc());
        $totals = $this->ledger->totals(clone $query);
        if (! empty($data['search'])) {
            $query->where('cashflow_entries.title', 'like', '%'.$data['search'].'%');
        }
        $records = $query->leftJoin('cashier_shifts as shift', 'shift.id', '=', 'cashflow_entries.shift_id')
            ->select($this->fields())->addSelect('shift.name as shift_name', 'shift.closed_at as shift_closed_at')
            ->orderByDesc('cashflow_entries.occurred_at')->orderByDesc('cashflow_entries.id')->paginate(PageSize::get());
        $records->through(fn (object $entry) => $this->view($entry));

        return response()->json([
            'entries' => $records, 'totals' => $totals, 'date' => $date, 'timezone' => $active->timezone,
            'local_now' => $localNow->format('Y-m-d\TH:i'),
            'active_shifts' => DB::table('cashier_shifts')->where('merchant_id', $merchant)->whereNull('closed_at')
                ->orderBy('id')->get(['id', 'name', 'cashier_name']),
        ]);
    }

    public function store(CashEntryRequest $request, int $merchant): JsonResponse
    {
        return $this->save($request, $merchant);
    }

    public function update(CashEntryRequest $request, int $merchant, int $entry): JsonResponse
    {
        return $this->save($request, $merchant, $entry);
    }

    private function save(CashEntryRequest $request, int $merchant, ?int $replaces = null): JsonResponse
    {
        $active = $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        $data = $request->validated();
        $amount = CashAmounts::minor($data['amount']);
        if ($amount === 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal harus lebih dari nol.']);
        }
        $occurred = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['occurred_at'], $active->timezone)->utc();
        $values = [
            'merchant_id' => $merchant, 'shift_id' => $data['shift_id'] ?? null,
            'user_id' => $request->user()->id, 'user_name' => $request->user()->name,
            'title' => $data['title'], 'direction' => $data['direction'], 'method' => $data['method'],
            'category' => $data['category'], 'amount_minor' => $amount, 'notes' => $data['notes'] ?? null,
            'occurred_at' => $occurred->toDateTimeString(), 'replaces_id' => $replaces,
        ];
        $fingerprint = $values;
        unset($fingerprint['user_name']);
        $hash = hash('sha256', json_encode([...$fingerprint, 'reason' => $data['reason'] ?? null], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $merchant, $data, $values, $hash, $replaces): JsonResponse {
            $this->access->lock($request, $merchant, 'merchant.settings.manage');
            $existing = $this->entries($merchant)->where('request_id', $data['request_id'])->first();
            if ($existing !== null) {
                abort_unless($existing->request_hash === $hash, 409, 'Kunci permintaan sudah digunakan.');

                return response()->json($this->record($merchant, $existing->id));
            }
            $this->checkShift($merchant, $values['shift_id']);
            $previous = null;
            if ($replaces !== null) {
                $previous = $this->entries($merchant)->where('id', $replaces)->lockForUpdate()->firstOrFail();
                abort_unless($previous->source === 'manual', 409, 'Pembayaran POS dikoreksi melalui pesanan.');
                abort_if($previous->voided_at !== null, 409, 'Catatan sudah dibatalkan atau dikoreksi.');
                $this->checkShift($merchant, $previous->shift_id);
                $this->entries($merchant)->where('id', $replaces)->update($this->voidValues($request, $data['reason']));
            }
            $id = DB::table('cashflow_entries')->insertGetId([
                ...$values, 'created_at' => now('UTC'), 'request_id' => $data['request_id'], 'request_hash' => $hash,
            ]);
            foreach (array_unique(array_filter([$previous?->shift_id, $values['shift_id']])) as $shift) {
                $this->ledger->checkBalance((int) $shift);
            }

            return response()->json($this->record($merchant, $id), 201);
        }, attempts: 3);
    }

    public function void(Request $request, int $merchant, int $entry): JsonResponse
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        $data = $request->validate([
            'request_id' => ['required', CashAmounts::REQUEST_KEY],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($request, $merchant, $entry, $data): JsonResponse {
            $this->access->lock($request, $merchant, 'merchant.settings.manage');
            $record = $this->entries($merchant)->where('id', $entry)->lockForUpdate()->firstOrFail();
            abort_unless($record->source === 'manual', 409, 'Pembayaran POS dikoreksi melalui pesanan.');
            if ($record->voided_at !== null) {
                abort_unless($record->void_request_id === $data['request_id'] && $record->void_reason === $data['reason']
                    && (int) $record->voided_by === $request->user()->id, 409, 'Catatan sudah dibatalkan atau dikoreksi.');

                return response()->json($this->record($merchant, $entry));
            }
            $this->checkShift($merchant, $record->shift_id);
            $this->entries($merchant)->where('id', $entry)->update([
                ...$this->voidValues($request, $data['reason']), 'void_request_id' => $data['request_id'],
            ]);
            if ($record->shift_id !== null) {
                $this->ledger->checkBalance((int) $record->shift_id);
            }

            return response()->json($this->record($merchant, $entry));
        }, attempts: 3);
    }

    private function checkShift(int $merchant, ?int $shift): void
    {
        if ($shift === null) {
            return;
        }
        $record = DB::table('cashier_shifts')->where('merchant_id', $merchant)->where('id', $shift)->firstOrFail();
        abort_if($record->closed_at !== null, 409, 'Shift sudah ditutup. Catat penyesuaian pada shift aktif atau di luar shift.');
    }

    private function voidValues(Request $request, string $reason): array
    {
        return [
            'voided_at' => now('UTC'), 'voided_by' => $request->user()->id,
            'voided_by_name' => $request->user()->name, 'void_reason' => $reason,
        ];
    }

    private function entries(int $merchant): Builder
    {
        return DB::table('cashflow_entries')->where('cashflow_entries.merchant_id', $merchant);
    }

    private function fields(): array
    {
        return array_map(fn (string $field) => 'cashflow_entries.'.$field, [
            'id', 'shift_id', 'title', 'direction', 'method', 'category', 'amount_minor',
            'notes', 'occurred_at', 'created_at', 'user_name', 'replaces_id',
            'voided_at', 'voided_by_name', 'void_reason', 'source', 'order_id',
        ]);
    }

    private function record(int $merchant, int $entry): array
    {
        $record = $this->entries($merchant)->where('cashflow_entries.id', $entry)
            ->leftJoin('cashier_shifts as shift', 'shift.id', '=', 'cashflow_entries.shift_id')
            ->select($this->fields())->addSelect('shift.name as shift_name', 'shift.closed_at as shift_closed_at')->firstOrFail();

        return $this->view($record);
    }

    private function view(object $entry): array
    {
        return [...(array) $entry, 'amount_minor' => (int) $entry->amount_minor,
            'can_edit' => $entry->source === 'manual' && $entry->voided_at === null && $entry->shift_closed_at === null];
    }
}
