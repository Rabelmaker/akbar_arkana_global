<?php

namespace App\Domains\Operations;

use App\Domains\Catalog\CatalogAccess;
use App\Support\PageSize;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryMovements
{
    public function __construct(private CatalogAccess $access) {}

    public function index(Request $request, int $merchant, int $item): JsonResponse
    {
        $this->access->tenant($request, $merchant);
        $this->item($merchant, $item)->firstOrFail();

        return response()->json(DB::table('inventory_movements')->where('inventory_item_id', $item)
            ->orderByDesc('id')->paginate(PageSize::get()));
    }

    public function store(Request $request, int $merchant, int $item): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $data = $request->validate([
            'request_id' => ['required', 'regex:/^[a-f0-9]{32}$/D'],
            'direction' => ['required', 'in:in,out'],
            'quantity' => ['required', 'regex:/^\\d{1,10}(?:\\.\\d{1,4})?$/D'],
            'note' => ['required', 'string', 'max:255'],
        ]);

        [$whole, $fraction] = array_pad(explode('.', (string) $data['quantity'], 2), 2, '');
        $quantity = (int) $whole * 10000 + (int) str_pad($fraction, 4, '0');
        if ($quantity === 0) {
            throw ValidationException::withMessages(['quantity' => 'Jumlah harus lebih dari nol.']);
        }

        return DB::transaction(function () use ($request, $merchant, $item, $tenant, $data, $quantity): JsonResponse {
            $this->access->lockTenant($request, $merchant, $tenant);
            $query = $this->item($merchant, $item);
            $inventory = (clone $query)->lockForUpdate()->firstOrFail();
            abort_if($inventory->is_asset, 422, 'Wadah aset tidak menggunakan mutasi stok kemasan habis pakai.');
            if ($inventory->kind === 'products') {
                abort_if($quantity % 10000 !== 0, 422, 'Stok produk memakai jumlah unit bulat.');
                $usable = DB::table('product_stock_items as s')->join('products as p', 'p.id', '=', 's.product_id')->where('s.merchant_id', $merchant)->where('s.inventory_item_id', $item)->where('p.tenant_id', $tenant)->whereNull('p.deleted_at')->where('p.type', '!=', 'recipe')
                    ->where(fn ($q) => $q->where(fn ($q) => $q->where('p.has_variants', false)->where('s.variant_key', 0))->orWhere(fn ($q) => $q->where('p.has_variants', true)->where('s.variant_key', '>', 0)))->exists();
                abort_unless($usable, 422, 'Stok ini tidak digunakan oleh konfigurasi produk saat ini.');
            }

            $delta = $data['direction'] === 'in' ? $quantity : -$quantity;
            $existing = DB::table('inventory_movements')->where('inventory_item_id', $item)
                ->where('request_id', $data['request_id'])->first();
            if ($existing !== null) {
                abort_unless((int) $existing->delta_units === $delta && $existing->note === $data['note']
                    && (int) $existing->user_id === (int) $request->user()->getKey(), 409, 'Permintaan mutasi sudah digunakan.');

                return response()->json($existing);
            }

            abort_unless($inventory->archived_at === null, 404);
            $balance = (int) $inventory->stock_units + $delta;

            if ($balance < 0 || $balance > 99999999999999) {
                throw ValidationException::withMessages(['quantity' => 'Saldo stok harus berada di antara nol dan 9.999.999.999,9999.']);
            }

            $movement = [
                'inventory_item_id' => $item,
                'user_id' => $request->user()->getKey(),
                'request_id' => $data['request_id'],
                'delta_units' => $delta,
                'balance_units' => $balance,
                'unit' => $inventory->unit,
                'note' => $data['note'],
                'created_at' => now(),
            ];
            $movement = [...$movement, ...app(InventoryValuation::class)->move($inventory, $delta)];
            $id = DB::table('inventory_movements')->insertGetId($movement);

            return response()->json(['id' => $id, ...$movement], 201);
        }, attempts: 3);
    }

    private function item(int $merchant, int $item): Builder
    {
        return DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $item);
    }
}
