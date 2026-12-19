<?php

use App\Domains\Operations\DemoReset;
use App\Domains\Operations\InventoryValuation;
use App\Domains\Operations\SplitPayments;
use App\Domains\Operations\StockReservations;
use App\Domains\Operations\UniversalMenu;
use App\Domains\Platform\GatewayPayments;
use App\Domains\Platform\Xendit;
use App\Jobs\TranslateCatalog;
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

Artisan::command('catalog:translate-pending {--tenant=} {--retry-failed}', function () {
    if ($this->option('retry-failed')) {
        if (! $this->option('tenant')) {
            $this->error('Tentukan --tenant untuk retry eksplisit.');

            return 1;
        }DB::table('catalog_translations')->where('tenant_id', (int) $this->option('tenant'))->whereIn('status', ['failed', 'deferred'])->update(['status' => 'queued', 'attempts' => 0, 'error_code' => null]);
    }DB::table('catalog_translations')->when($this->option('tenant'), fn ($q) => $q->where('tenant_id', (int) $this->option('tenant')))->whereIn('status', ['queued', 'failed', 'deferred'])->where('attempts', '<', 10)->distinct()->pluck('tenant_id')->each(fn ($id) => TranslateCatalog::dispatch((int) $id));
    $this->info('Antrean terjemahan dijadwalkan.');
});
Schedule::command('catalog:translate-pending')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('demo:rebuild {--confirm=} {--preview}', function () {
    if (! app()->environment('local', 'testing')) {
        $this->error('Hanya lokal/pengujian.');

        return 1;
    }$reset = app(DemoReset::class);
    $this->table(['Tenant', 'Nama'], $reset->targets()->map(fn ($t) => [$t->id, $t->name])->all());
    $token = $reset->token();
    if (! $this->option('confirm') || $this->option('preview')) {
        $this->info('Pratinjau saja. Akun/password dan data merchant nyata dipertahankan. Konfirmasi: '.$token);

        return 0;
    }$reset->reset($this->option('confirm'));
    $this->call('db:seed', ['--class' => 'KasirAjaFreshDemoSeeder', '--force' => true]);
    $this->call('db:seed', ['--class' => 'KasirAjaSandboxSeeder', '--force' => true]);
    $this->info('Demo dibangun ulang. Fixture lama diarsipkan, bukan dihapus permanen.');
});

Artisan::command('inventory:initialize-values {tenant} {--preview}', function () {
    if (! app()->environment('local', 'testing')) {
        $this->error('Hanya fixture lokal/pengujian.');

        return 1;
    }
    $tenant = (int) $this->argument('tenant');
    $verified = DB::table('tenants as t')->join('users as u', 'u.id', '=', 't.owner_id')->where('t.id', $tenant)->where(fn ($q) => $q->where('t.is_sandbox', true)->orWhere(fn ($q) => $q->where('t.name', 'KasirAja Demo')->where('u.is_demo_account', true)))->exists();
    if (! $verified) {
        $this->error('Hanya tenant demo/sandbox terverifikasi; merchant nyata tidak diubah.');

        return 1;
    }
    $q = DB::table('inventory_items')->whereIn('merchant_id', DB::table('merchants')->where('tenant_id', $tenant)->select('id'))->where('is_asset', false)->whereIn('kind', ['ingredients', 'packaging'])->whereNull('stock_value')->whereNotNull('cost_price');
    if ($this->option('preview')) {
        $this->info('Saldo fixture yang dapat dinilai: '.$q->count());

        return;
    }
    $count = 0;
    $q->orderBy('id')->chunkById(100, function ($rows) use (&$count, $tenant) {
        foreach ($rows as $row) {
            DB::transaction(function () use ($row, &$count, $tenant) {
                $item = DB::table('inventory_items')->whereIn('merchant_id', DB::table('merchants')->where('tenant_id', $tenant)->select('id'))->where('id', $row->id)->whereNull('stock_value')->whereNotNull('cost_price')->lockForUpdate()->first();
                if (! $item) {
                    return;
                }app(InventoryValuation::class)->move($item, 0);
                $count++;
            });
        }
    });
    $this->info('Nilai saldo awal fixture dilengkapi: '.$count.'. Merchant nyata dan snapshot transaksi tidak diubah.');
});

\Illuminate\Support\Facades\Schedule::call(function(){
    DB::table('security_events')->where('created_at','<',now('UTC')->subDays(30))->whereNotNull('location')->update(['location'=>null]);
    DB::table('security_incidents')->where('updated_at','<',now('UTC')->subDays(90))->delete();
    DB::table('security_events')->where('created_at','<',now('UTC')->subDays(90))->delete();
    DB::table('security_ip_blocks')->where('expires_at','<=',now('UTC'))->delete();
})->daily()->name('security-retention');

Schedule::call(function(){
    cache()->put('platform.scheduler',now()->timestamp,180);
    dispatch(static function(){cache()->put('platform.worker',now()->timestamp,180);});
})->everyMinute()->name('platform-heartbeat');
