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

    public function conversions(Request $r, int $merchant, int $item)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'ingredients.update');
        $d = $r->validate(['conversions' => 'present|array|max:30', 'conversions.*.code' => 'required|string|max:40|distinct', 'conversions.*.base_quantity' => 'required_without:conversions.*.quantity|numeric|decimal:0,8|gt:0|max:999999999', 'conversions.*.quantity' => 'required_without:conversions.*.base_quantity|numeric|decimal:0,8|gt:0|max:999999999', 'conversions.*.unit' => 'required_with:conversions.*.quantity|string|max:40']);

        return DB::transaction(function () use ($r, $merchant, $item, $d) {
            app(CashAccess::class)->lock($r, $merchant, 'ingredients.update');
            $i = $this->item($merchant, $item);
            $defs = [];
            foreach ($d['conversions'] as $c) {
                $code = InventoryValuation::unit($c['code']);
                abort_if(isset($defs[$code]), 422, 'Nama satuan harus unik.');
                abort_if($code === $i->unit || (in_array($i->unit, ['kg', 'g', 'mg']) && in_array($code, ['kg', 'g', 'mg'])) || (in_array($i->unit, ['l', 'ml']) && in_array($code, ['l', 'ml'])), 422, 'Satuan standar yang kompatibel tidak boleh ditimpa.');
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
            }DB::table('ingredient_conversions')->where('inventory_item_id', $item)->delete();
            foreach ($resolved as $code => $factor) {
                DB::table('ingredient_conversions')->insert(['inventory_item_id' => $item, 'code' => $code, 'base_quantity' => $factor, 'created_at' => now(), 'updated_at' => now()]);
            }

            return response()->noContent();
        });
    }

    public function receive(Request $r, int $merchant, int $item)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'inventory.create');
        $d = $r->validate(['request_id' => ['required', CashAmounts::REQUEST_KEY], 'quantity' => 'required|numeric|decimal:0,8|gt:0|max:999999999', 'unit' => 'required|string|max:40', 'total_cost' => 'required|decimal:0,2|between:0,9999999999.99', 'occurred_at' => 'required|date', 'note' => 'required|string|max:255']);

        return DB::transaction(function () use ($r, $merchant, $item, $d) {
            app(CashAccess::class)->lock($r, $merchant, 'inventory.create');
            $i = $this->item($merchant, $item);
            $snapshot = ['quantity' => (string) $d['quantity'], 'unit' => $d['unit'], 'total_cost' => (string) $d['total_cost'], 'occurred_at' => $d['occurred_at']];
            $existing = DB::table('inventory_movements')->where('inventory_item_id', $item)->where('request_id', $d['request_id'])->first();
            if ($existing) {
                $old = json_decode($existing->conversion_snapshot ?? 'null', true);
                abort_unless($old && array_intersect_key($old, $snapshot) === $snapshot && $existing->note === $d['note'] && (int) $existing->user_id === $r->user()->id, 409, 'Kunci penerimaan sudah dipakai.');

                return response()->json($existing);
            }$v = app(InventoryValuation::class);
            $quantity = $v->quantity($i, (string) $d['quantity'], $d['unit']);
            $units = D::of($quantity)->multipliedBy(10000)->toInt();
            $value = $v->move($i, $units, (string) $d['total_cost']);
            $id = DB::table('inventory_movements')->insertGetId([...$value, 'inventory_item_id' => $item, 'user_id' => $r->user()->id, 'request_id' => $d['request_id'], 'delta_units' => $units, 'balance_units' => $i->stock_units + $units, 'unit' => $i->unit, 'note' => $d['note'], 'conversion_snapshot' => json_encode([...$snapshot, 'factor' => $v->factor($i, $d['unit']), 'base_quantity' => $quantity]), 'created_at' => now()]);

            return response()->json(DB::table('inventory_movements')->find($id), 201);
        });
    }
}
