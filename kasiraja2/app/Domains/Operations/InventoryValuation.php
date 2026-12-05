<?php

namespace App\Domains\Operations;

use Brick\Math\BigDecimal as D;
use Brick\Math\RoundingMode as R;
use Illuminate\Support\Facades\DB;

class InventoryValuation
{
    public static function unit(string $unit): string
    {
        $unit = mb_strtolower(trim($unit));

        return ['liter' => 'l', 'litre' => 'l', 'milliliter' => 'ml', 'mililiter' => 'ml', 'gram' => 'g', 'kilogram' => 'kg', 'milligram' => 'mg', 'buah' => 'pcs'][$unit] ?? $unit;
    }

    public function factor(object $item, string $unit): string
    {
        $unit = self::unit($unit);
        if ($unit === $item->unit) {
            return '1';
        }
        $groups = [['kg' => '1000', 'g' => '1', 'mg' => '0.001'], ['l' => '1000', 'ml' => '1']];
        foreach ($groups as $g) {
            if (isset($g[$unit],$g[$item->unit])) {
                return (string) D::of($g[$unit])->dividedBy($g[$item->unit], 8, R::Unnecessary);
            }
        }
        $custom = DB::table('ingredient_conversions')->where('inventory_item_id', $item->id)->where('code', $unit)->value('base_quantity');
        abort_unless($custom !== null, 422, 'Satuan tidak kompatibel; atur faktor khusus bahan terlebih dahulu.');

        return (string) $custom;
    }

    public function quantity(object $item, string $quantity, string $unit): string
    {
        $result = D::of($quantity)->multipliedBy($this->factor($item, $unit))->toScale(4, R::HalfUp);
        abort_if($result->isLessThanOrEqualTo(0) || $result->isGreaterThan('9999999999.9999'), 422, 'Jumlah hasil konversi di luar batas presisi stok.');

        return (string) $result;
    }

    public function amount(string $price, string $quantity): int
    {
        $minor = D::of($price)->multipliedBy($quantity)->multipliedBy(100)->toScale(0, R::HalfUp);
        abort_if($minor->isGreaterThan(CashAmounts::MAX_MINOR), 422, 'Biaya melebihi batas.');

        return $minor->toInt();
    }

    public function move(object $item, int $delta, ?string $receivedValue = null): array
    {
        $oldUnits = (int) $item->stock_units;
        $balance = $oldUnits + $delta;
        abort_if($balance < 0 || $balance > 99999999999999, 422, 'Saldo stok di luar batas.');
        $value = $item->stock_value === null ? ($item->cost_price === null ? null : D::of((string) $item->cost_price)->multipliedBy($oldUnits)->dividedBy(10000, 8, R::HalfUp)) : D::of((string) $item->stock_value);
        abort_if($delta > 0 && $oldUnits > 0 && $value === null && $receivedValue !== null, 422, 'Isi nilai saldo awal sebelum menerima pembelian baru.');
        $change = $receivedValue !== null ? D::of($receivedValue) : ($item->cost_price === null ? null : D::of((string) $item->cost_price)->multipliedBy($delta)->dividedBy(10000, 8, R::HalfUp));
        $next = $change === null ? null : ($value ?? D::zero())->plus($change)->toScale(8, R::HalfUp);
        if ($next !== null && $balance === 0) {
            $next = D::zero()->toScale(8);
        }
        $average = $next !== null && $balance > 0 ? (string) $next->multipliedBy(10000)->dividedBy($balance, 12, R::HalfUp) : $item->cost_price;
        DB::table('inventory_items')->where('id', $item->id)->update(['stock_units' => $balance, 'stock_value' => $next === null ? null : (string) $next, 'cost_price' => $average, 'valuation_source' => $item->valuation_source ?? 'opening_recorded_cost', 'updated_at' => now('UTC')]);

        return ['value_delta' => $change === null ? null : (string) $change, 'balance_value' => $next === null ? null : (string) $next];
    }

    public function finalize(int $order): void
    {
        foreach (DB::table('sales_order_lines')->where('order_id', $order)->get() as $line) {
            $s = json_decode($line->cost_snapshot ?? 'null', true);
            if (! $s) {
                continue;
            }$cost = (int) $line->unit_cost_minor;
            $s['components'] ??= [];
            $raw = D::of($cost)->minus(array_sum(array_column($s['components'], 'cost_minor')));
            foreach ($s['components'] as &$component) {
                $i = DB::table('inventory_items')->where('id', $component['inventory_item_id'])->lockForUpdate()->firstOrFail();
                abort_if($i->cost_price === null, 422, 'Harga modal bahan belum lengkap.');
                $amount = D::of((string) $i->cost_price)->multipliedBy((string) $component['quantity'])->multipliedBy(100);
                $raw = $raw->plus($amount);
                $component['cost_minor'] = $amount->toScale(0, R::HalfUp)->toInt();
                $component['unit_cost'] = $i->cost_price;
            }unset($component);
            $cost = $raw->toScale(0, R::HalfUp)->toInt();
            $total = $raw->multipliedBy($line->quantity)->toScale(0, R::HalfUp)->toInt();
            abort_if($total > CashAmounts::MAX_MINOR, 422, 'Total harga pokok melebihi batas.');
            $s['unit_cost_minor'] = $cost;
            $s['total_cost_minor'] = $total;
            $s['finalized_at'] = now('UTC')->toIso8601String();
            DB::table('sales_order_lines')->where('id', $line->id)->update(['unit_cost_minor' => $cost, 'total_cost_minor' => $total, 'cost_snapshot' => json_encode($s)]);
        }
    }
}
