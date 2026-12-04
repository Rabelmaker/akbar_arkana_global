<?php

namespace Database\Seeders;

use App\Domains\Platform\PlatformSettings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class KasirAjaSaasSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (PlatformSettings::DEFAULTS as $key => $value) {
                DB::table('platform_settings')->insertOrIgnore(['key' => $key, 'value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ([['starter', 'Starter', 9900000, 1, 3, 100, 0, []], ['growth', 'Growth', 24900000, 2, 10, 500, 50, ['recipes', 'promotions', 'loyalty', 'advanced_reports', 'ai']], ['pro', 'Pro', 29900000, 5, 25, 2000, 200, ['recipes', 'promotions', 'loyalty', 'advanced_reports', 'ai']]] as [$code,$name,$price,$stores,$users,$products,$ai,$features]) {
                if (DB::table('subscription_plans')->where('code', $code)->exists()) {
                    continue;
                }
                DB::table('subscription_plans')->insert(['code' => $code, 'name' => $name, 'version' => 1, 'price_minor' => $price, 'billing_days' => 30, 'merchant_limit' => $stores, 'user_limit' => $users, 'product_limit' => $products, 'ai_daily_limit' => $ai, 'features' => json_encode($features), 'trial_days' => 14, 'staff_invitations' => true, 'is_default' => false, 'published' => true, 'recommended' => $code === 'pro', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }
}
