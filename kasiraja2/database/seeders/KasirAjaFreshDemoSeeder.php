<?php

namespace Database\Seeders;

use App\Domains\Ai\CatalogTranslations;
use App\Domains\Operations\CashShifts;
use App\Domains\Operations\IngredientReceipts;
use App\Domains\Operations\InventoryValuation;
use App\Domains\Operations\PosSales;
use App\Domains\Operations\Reservations;
use App\Domains\Operations\SalePricing;
use App\Domains\Operations\SalePromotions;
use App\Domains\Operations\SaleTax;
use App\Domains\Operations\StoreAssets;
use App\Domains\Operations\UniversalMenu;
use App\Domains\Tenancy\MerchantAccess;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class KasirAjaFreshDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Fixture hanya untuk lokal/pengujian.');
        }
        $this->call([KasirAjaSaasSeeder::class, KasirAjaCafeSeeder::class, StoreOperationsDefaultsSeeder::class]);
        $owner = User::where('email', 'admin@kasiraja.test')->where('is_demo_account', true)->firstOrFail();
        $tenant = DB::table('tenants')->where('owner_id', $owner->id)->where('name', 'KasirAja Demo')->firstOrFail();
        $this->rebindDemoAccounts($tenant->id);
        $marker = 'fresh-demo-v2-'.$tenant->id;
        if (DB::table('platform_settings')->where('key', $marker)->exists()) {
            $this->englishFixtures($tenant->id);
            $this->financialExamples($tenant->id);

            return;
        }
        abort_if(DB::table('sales_orders')->whereIn('merchant_id', DB::table('merchants')->where('tenant_id', $tenant->id)->select('id'))->exists(), 409, 'Tenant demo sudah berisi transaksi lama. Gunakan pratinjau reset-demo untuk membangun ulang.');
        $admin = User::where('is_platform_admin', true)->where('is_demo_account', true)->firstOrFail();
        DB::transaction(function () use ($tenant, $admin, $marker) {
            DB::table('tenants')->where('id', $tenant->id)->lockForUpdate()->firstOrFail();
            foreach (DB::table('product_categories')->where('tenant_id', $tenant->id)->whereNull('parent_id')->get() as $c) {
                $kind = in_array($c->name, ['Kopi', 'Non-kopi', 'Minuman']) ? 'beverage' : (in_array($c->name, ['Makanan', 'Kudapan']) ? 'food' : 'other');
                DB::table('product_categories')->where('id', $c->id)->orWhere('parent_id', $c->id)->update(['menu_kind' => $kind]);
            }
            DB::table('products')->where('tenant_id', $tenant->id)->whereNull('deleted_at')->whereNull('cost_price')->update(['cost_price' => '0']);
            DB::table('products')->where('tenant_id', $tenant->id)->whereNull('deleted_at')->update(['custom_tags' => json_encode(['Pilihan toko'])]);
            foreach (DB::table('merchants')->where('tenant_id', $tenant->id)->whereNull('archived_at')->get() as $shop) {
                DB::table('merchant_memberships')->insertOrIgnore(['tenant_id' => $tenant->id, 'merchant_id' => $shop->id, 'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
                app(MerchantAccess::class)->provision($admin, $shop->id, 'admin');
                $session = app('session')->driver();
                $session->put('merchant_id', $shop->id);
                $request = function (array $d) use ($session, $admin) {
                    $r = Request::create('/', 'POST', $d);
                    $r->setLaravelSession($session);
                    $r->setUserResolver(fn () => $admin);

                    return $r;
                };
                foreach (DB::table('inventory_items')->where('merchant_id', $shop->id)->where('kind', 'ingredients')->get() as $i) {
                    $old = (int) $i->stock_units;
                    if ($old) {
                        $v = app(InventoryValuation::class)->move($i, -$old);
                        DB::table('inventory_movements')->insert([...$v, 'inventory_item_id' => $i->id, 'user_id' => $admin->id, 'request_id' => bin2hex(random_bytes(16)), 'delta_units' => -$old, 'balance_units' => 0, 'unit' => $i->unit, 'note' => 'Penyesuaian saldo awal fixture baru', 'created_at' => now()]);
                    }
                    $price = match (true) {
                        str_contains($i->name, 'Susu segar') => 31,str_contains($i->name, 'Susu oat') => 40,str_contains($i->name, 'Biji kopi') => 250,str_contains($i->name, 'Telur') => 2500,$i->unit === 'ml' => 20,$i->unit === 'g' => 30,default => 2000
                    };
                    DB::table('ingredient_conversions')->insertOrIgnore(['inventory_item_id' => $i->id, 'code' => 'dus', 'base_quantity' => 12000, 'created_at' => now(), 'updated_at' => now()]);
                    foreach ([0, 1] as $batch) {
                        $qty = in_array($i->unit, ['g', 'ml']) ? 50000 : 1000;
                        $value = $qty * ($price + ($batch && $price !== 31 ? 1 : 0));
                        app(IngredientReceipts::class)->receive($request(['request_id' => bin2hex(random_bytes(16)), 'quantity' => (string) $qty, 'unit' => $i->unit, 'total_cost' => (string) $value, 'occurred_at' => now()->toIso8601String(), 'note' => 'Pembelian fixture batch '.($batch + 1)]), $shop->id, $i->id);
                    }
                }
                foreach (DB::table('inventory_items')->where('merchant_id', $shop->id)->where('is_asset', true)->get() as $i) {
                    DB::table('inventory_items')->where('id', $i->id)->update(['stock_units' => 300000, 'asset_damaged' => 0, 'asset_missing' => 0, 'asset_maintenance' => 0]);
                }
                DB::table('inventory_items')->where('merchant_id', $shop->id)->where('is_asset', false)->where('kind', 'packaging')->whereNull('cost_price')->update(['cost_price' => '500']);
                $asset = DB::table('inventory_items')->where('merchant_id', $shop->id)->where('is_asset', true)->first();
                if ($asset) {
                    foreach ([['damage', 2], ['maintenance', 1], ['loss', 1]] as [$action,$quantity]) {
                        app(StoreAssets::class)->audit($request(['action' => $action, 'quantity' => $quantity, 'reason' => 'Contoh audit '.$action]), $shop->id, $asset->id);
                    }
                }
                $customer = DB::table('customers')->insertGetId(['merchant_id' => $shop->id, 'name' => 'Pelanggan Demo', 'phone' => '+628120000'.str_pad((string) $shop->id, 4, '0', STR_PAD_LEFT), 'phone_normalized' => '+628120000'.str_pad((string) $shop->id, 4, '0', STR_PAD_LEFT), 'pin_hash' => Hash::make('123456'), 'pin_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
                foreach (range(1, 6) as $n) {
                    DB::table('dining_tables')->insertOrIgnore(['merchant_id' => $shop->id, 'name' => 'Meja '.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'capacity' => 4, 'created_at' => now(), 'updated_at' => now()]);
                }app(UniversalMenu::class)->ensure($shop->id);
                foreach (DB::table('products')->where('tenant_id', $tenant->id)->whereNull('deleted_at')->get() as $mapped) {
                    foreach (['dine_in', 'takeaway'] as $mode) {
                        DB::table('fulfillment_packaging')->insertOrIgnore(['merchant_id' => $shop->id, 'product_id' => $mapped->id, 'variant_key' => 0, 'fulfillment' => $mode, 'inventory_item_id' => null, 'quantity' => 1, 'price_included' => true]);
                    }
                }
                $products = DB::table('products')->where('tenant_id', $tenant->id)->whereNull('deleted_at')->get();
                abort_unless($products->count() === 50, 409, 'Fixture harus tepat 50 produk.');
                foreach ([['Diskon menu pilihan', 'discounts', null, 'selected'], ['Voucher seluruh menu', 'vouchers', 'DEMO10', 'all']] as [$name,$kind,$code,$scope]) {
                    DB::table('sales_promotions')->insert(['merchant_id' => $shop->id, 'name' => $name, 'kind' => $kind, 'code' => $code, 'type' => 'percentage', 'value_units' => 1000, 'product_scope' => $scope, 'product_ids' => $scope === 'selected' ? json_encode($products->take(5)->pluck('id')->all()) : null, 'rules_version' => 3, 'is_active' => true, 'min_purchase_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
                }
                app(CashShifts::class)->store($request(['request_id' => bin2hex(random_bytes(16)), 'name' => 'Shift demo baru', 'opening_amount' => '100000']), $shop->id);
                foreach ($products->where('is_active', true)->values() as $index => $p) {
                    $variant = $p->has_variants ? DB::table('product_variants')->where('product_id', $p->id)->where('is_active', true)->first() : null;
                    $addons = [];
                    foreach (DB::table('product_addon_groups as pg')->join('addon_groups as g', 'g.id', '=', 'pg.group_id')->where('pg.product_id', $p->id)->where('g.is_active', true)->get(['g.id', 'g.min_selections']) as $g) {
                        $addons = [...$addons, ...DB::table('addon_options')->where('group_id', $g->id)->where('is_active', true)->whereNull('deleted_at')->orderBy('id')->limit($g->min_selections)->pluck('id')->all()];
                    }
                    $quantity = 1 + $index % 4;
                    $items = [['product_id' => $p->id, 'variant_id' => $variant?->id, 'quantity' => $quantity, 'addon_ids' => $addons]];
                    $mode = $index % 2 ? 'dine_in' : 'takeaway';
                    $quote = app(SalePricing::class)->prepare($tenant->id, $shop->id, $items, fulfillment: $mode);
                    $prom = app(SalePromotions::class)->calculate($shop->id, $quote['total'], [], $quote['lines']);
                    $total = app(SaleTax::class)->calculate($shop->id, $prom['total_minor'])['total_minor'];
                    $created = app(PosSales::class)->checkout($request(['request_id' => bin2hex(random_bytes(16)), 'items' => $items, 'fulfillment' => $mode, 'customer_id' => $customer, 'method' => 'cash', 'paid' => true, 'received_amount' => (string) ($total / 100), 'expected_total_minor' => $total]), $shop->id)->getData(true);
                    if ($index % 3 !== 0) {
                        DB::table('sales_orders')->where('id', $created['id'])->update(['status' => 'completed', 'kitchen_completed_at' => now(), 'kitchen_version' => 1]);
                    }
                }
                $config = ['enabled' => true, 'duration_minutes' => 90, 'grace_minutes' => 15, 'schedule' => array_map(fn ($day) => ['day' => $day, 'closed' => false, 'open' => '09:00', 'close' => '22:00'], range(0, 6))];
                $settingsRequest = $request($config);
                $settingsRequest->setMethod('PUT');
                app(Reservations::class)->settings($settingsRequest, $shop->id);
                $table = DB::table('dining_tables')->where('merchant_id', $shop->id)->first();
                $start = now($shop->timezone)->addDay()->setTime(12, 0)->format('Y-m-d\TH:i');
                $reservation = app(Reservations::class)->create($request(['starts_at' => $start, 'party_size' => 2, 'customer_id' => $customer, 'customer_name' => 'Pelanggan Demo', 'table_id' => $table->id, 'notes' => 'Contoh reservasi pelanggan']), $shop->id)->getData(true);
                app(Reservations::class)->update($request(['version' => 0, 'status' => 'confirmed', 'table_id' => $table->id]), $shop->id, $reservation['id']);
            }
            $translations = app(CatalogTranslations::class);
            $translations->sync($tenant->id);
            foreach (DB::table('catalog_translations')->where('tenant_id', $tenant->id)->get() as $row) {
                DB::table('catalog_translations')->where('id', $row->id)->update(['status' => 'success', 'translated_text' => strtr($row->source_text, ['Susu' => 'Milk', 'Kopi' => 'Coffee', 'Ayam' => 'Chicken', 'Nasi' => 'Rice', 'Gelas' => 'Glass', 'Piring' => 'Plate', 'Meja' => 'Table', 'Tambahan' => 'Extra', 'Tanpa' => 'Without', 'Gula' => 'Sugar', 'Panas' => 'Hot', 'Dingin' => 'Iced', 'Pilihan toko' => 'Store selection']), 'error_code' => null]);
            }
            DB::table('platform_settings')->insert(['key' => $marker, 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->englishFixtures($tenant->id);
        $this->financialExamples($tenant->id);
    }

    private function rebindDemoAccounts(int $tenant): void
    {
        $tenantRow = DB::table('tenants')->where('id', $tenant)->where('name', 'KasirAja Demo')->firstOrFail();
        $owner = User::whereKey($tenantRow->owner_id)->where('is_demo_account', true)->firstOrFail();
        $shops = DB::table('merchants')->where('tenant_id', $tenant)->whereNull('archived_at')->get();
        foreach (DB::table('platform_settings')->where('key', 'like', 'demo-rebind-%')->get() as $setting) {
            $mapping = json_decode($setting->value, true);
            $user = User::whereKey($mapping['user_id'] ?? 0)->where('is_demo_account', true)->first();
            if (! $user) {
                continue;
            }foreach ($mapping['memberships'] ?? [] as $membership) {
                $shop = $shops->firstWhere('name', $membership['name']);
                if (! $shop) {
                    continue;
                }DB::table('merchant_memberships')->insertOrIgnore(['tenant_id' => $tenant, 'merchant_id' => $shop->id, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
                app(MerchantAccess::class)->provision($user, $shop->id, $membership['role'] ?? 'staff');
            }if (! $user->is_platform_admin) {
                $preferred = $shops->firstWhere('name', $mapping['preferred'] ?? '');
                if ($preferred && DB::table('merchant_memberships')->where('merchant_id', $preferred->id)->where('user_id', $user->id)->exists()) {
                    $user->forceFill(['assigned_merchant_id' => $preferred->id])->save();
                }
            }
        }
        // Explicit fixture provisioning, never a fallback for normal archived merchant accounts.
        foreach (DB::table('merchant_memberships')->where('tenant_id', $tenant)->pluck('user_id')->unique() as $id) {
            $user = User::whereKey($id)->where('is_demo_account', true)->where('is_platform_admin', false)->first();
            if (! $user) {
                continue;
            }$active = $shops->firstWhere('id', $user->assigned_merchant_id);
            if ($active) {
                continue;
            }$preferred = $shops->firstWhere('name', $user->id === $owner->id ? 'Demo Cabang' : 'Demo Pusat');
            if ($preferred && DB::table('merchant_memberships')->where('merchant_id', $preferred->id)->where('user_id', $user->id)->exists()) {
                $user->forceFill(['assigned_merchant_id' => $preferred->id])->save();
            }
        }
    }

    private function englishFixtures(int $tenant): void
    {
        $marker = 'fresh-english-v1-'.$tenant;
        if (DB::table('platform_settings')->where('key', $marker)->exists()) {
            return;
        }
        abort_unless(DB::table('tenants as t')->join('users as u', 'u.id', '=', 't.owner_id')->where('t.id', $tenant)->where('t.name', 'KasirAja Demo')->where('u.is_demo_account', true)->exists(), 403);
        $fixtures = json_decode(file_get_contents(database_path('seeders/data/cafe-translations-en.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($fixtures as $source => $target) {
            DB::table('catalog_translations')->where('tenant_id', $tenant)->where('source_hash', hash('sha256', $source))->where('target_locale', 'en')->update(['translated_text' => $target, 'status' => 'success', 'error_code' => null, 'updated_at' => now()]);
        }
        DB::table('platform_settings')->insert(['key' => $marker, 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function financialExamples(int $tenant): void
    {
        $marker = 'fresh-financial-v1-'.$tenant;
        if (DB::table('platform_settings')->where('key', $marker)->exists()) {
            return;
        }
        DB::transaction(function () use ($tenant, $marker) {
            $owner = DB::table('tenants as t')->join('users as u', 'u.id', '=', 't.owner_id')->where('t.id', $tenant)->where('u.is_demo_account', true)->where('t.name', 'KasirAja Demo')->firstOrFail();
            foreach (DB::table('merchants')->where('tenant_id', $tenant)->whereNull('archived_at')->get() as $shop) {
                $original = DB::table('sales_orders')->where('merchant_id', $shop->id)->where('payment_status', 'paid')->orderBy('id')->first();
                if (! $original) {
                    continue;
                }$actor = User::findOrFail($original->user_id);
                abort_unless($actor->is_demo_account, 403);
                $session = app('session')->driver();
                $session->put('merchant_id', $shop->id);
                $request = function ($body) use ($actor, $session) {
                    $r = Request::create('/', 'POST', $body);
                    $r->setLaravelSession($session);
                    $r->setUserResolver(fn () => $actor);

                    return $r;
                };
                app(PosSales::class)->reverse($request(['request_id' => substr(hash('sha256', 'fresh-refund-'.$shop->id), 0, 32), 'reason' => 'Contoh pengembalian fixture lengkap']), $shop->id, $original->id);
                $line = DB::table('sales_order_lines')->where('order_id', $original->id)->firstOrFail();
                $items = [['product_id' => $line->product_id, 'variant_id' => $line->variant_id, 'quantity' => 1, 'addon_ids' => collect(json_decode($line->addons, true))->pluck('id')->all()]];
                $quote = app(SalePricing::class)->prepare($tenant, $shop->id, $items, fulfillment: $original->fulfillment);
                $p = app(SalePromotions::class)->calculate($shop->id, $quote['total'], ['voucher_code' => 'DEMO10'], $quote['lines']);
                $total = app(SaleTax::class)->calculate($shop->id, $p['total_minor'])['total_minor'];
                app(PosSales::class)->checkout($request(['request_id' => substr(hash('sha256', 'fresh-voucher-'.$shop->id), 0, 32), 'items' => $items, 'fulfillment' => $original->fulfillment, 'voucher_code' => 'DEMO10', 'method' => 'cash', 'paid' => true, 'received_amount' => (string) ($total / 100), 'expected_total_minor' => $total]), $shop->id);
            }
            DB::table('platform_settings')->insert(['key' => $marker, 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        });
    }
}
