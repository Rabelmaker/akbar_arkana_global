<?php

namespace Database\Seeders;

use App\Domains\Subscription\TenantEntitlements;
use App\Domains\Tenancy\MerchantAccess;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class KasirAjaDemoSeeder extends Seeder
{
    public function run(MerchantAccess $access, TenantEntitlements $entitlements): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Seeder demo hanya tersedia untuk lingkungan lokal dan pengujian.');
        }

        $credentials = DB::transaction(function () use ($access, $entitlements): array {
            $credentials = [];
            $platform = $this->account('superadmin', 'Super Admin Demo', $credentials);
            $admin = $this->account('admin', 'Admin Merchant Demo', $credentials);
            $staff = $this->account('staff', 'Staff Merchant Demo', $credentials);
            $platform->forceFill(['is_platform_admin' => true])->save();

            $now = now();
            $tenant = DB::table('tenants')->where('owner_id', $admin->id)->value('id');
            $tenant ??= DB::table('tenants')->insertGetId([
                'owner_id' => $admin->id,
                'name' => 'KasirAja Demo',
                'locale' => 'id',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (! DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->exists()) {
                $entitlements->startTrial($tenant);
            }

            $primaryTenant = $tenant;
            foreach (['Demo Pusat', 'Demo Cabang'] as $branch) {
                $owner = $branch === 'Demo Pusat' ? $admin : $this->account('admin-kedua','Admin Toko Kedua Demo',$credentials);
                $tenant = $branch === 'Demo Pusat' ? $primaryTenant : DB::table('tenants')->where('owner_id',$owner->id)->value('id');
                if (!$tenant) { $tenant=DB::table('tenants')->insertGetId(['owner_id'=>$owner->id,'name'=>'Demo Kedua','locale'=>'id','created_at'=>$now,'updated_at'=>$now]);$entitlements->startTrial($tenant); }
                $merchant = DB::table('merchants')->where('tenant_id', $tenant)->where('name', $branch)->value('id');
                $merchant ??= DB::table('merchants')->insertGetId([
                    'tenant_id' => $tenant,
                    'name' => $branch,
                    'timezone' => 'Asia/Jakarta', 'tax_enabled' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $members = [[$owner, MerchantAccess::ADMIN]];
                if ($branch === 'Demo Pusat') {
                    $members[] = [$staff, MerchantAccess::STAFF];
                }

                foreach ($members as [$user, $role]) {
                    DB::table('merchant_memberships')->insertOrIgnore([
                        'tenant_id' => $tenant,
                        'merchant_id' => $merchant,
                        'user_id' => $user->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $access->provision($user, $merchant, $role);
                }
            }

            return $credentials;
        });

        foreach ($credentials as [$email, $password]) {
            $this->command?->line($email.' / '.$password);
        }
        if ($credentials === []) {
            $this->command?->info('Akun demo sudah ada. Kata sandi dipertahankan.');
        }
    }

    private function account(string $username, string $name, array &$credentials): User
    {
        $email = $username.'@kasiraja.test';
        $user = User::query()->where('email', $email)->first();
        if ($user !== null) {
            if (! $user->is_demo_account) {
                throw new RuntimeException('Alamat demo sudah dipakai oleh akun lain.');
            }

            return $user;
        }

        $password = Str::password(24, symbols: false);
        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->forceFill(['is_demo_account' => true, 'email_verified_at' => now()])->save();
        DB::table('referral_codes')->where('referrer_user_id',$user->id)->update(['is_demo'=>true]);
        $credentials[] = [$email, $password];

        return $user;
    }
}
