<?php

namespace App\Domains\Tenancy;

use Illuminate\Support\Facades\DB;

class MerchantLifecycle
{
    public function hasActivity(int $merchant): bool
    {
        return DB::table('sales_orders')->where('merchant_id', $merchant)->exists()
            || DB::table('cashier_shifts')->where('merchant_id', $merchant)->exists()
            || DB::table('cashflow_entries')->where('merchant_id', $merchant)->exists();
    }

    public function checkTimezone(object $merchant, string $timezone): void
    {
        abort_if($merchant->timezone !== $timezone && $this->hasActivity($merchant->id), 409, 'Zona waktu tidak dapat diubah setelah ada transaksi atau shift.');
    }

    public function checkArchive(object $merchant): void
    {
        abort_if(DB::table('merchants')->where('tenant_id', $merchant->tenant_id)->whereNull('archived_at')->count() <= 1, 409, 'Toko aktif terakhir tidak dapat diarsipkan.');
        abort_if(DB::table('cashier_shifts')->where('merchant_id', $merchant->id)->whereNull('closed_at')->exists(), 409, 'Tutup seluruh shift sebelum mengarsipkan toko.');
        abort_if(DB::table('sales_orders')->where('merchant_id', $merchant->id)->where(fn ($q) => $q->whereIn('status', ['queued', 'preparing', 'ready'])
            ->orWhere(fn ($q) => $q->where('payment_status', 'pending')->where('status', '!=', 'cancelled')))->exists()
            || DB::table('customer_order_requests')->where('merchant_id', $merchant->id)->where('status', 'pending')->exists(), 409, 'Selesaikan pesanan dan permintaan pelanggan sebelum mengarsipkan toko.');
    }
}
