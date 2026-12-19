<?php

namespace App\Domains\Operations;

use Brick\Math\BigDecimal as D;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IngredientReceipts
{
    public function show(Request $r, int $merchant, int $item)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'ingredients.view');
        $i = $this->item($merchant, $item);

        return ['item' => $i, 'conversions' => DB::table('ingredient_conversions')->where('inventory_item_id', $item)->get(), 'movements' => DB::table('inventory_movements')->where('inventory_item_id', $item)->orderByDesc('id')->paginate(10)];
    }

    private function item(int $merchant, int $item): object
    {
        return DB::table('inventory_items')->where('merchant_id', $merchant)->where('kind', 'ingredients')->whereNull('archived_at')->where('id', $item)->firstOrFail();
    }

    public function conversions(Request $r, int $merchant, int $item, bool $preview = false)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'ingredients.update');
        $d = $r->validate(['conversions' => 'present|array|max:30', 'conversions.*.code' => 'required|string|max:40|distinct', 'conversions.*.base_quantity' => 'required_without:conversions.*.quantity|numeric|decimal:0,8|gt:0|max:999999999', 'conversions.*.quantity' => 'required_without:conversions.*.base_quantity|numeric|decimal:0,8|gt:0|max:999999999', 'conversions.*.unit' => 'required_with:conversions.*.quantity|string|max:40']);

        return DB::transaction(function () use ($r, $merchant, $item, $d, $preview) {
            app(CashAccess::class)->lock($r, $merchant, 'ingredients.update');
            $i = $this->item($merchant, $item);
            $defs = [];
            foreach ($d['conversions'] as $c) {
                $code = InventoryValuation::unit($c['code']);
                abort_if(isset($defs[$code]), 422, 'Nama satuan harus unik.');
                $units = collect(InventoryUnits::definitions())->keyBy('code');
                $base = $units->get(InventoryValuation::unit($i->unit));
                $target = $units->get($code);
                abort_if($code === InventoryValuation::unit($i->unit) || ($base && $target && $base['group'] === $target['group'] && $base['factor'] !== null && $target['factor'] !== null), 422, 'Satuan standar yang kompatibel tidak boleh ditimpa.');
                $defs[$code] = $c;
            }
            $resolved = [];
            $resolving = [];
            $resolve = function (string $unit) use (&$resolve, &$resolved, &$resolving, $defs, $i) {
                $unit = InventoryValuation::unit($unit);
                if (isset($resolved[$unit])) {
                    return $resolved[$unit];
                }abort_if(isset($resolving[$unit]), 422, 'Konversi tidak boleh membentuk siklus.');
                if (! isset($defs[$unit])) {
                    return app(InventoryValuation::class)->factor($i, $unit);
                }$resolving[$unit] = true;
                $c = $defs[$unit];
                $factor = isset($c['base_quantity']) ? D::of((string) $c['base_quantity']) : D::of((string) $c['quantity'])->multipliedBy($resolve($c['unit']));
                unset($resolving[$unit]);
                abort_if($factor->isLessThanOrEqualTo(0) || $factor->isGreaterThan('999999999'), 422, 'Faktor konversi di luar batas.');

                return $resolved[$unit] = (string) $factor->toScale(8, RoundingMode::Unnecessary);
            };
            foreach (array_keys($defs) as $code) {
                $resolve($code);
            }
            if ($preview) {
                return response()->json(['unit' => $i->unit, 'conversions' => collect($resolved)->map(fn ($value, $code) => ['code' => $code, 'base_quantity' => $value])->values()]);
            }
            DB::table('ingredient_conversions')->where('inventory_item_id', $item)->delete();
            foreach ($resolved as $code => $factor) {
                DB::table('ingredient_conversions')->insert(['inventory_item_id' => $item, 'code' => $code, 'base_quantity' => $factor, 'created_at' => now(), 'updated_at' => now()]);
            }

            return response()->noContent();
        });
    }

    public function previewConversions(Request $r, int $merchant, int $item)
    {
        return $this->conversions($r, $merchant, $item, true);
    }

    private function purchaseData(Request $r, bool $preview = false): array
    {
        $d = $r->validate(['request_id' => [$preview ? 'sometimes' : 'required', CashAmounts::REQUEST_KEY], 'quantity' => 'required|numeric|decimal:0,8|gt:0|max:999999999', 'package_size' => 'sometimes|numeric|decimal:0,8|gt:0|max:999999999', 'package_name' => 'nullable|string|max:40', 'unit' => 'required|string|max:40', 'total_cost' => 'required|decimal:0,2|between:0,9999999999.99', 'occurred_at' => ($preview ? 'sometimes' : 'required').'|date', 'note' => 'nullable|string|max:255']);

        return [...$d, 'package_size' => (string) ($d['package_size'] ?? '1'), 'note' => trim($d['note'] ?? '') ?: 'Pembelian bahan'];
    }

    public function preview(Request $r, int $merchant, int $item)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'ingredients.view');
        $i = $this->item($merchant, $item);
        $d = $this->purchaseData($r, true);
        $v = app(InventoryValuation::class);
        $quantity = $v->quantity($i, (string) D::of((string) $d['quantity'])->multipliedBy($d['package_size']), $d['unit']);
        $old = $i->stock_value === null ? ($i->cost_price === null ? null : D::of((string) $i->cost_price)->multipliedBy((string) $i->stock_units)->dividedBy(10000, 8, RoundingMode::HalfUp)) : D::of((string) $i->stock_value);
        $balance = D::of((string) $i->stock_units)->dividedBy(10000, 4, RoundingMode::Unnecessary)->plus($quantity);

        return ['base_quantity' => $quantity, 'unit' => $i->unit, 'purchase_unit_cost' => (string) D::of($d['total_cost'])->dividedBy($quantity, 8, RoundingMode::HalfUp), 'average_unit_cost' => $old === null && $i->stock_units > 0 ? null : (string) ($old ?? D::zero())->plus($d['total_cost'])->dividedBy($balance, 8, RoundingMode::HalfUp)];
    }

    public function openingValue(Request $r, int $merchant, int $item)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'ingredients.update');
        $d = $r->validate(['expected_stock_units' => 'required|integer|min:1', 'total_value' => 'required|decimal:0,2|between:0,9999999999.99', 'reason' => 'required|string|max:255']);

        return DB::transaction(function () use ($r, $merchant, $item, $d) {
            app(CashAccess::class)->lock($r, $merchant, 'ingredients.update');
            $i = DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $item)->where('kind', 'ingredients')->whereNull('archived_at')->lockForUpdate()->firstOrFail();
            abort_if((int) $i->stock_units !== $d['expected_stock_units'], 409, 'Stok berubah. Muat ulang sebelum mengisi nilai awal.');
            abort_if($i->stock_value !== null || $i->cost_price !== null, 409, 'Nilai stok awal sudah lengkap.');
            $average = (string) D::of($d['total_value'])->multipliedBy(10000)->dividedBy($i->stock_units, 12, RoundingMode::HalfUp);
            DB::table('inventory_items')->where('id', $item)->update(['cost_price' => $average, 'stock_value' => $d['total_value'], 'valuation_source' => 'opening_value_recorded', 'updated_at' => now()]);
            DB::table('inventory_movements')->insert(['inventory_item_id' => $item, 'user_id' => $r->user()->id, 'request_id' => bin2hex(random_bytes(16)), 'delta_units' => 0, 'balance_units' => $i->stock_units, 'unit' => $i->unit, 'value_delta' => $d['total_value'], 'balance_value' => $d['total_value'], 'note' => $d['reason'], 'conversion_snapshot' => json_encode(['source' => 'opening_value_recorded', 'previous_value' => null]), 'created_at' => now()]);

            return response()->noContent();
        });
    }

    public function receive(Request $r, int $merchant, int $item)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'inventory.create');
        $d = $this->purchaseData($r);

        return DB::transaction(function () use ($r, $merchant, $item, $d) {
            app(CashAccess::class)->lock($r, $merchant, 'inventory.create');
            $i = $this->item($merchant, $item);
            $snapshot = ['quantity' => (string) $d['quantity'], 'unit' => $d['unit'], 'total_cost' => (string) $d['total_cost'], 'occurred_at' => $d['occurred_at'], 'package_size' => $d['package_size']];
            $existing = DB::table('inventory_movements')->where('inventory_item_id', $item)->where('request_id', $d['request_id'])->first();
            if ($existing) {
                $old = json_decode($existing->conversion_snapshot ?? 'null', true);
                abort_unless($old && array_intersect_key([...$old, 'package_size' => $old['package_size'] ?? '1'], $snapshot) === $snapshot && $existing->note === $d['note'] && (int) $existing->user_id === $r->user()->id, 409, 'Kunci penerimaan sudah dipakai.');

                return response()->json($existing);
            }$v = app(InventoryValuation::class);
            $quantity = $v->quantity($i, (string) D::of((string) $d['quantity'])->multipliedBy($d['package_size']), $d['unit']);
            $units = D::of($quantity)->multipliedBy(10000)->toInt();
            $factor = $v->factor($i, $d['unit']);
            $value = $v->move($i, $units, (string) $d['total_cost']);
            if (! empty($d['package_name'])) {
                app(CashAccess::class)->merchant($r, $merchant, 'ingredients.update');
                $code = InventoryValuation::unit($d['package_name']);
                abort_if(in_array($code, ['g', 'kg', 'mg', 'ml', 'l', 'pcs']) || $code === $i->unit, 422, 'Gunakan nama kemasan khusus.');
                $packageFactor = D::of($d['package_size'])->multipliedBy($factor);
                abort_if($packageFactor->isLessThan('0.00000001') || $packageFactor->isGreaterThan('999999999') || ! $packageFactor->isEqualTo($packageFactor->toScale(8, RoundingMode::HalfUp)), 422, 'Faktor kemasan di luar batas presisi.');
                DB::table('ingredient_conversions')->updateOrInsert(['inventory_item_id' => $item, 'code' => $code], ['base_quantity' => (string) $packageFactor->toScale(8, RoundingMode::Unnecessary), 'created_at' => now(), 'updated_at' => now()]);
            }
            $id = DB::table('inventory_movements')->insertGetId([...$value, 'inventory_item_id' => $item, 'user_id' => $r->user()->id, 'request_id' => $d['request_id'], 'delta_units' => $units, 'balance_units' => $i->stock_units + $units, 'unit' => $i->unit, 'note' => $d['note'], 'conversion_snapshot' => json_encode([...$snapshot, 'factor' => $factor, 'base_quantity' => $quantity]), 'created_at' => now()]);

            return response()->json(DB::table('inventory_movements')->find($id), 201);
        });
    }
}
