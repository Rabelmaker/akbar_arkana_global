<?php

namespace App\Domains\Operations;

use Illuminate\Support\Facades\DB;

class SaleTax
{
    public function calculate(int $merchant, int $net): array
    {
        $branch = DB::table('merchants')->where('id', $merchant)->firstOrFail(['tax_enabled', 'tax_rate_bps']);
        $rate = $branch->tax_enabled ? (int) $branch->tax_rate_bps : 0;
        $tax = intdiv($net * $rate + 5000, 10000);
        abort_if($net + $tax > CashAmounts::MAX_MINOR, 422, 'Total melebihi batas transaksi.');

        return ['tax_rate_bps' => $rate, 'tax_minor' => $tax, 'total_minor' => $net + $tax];
    }
}
