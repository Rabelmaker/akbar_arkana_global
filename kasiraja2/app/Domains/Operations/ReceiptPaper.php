<?php

namespace App\Domains\Operations;

use Illuminate\Support\Facades\DB;

class ReceiptPaper
{
    public function width(int $merchant): int
    {
        $width = (int) DB::table('merchants')->where('id', $merchant)->value('receipt_width');

        return in_array($width, [58, 80], true) ? $width : 80;
    }
}
