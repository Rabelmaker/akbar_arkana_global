<?php

namespace App\Domains\Operations;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashLedger
{
    public const METHODS = ['cash', 'transfer', 'qris_static'];

    public function totals(Builder $entries): array
    {
        $methods = array_fill_keys(self::METHODS, ['in_minor' => 0, 'out_minor' => 0]);
        $groups = $entries->whereNull('voided_at')
            ->selectRaw('method, direction, SUM(amount_minor) AS total')->groupBy('method', 'direction')->get();
        $income = 0;
        $expense = 0;
        foreach ($groups as $group) {
            $amount = (int) $group->total;
            $methods[$group->method][$group->direction.'_minor'] = $amount;
            if ($group->direction === 'in') {
                $income += $amount;
            } else {
                $expense += $amount;
            }
        }

        return ['income_minor' => $income, 'expense_minor' => $expense, 'net_minor' => $income - $expense, 'methods' => $methods];
    }

    public function summary(object $shift): array
    {
        if ($shift->closing_summary !== null) {
            return json_decode($shift->closing_summary, true, flags: JSON_THROW_ON_ERROR);
        }
        $totals = $this->totals(DB::table('cashflow_entries')->where('shift_id', $shift->id));

        return [
            ...$totals,
            'sales' => $this->totals(DB::table('cashflow_entries')->where('shift_id', $shift->id)->whereIn('source', ['sale', 'refund'])),
            'opening_minor' => (int) $shift->opening_minor,
            'expected_cash_minor' => (int) $shift->opening_minor + $totals['methods']['cash']['in_minor'] - $totals['methods']['cash']['out_minor'],
        ];
    }

    public function checkBalance(int $shift): void
    {
        $summary = $this->summary(DB::table('cashier_shifts')->where('id', $shift)->firstOrFail());
        if ($summary['expected_cash_minor'] < 0 || $summary['expected_cash_minor'] > CashAmounts::MAX_MINOR) {
            throw ValidationException::withMessages(['amount' => 'Saldo kas shift harus berada dalam batas nol hingga Rp9.999.999.999,99.']);
        }
    }
}
