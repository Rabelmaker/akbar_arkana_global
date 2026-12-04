<?php

namespace App\Domains\Operations;

class CashAmounts
{
    public const RULE = 'regex:/^\\d{1,10}(?:\\.\\d{1,2})?$/D';

    public const REQUEST_KEY = 'regex:/^[a-f0-9]{32}$/D';

    public const MAX_MINOR = 999999999999;

    public static function minor(string|int|float $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
