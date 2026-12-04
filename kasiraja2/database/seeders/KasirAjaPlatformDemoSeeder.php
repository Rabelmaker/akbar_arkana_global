<?php

namespace Database\Seeders;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class KasirAjaPlatformDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Seeder platform hanya untuk lokal/pengujian.');
        }
        $user = User::firstOrCreate(['email' => 'demo.platform@kasiraja.test'], [
            'name' => 'Demo Platform KasirAja', 'password' => 'DemoPlatform2026!',
            'email_verified_at' => now(),
        ]);
        if ($user->wasRecentlyCreated) {
            $user->forceFill(['is_platform_admin' => true, 'is_demo_account' => true])->save();
        } elseif (! $user->is_platform_admin || ! $user->is_demo_account) {
            throw new RuntimeException('Email demo platform telah dipakai akun lain; akun tidak diubah.');
        }
        DB::transaction(function () use ($user): void {
            $partner = DB::table('tenants as t')->join('users as owner', 'owner.id', '=', 't.owner_id')->where('t.name', 'KasirAja Demo')->where('owner.email', 'admin@kasiraja.test')->where('owner.is_demo_account', true)->first(['t.id', 't.owner_id']);
            if ($partner) {
                $existingCode = DB::table('referral_codes')->where('code', 'DEMOAJAK')->first();
                if ($existingCode && ((int) $existingCode->referrer_tenant_id !== (int) $partner->id || ! $existingCode->is_demo)) {
                    throw new RuntimeException('Kode demo referral telah dipakai data lain.');
                }
                DB::table('referral_codes')->insertOrIgnore(['code' => 'DEMOAJAK', 'name' => 'Demo mitra KasirAja', 'referrer_tenant_id' => $partner->id, 'referrer_user_id' => $partner->owner_id, 'rate_bps' => 1000, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ([['capital', 'Demo: modal platform', 'in', 25000000], ['hosting', 'Demo: hosting platform', 'out', 10000000]] as [$category, $title, $direction, $amount]) {
                $key = substr(hash('sha256', 'kasiraja-platform-demo-'.$category), 0, 32);
                $existing = DB::table('platform_cash_entries')->where('request_key', $key)->first();
                if ($existing && (! $existing->is_demo || (int) $existing->user_id !== $user->id)) {
                    throw new RuntimeException('Kunci fixture cashflow sudah dipakai data lain.');
                }
                DB::table('platform_cash_entries')->insertOrIgnore([
                    'request_key' => $key, 'request_hash' => hash('sha256', 'demo:'.$category), 'user_id' => $user->id, 'user_name' => $user->name,
                    'title' => $title, 'direction' => $direction, 'method' => 'transfer', 'category' => $category, 'amount_minor' => $amount,
                    'is_demo' => true, 'notes' => 'Fixture sintetis untuk mencoba cashflow platform.',
                    'occurred_at' => CarbonImmutable::now(config('platform.timezone'))->startOfDay()->addHours(9)->utc(), 'created_at' => now(),
                ]);
            }
        });
    }
}
