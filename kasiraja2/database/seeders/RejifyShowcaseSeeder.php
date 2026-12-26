<?php

namespace Database\Seeders;

use App\Domains\Operations\IngredientReceipts;
use App\Domains\Operations\Loyalty;
use App\Domains\Operations\Reservations;
use App\Domains\Operations\UniversalMenu;
use App\Domains\Platform\PlatformSettings;
use App\Domains\Platform\Sandbox;
use App\Domains\Subscription\PersonalReferral;
use App\Domains\Subscription\StorePlanCatalog;
use App\Domains\Subscription\TenantEntitlements;
use App\Domains\Tenancy\CreateMerchant;
use App\Domains\Tenancy\MerchantAccess;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RejifyShowcaseSeeder extends Seeder
{
    public const PASSWORD = 'CobaRejify2026!';

    public const OWNERS = [
        ['Budi Santoso', 'budi.santoso', 'Kopi Senja'], ['Siti Aminah', 'siti.aminah', 'Dapur Siti'],
        ['Andi Pratama', 'andi.pratama', 'Roti Pagi'], ['Dewi Lestari', 'dewi.lestari', 'Kedai Lestari'],
        ['Rizky Saputra', 'rizky.saputra', 'Ayam Sambal Kita'], ['Rina Wulandari', 'rina.wulandari', 'Teh Rindu'],
        ['Agus Setiawan', 'agus.setiawan', 'Warung Setia'], ['Maya Putri', 'maya.putri', 'Pasta Maya'],
        ['Fajar Hidayat', 'fajar.hidayat', 'Kopi Fajar'], ['Nadia Safitri', 'nadia.safitri', 'Rasa Nusantara'],
        ['Dimas Ramadhan', 'dimas.ramadhan', 'Bakery Dimas'], ['Lina Marlina', 'lina.marlina', 'Bistro Melati'],
    ];

    public const MEMBERS = [['Eko Prasetyo', 'eko.prasetyo'], ['Ratna Sari', 'ratna.sari'], ['Bayu Nugroho', 'bayu.nugroho'], ['Intan Permata', 'intan.permata'], ['Yoga Firmansyah', 'yoga.firmansyah'], ['Ayu Kartika', 'ayu.kartika']];

    public const MARKETERS = [['Dian Puspita', 'dian.puspita'], ['Rudi Hartono', 'rudi.hartono']];

    private function account(string $name, string $email, string $type = 'owner'): User
    {
        $user = User::firstOrCreate(['email' => $email.'@rejify.test'], ['name' => $name, 'password' => self::PASSWORD]);
        if (! $user->wasRecentlyCreated && (! $user->is_demo_account || $user->name !== $name)) {
            throw new \RuntimeException('Email contoh sudah dipakai akun lain: '.$email);
        }
        if ($user->wasRecentlyCreated) {
            $user->forceFill(['is_demo_account' => true, 'account_type' => $type, 'email_verified_at' => now()])->save();
        }
        app(PersonalReferral::class)->ensure($user);
        DB::table('referral_codes')->where('referrer_user_id', $user->id)->update(['is_demo' => true]);

        return $user;
    }

    public function run(): void
    {
        if (! \App\Support\DemoEnvironment::allowed()) {
            throw new \RuntimeException('Seeder contoh hanya lokal/pengujian.');
        }
        $this->call(KasirAjaSaasSeeder::class);
        foreach (self::OWNERS as $index => [$name,$email,$store]) {
            DB::transaction(function () use ($index, $name, $email, $store) {
                $owner = $this->account($name, $email);
                $marker = 'showcase-v1-'.$email;
                if (DB::table('platform_settings')->where('key', $marker)->exists()) {
                    return;
                }
                $tenant = DB::table('tenants')->insertGetId(['owner_id' => $owner->id, 'name' => $store, 'locale' => 'id', 'created_at' => now(), 'updated_at' => now()]);
                $shop = app(CreateMerchant::class)->forOwner($owner, $tenant, $store, 'Asia/Jakarta');
                app(TenantEntitlements::class)->startTrial($tenant);
                $plan = StorePlanCatalog::query()->where('code', 'pro')->firstOrFail();
                DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->update(['subscription_plan_id' => $plan->id, 'status' => 'active', 'ends_at' => now()->addMonthNoOverflow()]);
                $request = $this->request($owner);
                app(RejifyShowcaseStoreSeeder::class)->populate($request, $tenant, $shop);
                app(UniversalMenu::class)->ensure($shop);
                $this->storeExamples($request, $tenant, $shop);
                if ($index < count(self::MEMBERS)) {
                    [$memberName,$memberEmail] = self::MEMBERS[$index];
                    $member = $this->account($memberName, $memberEmail);
                    DB::table('merchant_memberships')->insert(['tenant_id' => $tenant, 'merchant_id' => $shop, 'user_id' => $member->id, 'created_at' => now(), 'updated_at' => now()]);
                    app(MerchantAccess::class)->provision($member, $shop, 'staff');
                }
                $status = $index % 4 === 1 ? 'trial' : 'active';
                $ends = $index === 10 ? now()->subDays(2) : ($index % 4 === 2 ? now()->addDays(3 + $index % 3) : now()->addMonthNoOverflow());
                DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->update(['status' => $status, 'ends_at' => $ends]);
                if ($index === 11) {
                    DB::table('users')->where('id', $owner->id)->update(['suspended_at' => now()]);
                    DB::table('tenants')->where('id', $tenant)->update(['suspended_at' => now()]);
                }
                DB::table('platform_settings')->insert(['key' => $marker, 'value' => json_encode(['tenant' => $tenant, 'merchant' => $shop]), 'created_at' => now(), 'updated_at' => now()]);
                app(PlatformSettings::class)->audit($owner->id, 'showcase.store_ready', ['store' => $store, 'fixture' => true]);
            });
        }
        foreach (self::MARKETERS as [$name,$email]) {
            DB::transaction(function () use ($name, $email) {
                $user = $this->account($name, $email, 'marketing');
                app(Sandbox::class)->create($this->request($user));
            });
        }
        $this->extraExamples();
        $this->platformExamples();
        $this->command?->info('20 akun contoh siap. Panduan: docs/DEMO_GUIDE.md. Password akun baru: '.self::PASSWORD);
    }

    private function request(User $user, array $body = [], string $method = 'POST'): Request
    {
        $r = Request::create('/', $method, $body);
        $r->setLaravelSession(app('session')->driver());
        $r->setUserResolver(fn () => $user);

        return $r;
    }

    private function storeExamples(Request $r, int $tenant, int $shop): void
    {
        $owner = $r->user();
        DB::table('merchants')->where('id', $shop)->update(['bank_name' => 'Bank Contoh', 'bank_account_name' => $owner->name, 'bank_account_number' => '0001234567']);
        $config = ['enabled' => true, 'duration_minutes' => 90, 'grace_minutes' => 15, 'schedule' => array_map(fn ($day) => ['day' => $day, 'closed' => false, 'open' => '09:00', 'close' => '22:00'], range(0, 6))];
        app(Reservations::class)->settings($this->request($owner, $config, 'PUT'), $shop);
        $table = DB::table('dining_tables')->where('merchant_id', $shop)->value('id');
        $start = now('Asia/Jakarta')->addDay()->setTime(12, 0)->utc();
        DB::table('table_reservations')->insert(['merchant_id' => $shop, 'table_id' => $table, 'customer_name' => 'Sari Utami', 'party_size' => 2, 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(90), 'status' => 'confirmed', 'notes' => 'Contoh reservasi makan siang', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['Modal awal kas', 'in', 'capital', 100000000], ['Pembelian perlengkapan', 'out', 'other', 15000000]] as [$title,$direction,$category,$amount]) {
            DB::table('cashflow_entries')->insert(['merchant_id' => $shop, 'user_id' => $owner->id, 'user_name' => $owner->name, 'title' => $title, 'direction' => $direction, 'method' => 'cash', 'category' => $category, 'amount_minor' => $amount, 'source' => 'manual', 'request_id' => md5('showcase-'.$shop.$category), 'request_hash' => hash('sha256', 'showcase-'.$shop.$category), 'notes' => 'Contoh lokal untuk mempelajari arus kas', 'occurred_at' => now(), 'created_at' => now()]);
        }
        $item = DB::table('inventory_items')->where('merchant_id', $shop)->where('kind', 'ingredients')->first();
        DB::table('ingredient_conversions')->insertOrIgnore(['inventory_item_id' => $item->id, 'code' => 'pak', 'base_quantity' => 1000, 'created_at' => now(), 'updated_at' => now()]);
        app(IngredientReceipts::class)->receive($this->request($owner, ['request_id' => md5('showcase-receipt-'.$shop), 'quantity' => '1000', 'unit' => $item->unit, 'total_cost' => '50000', 'occurred_at' => now()->toIso8601String(), 'note' => 'Contoh pembelian bahan baku']), $shop, $item->id);
    }

    private function extraExamples(): void
    {
        if (DB::table('platform_settings')->where('key', 'showcase-extras-v1')->exists()) {
            return;
        }
        DB::transaction(function () {
            foreach (self::OWNERS as [$name,$email,$store]) {
                $owner = User::where('email', $email.'@rejify.test')->firstOrFail();
                $tenant = DB::table('tenants')->where('owner_id', $owner->id)->where('is_sandbox', false)->value('id');
                $shop = DB::table('merchants')->where('tenant_id', $tenant)->value('id');
                $customer = DB::table('customers')->where('merchant_id', $shop)->first();
                $phone = '+62812'.str_pad((string) $customer->id, 8, '0', STR_PAD_LEFT);
                DB::table('customers')->where('id', $customer->id)->whereNull('phone')->update(['phone' => $phone, 'phone_normalized' => $phone, 'pin_hash' => Hash::make('123456'), 'pin_version' => 1]);
                $loyalty = app(Loyalty::class);
                $account = $loyalty->account($shop, $customer->id);
                $loyalty->entry($account, 25, 'adjustment', 'showcase-points-'.$shop, 'Poin contoh untuk mencoba penukaran voucher', $owner->id);
                DB::table('merchant_ai_settings')->insertOrIgnore(['merchant_id' => $shop, 'waiter_enabled' => true, 'translations_enabled' => true, 'daily_limit' => 200, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach (self::MARKETERS as $i => [$name,$email]) {
                $user = User::where('email', $email.'@rejify.test')->firstOrFail();
                $tenant = DB::table('tenants')->where('owner_id', $user->id)->where('is_sandbox', true)->value('id');
                $shop = DB::table('merchants')->where('tenant_id', $tenant)->whereNull('archived_at')->value('id');
                DB::table('users')->whereIn('id', DB::table('merchant_memberships')->where('merchant_id', $shop)->where('user_id', '!=', $user->id)->pluck('user_id'))->where('name', 'Staf Sandbox')->update(['name' => 'Kasir Demo '.explode(' ', $name)[0], 'email' => 'kasir.'.explode('.', $email)[0].'@demo.rejify.test', 'is_demo_account' => true]);
                foreach (['success', 'error'] as $status) {
                    DB::table('ai_calls')->insert(['merchant_id' => $shop, 'purpose' => 'waiter', 'model' => 'simulasi-demo', 'status' => $status, 'input_tokens' => 50, 'output_tokens' => $status === 'success' ? 100 : 0, 'error_code' => $status === 'error' ? 'DEMO_SIMULATED' : null, 'created_at' => now(), 'updated_at' => now()]);
                }
                $plan = StorePlanCatalog::query()->where('code', 'pro')->firstOrFail();
                foreach (['pending', 'failed', 'expired'] as $status) {
                    DB::table('gateway_payments')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant, 'plan_id' => $plan->id, 'business_id' => 'sandbox-'.$tenant, 'request_key' => md5('showcase-gateway-'.$tenant.$status), 'request_hash' => hash('sha256', 'showcase-'.$tenant.$status), 'purpose' => 'subscription', 'status' => $status, 'amount_minor' => $plan->price_minor, 'snapshot' => json_encode(['plan_name' => $plan->name, 'unit_price_minor' => $plan->price_minor, 'period_unit' => 'month', 'billing_days' => 30, 'actor_id' => $user->id, 'actor_name' => $name]), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            DB::table('platform_settings')->insert(['key' => 'showcase-extras-v1', 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    private function platformExamples(): void
    {
        if (DB::table('platform_settings')->where('key', 'showcase-platform-v1')->exists()) {
            return;
        }
        DB::transaction(function () {
            foreach (self::OWNERS as $i => [$name,$email,$store]) {
                $owner = User::where('email', $email.'@rejify.test')->firstOrFail();
                $tenant = DB::table('tenants')->where('owner_id', $owner->id)->first();
                $sub = DB::table('tenant_subscriptions')->where('tenant_id', $tenant->id)->first();
                $event = DB::table('platform_subscription_events')->insertGetId(['tenant_id' => $tenant->id, 'subscription_plan_id' => $sub->subscription_plan_id, 'actor_id' => $owner->id, 'actor_name' => $name, 'kind' => 'payment_verified', 'request_key' => md5('showcase-sub-'.$tenant->id), 'amount_minor' => 29900000, 'reference' => 'CONTOH-LANGGANAN-'.($i + 1), 'notes' => 'Simulasi lokal, bukan penerimaan bisnis nyata', 'after_snapshot' => json_encode([...((array) $sub), 'period_unit' => 'month', 'unit_price_minor' => 29900000, 'billing_days' => 30, 'periods' => 1, 'plan_name' => 'Pro']), 'created_at' => now()->subDays($i)]);
                if ($i < 2) {
                    $marketer = User::where('email', self::MARKETERS[$i][1].'@rejify.test')->firstOrFail();
                    $code = DB::table('referral_codes')->where('referrer_user_id', $marketer->id)->first();
                    $ref = DB::table('tenant_referrals')->insertGetId(['tenant_id' => $tenant->id, 'referral_code_id' => $code->id, 'code_snapshot' => $code->code, 'rate_bps' => $code->rate_bps, 'is_demo' => true, 'created_at' => now()->subDays(10)]);
                    DB::table('referral_commissions')->insert(['tenant_referral_id' => $ref, 'platform_subscription_event_id' => $event, 'source_amount_minor' => 29900000, 'amount_minor' => (int) floor(29900000 * $code->rate_bps / 10000), 'status' => 'pending', 'is_demo' => true, 'created_at' => now()]);
                }
                $id = DB::table('security_events')->insertGetId(['kind' => $i % 2 ? 'login_failed' : 'login_success', 'risk' => $i % 2 ? 'medium' : 'info', 'ip_key' => hash('sha256', 'showcase-'.$i), 'ip' => Crypt::encryptString('192.0.2.'.($i + 1)), 'user_id' => $owner->id, 'device' => 'Chrome · Desktop contoh', 'route' => 'POST login (fixture)', 'status' => $i % 2 ? 422 : 200, 'created_at' => now()->subMinutes($i * 15)]);
                if ($i === 1) {
                    DB::table('security_incidents')->insert(['fingerprint' => hash('sha256', 'showcase-incident'), 'event_id' => $id, 'hits' => 3, 'state' => 'open', 'note' => 'Simulasi peringatan login, bukan kejadian nyata', 'updated_at' => now()]);
                }
            }
            foreach ([['Panduan mencoba rejify', 'Gunakan akun contoh pada panduan demo untuk menjelajahi fitur toko.', 'info', true], ['Contoh pengumuman terjadwal', 'Pengumuman ini belum dipublikasikan.', 'warning', false]] as [$title,$body,$level,$enabled]) {
                DB::table('platform_announcements')->insert(['title' => $title, 'body' => $body, 'level' => $level, 'audience' => 'merchant', 'starts_at' => now(), 'ends_at' => now()->addMonth(), 'enabled' => $enabled, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('platform_settings')->insert(['key' => 'showcase-platform-v1', 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        });
    }
}
