<?php

use Database\Seeders\KasirAjaSelfServiceSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('self service fixtures include two review cases and reseeding preserves their payments and account', function () {
    Storage::fake('local');
    $this->seed(KasirAjaSelfServiceSeeder::class);
    $owner = DB::table('users')->where('email', 'loyalty@kasiraja.test')->firstOrFail();
    $orders = DB::table('sales_orders')->where('merchant_id', $owner->assigned_merchant_id)->where('origin', 'public')->get();
    expect($orders)->toHaveCount(2);
    expect($orders->pluck('status')->unique()->all())->toBe(['awaiting_verification']);
    $parts = DB::table('order_payment_parts')->whereIn('order_id', $orders->pluck('id'))->get();
    expect($parts)->toHaveCount(3);
    expect($parts->pluck('status')->unique()->all())->toBe(['review']);
    $count = DB::table('cashflow_entries')->count();
    $this->seed(KasirAjaSelfServiceSeeder::class);
    expect(DB::table('order_payment_parts')->whereIn('order_id', $orders->pluck('id'))->count())->toBe(3);
    expect(DB::table('cashflow_entries')->count())->toBe($count);
    expect(DB::table('users')->where('id', $owner->id)->value('password'))->toBe($owner->password);
});
