<?php

use App\Domains\Operations\SplitPayments;
use App\Domains\Operations\StockReservations;
use App\Domains\Operations\UniversalMenu;
use App\Domains\Platform\GatewayPayments;
use App\Domains\Platform\Xendit;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('orders:expire-reservations', function () {
    app(StockReservations::class)->expire();
    $this->info('Reservasi kedaluwarsa diperbarui.');
});
Schedule::command('orders:expire-reservations')->everyMinute()->withoutOverlapping();

Artisan::command('menus:ensure-universal', function () {
    DB::table('merchants')->whereNull('archived_at')->orderBy('id')->chunkById(100, function ($rows) {
        foreach ($rows as $r) {
            app(UniversalMenu::class)->ensure($r->id);
        }
    });
    $this->info('QR universal cabang tersedia.');
});
Artisan::command('payments:backfill-parts', function () {
    DB::table('sales_orders')->whereNotNull('paid_at')->orderBy('id')->chunkById(100, function ($rows) {
        foreach ($rows as $r) {
            DB::transaction(function () use ($r) {
                DB::table('merchants')->where('id', $r->merchant_id)->lockForUpdate()->firstOrFail();
                app(SplitPayments::class)->defaultPart($r);
            });
        }
    });
    $this->info('Riwayat pembayaran dipetakan tanpa pencatatan uang baru.');
});

Artisan::command('gateway:reconcile', function () {
    if (! app(Xendit::class)->ready()) {
        $this->info('Gateway belum dikonfigurasi; tidak ada permintaan eksternal.');

        return;
    }
    $rows = DB::table('gateway_payments as p')->join('tenants as t', 't.id', '=', 'p.tenant_id')->where('t.is_sandbox', false)->where('p.status', 'pending')->whereNotNull('p.provider_id')->where('p.updated_at', '<', now()->subMinute())->orderBy('p.updated_at')->limit(50)->get(['p.*']);
    foreach ($rows as $row) {
        try {
            app(GatewayPayments::class)->reconcile($row);
            DB::table('gateway_payments')->where('id', $row->id)->update(['updated_at' => now()]);
        } catch (Throwable $e) {
            report($e);
        }
    }
    $this->info('Pemeriksaan pembayaran selesai.');
});
Schedule::command('gateway:reconcile')->everyMinute()->withoutOverlapping();
