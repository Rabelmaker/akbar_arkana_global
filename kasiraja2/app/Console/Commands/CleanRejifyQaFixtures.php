<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class CleanRejifyQaFixtures extends Command
{
    protected $signature = 'rejify:clean-qa {--apply : Hapus logis fixture yang teridentifikasi}';

    protected $description = 'Preview and retire known local QA accounts without deleting transaction history';

    public static function matches(object $user): bool
    {
        if ($user->is_platform_admin) {
            return false;
        }
        $uuid = '[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}';

        return (bool) (
            preg_match('/^(ops|voucher|portion|ui-audit)-'.$uuid.'@example\.test$/i', $user->email)
            && preg_match('/^(Operasional QA |QA Voucher |QA Per Porsi |UI Audit )/', $user->name)
            || preg_match('/^staff\.ui\.\d+@example\.test$/', $user->email) && $user->name === 'Staf UI baca saja'
            || preg_match('/^archive-'.$uuid.'@example\.invalid$/i', $user->email) && $user->name === 'Arsip fixture sintetis'
        );
    }

    public function handle(): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('Hanya lokal/pengujian.');

            return self::FAILURE;
        }
        $users = DB::table('users')->whereNull('deleted_at')->get()->filter(fn ($u) => self::matches($u));
        $tenants = DB::table('tenants')->whereIn('owner_id', $users->pluck('id'))->pluck('id');
        $shops = DB::table('merchants')->whereIn('tenant_id', $tenants)->pluck('id');
        // Include only technical sandbox staff under the known QA-owned sandbox, never real members.
        $staff = DB::table('users')->whereIn('id', DB::table('merchant_memberships')->whereIn('merchant_id', $shops)->pluck('user_id'))
            ->where('name', 'Staf Sandbox')->where('email', 'like', 'staff.%@sandbox.test')->whereNull('deleted_at')->get();
        $users = $users->concat($staff)->unique('id');
        $report = ['mode' => $this->option('apply') ? 'apply' : 'preview', 'accounts' => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values()->all(), 'stores' => $shops->all(),
            'preserved_orders' => DB::table('sales_orders')->whereIn('merchant_id', $shops)->count(), 'preserved_subscription_events' => DB::table('platform_subscription_events')->whereIn('tenant_id', $tenants)->count()];
        $this->info(count($report['accounts']).' akun fixture; '.count($report['stores']).' toko. Histori tidak dihapus.');
        if ($this->option('apply')) {
            DB::transaction(function () use ($users, $tenants, $shops) {
                DB::table('users')->whereIn('id', $users->pluck('id'))->lockForUpdate()->get();
                DB::table('users')->whereIn('id', $users->pluck('id'))->update(['deleted_at' => now(), 'suspended_at' => now(), 'is_demo_account' => true, 'remember_token' => null]);
                DB::table('sessions')->whereIn('user_id', $users->pluck('id'))->delete();
                DB::table('tenants')->whereIn('id', $tenants)->update(['suspended_at' => now()]);
                DB::table('merchants')->whereIn('id', $shops)->update(['archived_at' => now()]);
                DB::table('public_menu_links')->whereIn('merchant_id', $shops)->update(['revoked_at' => now()]);
                DB::table('referral_codes')->whereIn('referrer_user_id', $users->pluck('id'))->update(['is_demo' => true, 'archived_at' => now()]);
                DB::table('platform_audits')->insert(['user_id' => null, 'action' => 'fixtures.retired', 'details' => json_encode(['accounts' => $users->pluck('id'), 'reason' => 'Penggantian QA acak dengan akun contoh bernama jelas']), 'created_at' => now()]);
            });
        }
        File::ensureDirectoryExists(storage_path('app/private/rejify'));
        File::put(storage_path('app/private/rejify/qa-cleanup-'.(app()->environment('testing') ? 'testing-' : '').$report['mode'].'.json'), json_encode($report,JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }
}
