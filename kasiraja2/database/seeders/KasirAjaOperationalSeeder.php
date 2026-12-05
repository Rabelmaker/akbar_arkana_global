<?php

namespace Database\Seeders;

use App\Domains\Operations\CashLedger;
use App\Domains\Operations\CustomerOrders;
use App\Domains\Operations\SalePricing;
use App\Domains\Operations\SaleStock;
use App\Domains\Tenancy\MerchantAccess;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class KasirAjaOperationalSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(MerchantAccess $access, SalePricing $pricing, SaleStock $stock, CashLedger $ledger): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Seeder operasional hanya untuk lokal/pengujian.');
        }
        $this->call(KasirAjaDemoSeeder::class);
        $demoOwner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
        $demoTenant = DB::table('tenants')->where('owner_id', $demoOwner->id)->value('id');
        if (DB::table('products')->where('tenant_id', $demoTenant)->where('sku', 'CF50-01')->exists()) {
            $this->call(KasirAjaCafeSeeder::class);

            return;
        }

        DB::transaction(function () use ($access, $pricing, $stock, $ledger): void {
            $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
            $tenant = DB::table('tenants')->where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
            if (! $owner->is_demo_account || $tenant->name !== 'KasirAja Demo') {
                throw new RuntimeException('Tenant bukan fixture demo.');
            }
            $viewer = User::where('email', 'demo.operasional@kasiraja.test')->first();
            if ($viewer && ! $viewer->is_demo_account) {
                throw new RuntimeException('Alamat demo digunakan akun lain.');
            }
            if (! $viewer) {
                $viewer = new User(['name' => 'Pengelola Demo Operasional', 'email' => 'demo.operasional@kasiraja.test', 'password' => 'DemoKasirAja2026!']);
                $viewer->forceFill(['is_demo_account' => true, 'email_verified_at' => now()])->save();
            }
            DB::table('tenant_subscriptions')->where('tenant_id', $tenant->id)->where('ends_at', '<=', now())->update(['status' => 'trial', 'ends_at' => now()->addDays(30), 'updated_at' => now()]);
            $categories = [];
            foreach (['Demo Kopi', 'Demo Non-Kopi', 'Demo Makanan'] as $i => $name) {
                $categories[] = $this->record('product_categories', ['tenant_id' => $tenant->id, 'name_key' => mb_strtolower($name), 'parent_id' => null], ['name' => $name, 'code' => (string) Str::ulid(), 'sort_order' => $i]);
            }
            $catalogue = [
                ['Kopi Susu Gula Aren', 'KOPI-SUSU', 25000, 0], ['Americano', 'AMERICANO', 22000, 0], ['Cappuccino', 'CAPPUCCINO', 28000, 0],
                ['Matcha Latte', 'MATCHA', 30000, 1], ['Cokelat Susu', 'COKELAT', 27000, 1], ['Lemon Tea', 'LEMON-TEA', 18000, 1],
                ['Croissant Butter', 'CROISSANT', 24000, 2], ['Roti Panggang', 'ROTI', 20000, 2], ['Nasi Ayam Sambal', 'NASI-AYAM', 35000, 2],
            ];
            $products = [];
            foreach ($catalogue as [$name, $sku, $price, $category]) {
                $id = $this->record('products', ['tenant_id' => $tenant->id, 'sku' => 'DEMO-'.$sku], ['category_id' => $categories[$category], 'name' => $name,
                    'selling_price' => $price, 'cost_price' => (string) ($price / 2), 'type' => 'recipe', 'is_active' => true, 'description' => 'Menu sintetis untuk mencoba alur KasirAja.']);
                $products[] = $id;
            }
            $this->record('product_variants', ['tenant_id' => $tenant->id, 'sku' => 'DEMO-KOPI-BESAR'], ['product_id' => $products[0], 'name' => 'Besar', 'name_key' => 'besar', 'selling_price' => '30000', 'is_active' => true]);
            $group = $this->record('addon_groups', ['tenant_id' => $tenant->id, 'name_key' => 'demo tambahan'], ['name' => 'Demo Tambahan', 'min_selections' => 0, 'max_selections' => 2, 'is_active' => true]);
            foreach (['Extra shot' => 5000, 'Susu oat' => 7000] as $name => $delta) {
                $this->record('addon_options', ['group_id' => $group, 'name_key' => mb_strtolower($name)], ['tenant_id' => $tenant->id, 'name' => $name, 'price_delta' => $delta, 'is_active' => true]);
            }
            DB::table('product_addon_groups')->insertOrIgnore(['tenant_id' => $tenant->id, 'product_id' => $products[0], 'group_id' => $group]);

            foreach (DB::table('merchants')->where('tenant_id', $tenant->id)->whereIn('name', ['Demo Pusat', 'Demo Cabang'])->get() as $branch) {
                DB::table('merchants')->where('id', $branch->id)->lockForUpdate()->first();
                DB::table('merchant_memberships')->insertOrIgnore(['tenant_id' => $tenant->id, 'merchant_id' => $branch->id, 'user_id' => $viewer->id, 'created_at' => now(), 'updated_at' => now()]);
                $access->provision($viewer, $branch->id, MerchantAccess::ADMIN);
                $tables = [];
                foreach (range(1, 6) as $number) {
                    $tables[] = $this->record('dining_tables', ['merchant_id' => $branch->id, 'name' => 'Demo Meja '.str_pad((string) $number, 2, '0', STR_PAD_LEFT)], ['capacity' => $number <= 3 ? 2 : 4]);
                }
                foreach (['Nadia', 'Budi', 'Sari'] as $name) {
                    $this->record('customers', ['merchant_id' => $branch->id, 'name' => 'Demo '.$name], ['email' => strtolower($name).'@example.test', 'phone' => null]);
                }
                $ingredient = $this->record('inventory_items', ['merchant_id' => $branch->id, 'name' => 'Demo bahan resep', 'kind' => 'ingredients'], ['unit' => 'g', 'cost_price' => '0']);
                $packaging = $this->record('inventory_items', ['merchant_id' => $branch->id, 'name' => 'Demo kemasan', 'kind' => 'packaging'], ['unit' => 'pcs', 'cost_price' => '0']);
                foreach ([$ingredient => 100000000, $packaging => 10000000] as $item => $units) {
                    $key = $this->key('opening:'.$branch->id.':'.$item);
                    if (! DB::table('inventory_movements')->where('inventory_item_id', $item)->where('request_id', $key)->exists()) {
                        $record = DB::table('inventory_items')->where('id', $item)->firstOrFail();
                        $balance = (int) $record->stock_units + $units;
                        DB::table('inventory_items')->where('id', $item)->update(['stock_units' => $balance]);
                        DB::table('inventory_movements')->insert(['inventory_item_id' => $item, 'user_id' => $viewer->id, 'request_id' => $key, 'delta_units' => $units, 'balance_units' => $balance, 'unit' => $record->unit, 'note' => 'Saldo awal sintetis demo', 'created_at' => now('UTC')]);
                    }
                }
                foreach ($products as $product) {
                    $this->record('recipe_components', ['merchant_id' => $branch->id, 'product_id' => $product, 'inventory_item_id' => $ingredient], ['quantity' => '18.0000']);
                    DB::table('product_packaging')->insertOrIgnore(['merchant_id' => $branch->id, 'product_id' => $product, 'inventory_item_id' => $packaging, 'quantity' => '1.0000']);
                }
                foreach (['discounts' => null, 'vouchers' => 'DEMO10'] as $kind => $code) {
                    $this->record('sales_promotions', ['merchant_id' => $branch->id, 'name' => 'Demo diskon 10%', 'kind' => $kind], ['code' => $code, 'type' => 'percentage', 'value_units' => 1000, 'min_purchase_minor' => 2500000, 'max_discount_minor' => 1000000, 'max_uses' => 100, 'is_active' => true]);
                }
                $historyKey = $this->key('history:'.$branch->id);
                $history = $this->record('cashier_shifts', ['merchant_id' => $branch->id, 'request_id' => $historyKey], ['user_id' => $viewer->id, 'cashier_name' => $viewer->name, 'name' => 'Demo Riwayat', 'opening_minor' => 20000000, 'opened_at' => now('UTC')->subDays(7), 'request_hash' => hash('sha256', $historyKey)], false);
                foreach (range(6, 0) as $day) {
                    $key = $this->key('sale:'.$branch->id.':'.$day);
                    if (DB::table('sales_orders')->where('merchant_id', $branch->id)->where('request_id', $key)->exists()) {
                        continue;
                    }
                    $when = now('UTC')->subDays($day)->subMinutes(20);
                    $method = ['cash', 'transfer', 'qris_static'][$day % 3];
                    foreach (['dine_in', 'takeaway'] as $mode) {
                        DB::table('fulfillment_packaging')->insertOrIgnore(['merchant_id' => $branch->id, 'product_id' => $products[$day], 'variant_key' => 0, 'fulfillment' => $mode, 'inventory_item_id' => $mode === 'takeaway' ? $packaging : null, 'quantity' => 1, 'price_included' => true]);
                    }
                    $sale = $pricing->prepare($tenant->id, $branch->id, [['product_id' => $products[$day], 'packaging_id' => $packaging, 'variant_id' => null, 'addon_ids' => [], 'quantity' => $day % 2 + 1]]);
                    $order = DB::table('sales_orders')->insertGetId(['merchant_id' => $branch->id, 'user_id' => $viewer->id, 'cashier_name' => $viewer->name, 'opened_shift_id' => $history, 'paid_shift_id' => $history,
                        'customer_name' => 'Pelanggan Demo', 'table_id' => $tables[0], 'table_name' => 'Demo Meja 01', 'method' => $method, 'status' => 'completed', 'payment_status' => 'paid',
                        'subtotal_minor' => $sale['total'], 'total_minor' => $sale['total'], 'received_minor' => $sale['total'], 'stock_snapshot' => json_encode($sale['stock'], JSON_THROW_ON_ERROR), 'request_id' => $key, 'request_hash' => hash('sha256', $key), 'created_at' => $when, 'paid_at' => $when, 'updated_at' => $when]);
                    foreach ($sale['lines'] as $line) {
                        DB::table('sales_order_lines')->insert(['order_id' => $order, ...$line]);
                    }
                    $stock->apply($branch->id, $viewer->id, $order, $sale['stock']);
                    DB::table('cashflow_entries')->insert(['merchant_id' => $branch->id, 'shift_id' => $history, 'user_id' => $viewer->id, 'user_name' => $viewer->name, 'order_id' => $order, 'source' => 'sale',
                        'title' => 'Penjualan Demo #'.$order, 'direction' => 'in', 'method' => $method, 'category' => 'other', 'amount_minor' => $sale['total'], 'occurred_at' => $when, 'created_at' => $when, 'request_id' => $key, 'request_hash' => hash('sha256', $key)]);
                }
                $historical = DB::table('cashier_shifts')->where('id', $history)->firstOrFail();
                if ($historical->closed_at === null) {
                    $summary = $ledger->summary($historical);
                    DB::table('cashier_shifts')->where('id', $history)->update(['closed_at' => now('UTC')->subMinutes(10), 'closed_by' => $viewer->id, 'closed_by_name' => $viewer->name, 'actual_minor' => $summary['expected_cash_minor'], 'difference_minor' => 0, 'closing_summary' => json_encode($summary, JSON_THROW_ON_ERROR)]);
                }
                $activeKey = $this->key('active:'.$branch->id);
                if (! DB::table('cashier_shifts')->where('merchant_id', $branch->id)->where('active_user_id', $viewer->id)->exists() && ! DB::table('cashier_shifts')->where('merchant_id', $branch->id)->where('request_id', $activeKey)->exists()) {
                    $this->record('cashier_shifts', ['merchant_id' => $branch->id, 'request_id' => $activeKey], ['user_id' => $viewer->id, 'active_user_id' => $viewer->id, 'cashier_name' => $viewer->name, 'name' => 'Demo Pagi', 'opening_minor' => 20000000, 'opened_at' => now('UTC')->subMinutes(5), 'request_hash' => hash('sha256', $activeKey)], false);
                }
                $activeShift = DB::table('cashier_shifts')->where('merchant_id', $branch->id)->where('active_user_id', $viewer->id)->first();
                $expenseKey = $this->key('expense:'.$branch->id);
                if ($activeShift && ! DB::table('cashflow_entries')->where('merchant_id', $branch->id)->where('request_id', $expenseKey)->exists()) {
                    DB::table('cashflow_entries')->insert(['merchant_id' => $branch->id, 'shift_id' => $activeShift->id, 'user_id' => $viewer->id, 'user_name' => $viewer->name,
                        'title' => 'Demo belanja operasional', 'direction' => 'out', 'method' => 'cash', 'category' => 'utility', 'amount_minor' => 1500000,
                        'notes' => 'Catatan sintetis seeder operasional', 'occurred_at' => now('UTC'), 'created_at' => now('UTC'), 'request_id' => $expenseKey, 'request_hash' => hash('sha256', $expenseKey)]);
                    $ledger->checkBalance($activeShift->id);
                }
                foreach ([null, $tables[0]] as $table) {
                    $label = $table ? 'Demo QR Meja 01' : 'Demo Menu Umum';
                    $token = bin2hex(random_bytes(32));
                    $link = $this->record('public_menu_links', ['merchant_id' => $branch->id, 'label' => $label], ['table_id' => $table, 'token_hash' => hash('sha256', $token), 'token_ciphertext' => Crypt::encryptString($token)]);
                    if ($table) {
                        $items = [['product_id' => $products[0], 'variant_id' => null, 'addon_ids' => [], 'quantity' => 2]];
                        foreach (['dine_in', 'takeaway'] as $mode) {
                            DB::table('fulfillment_packaging')->insertOrIgnore(['merchant_id' => $branch->id, 'product_id' => $products[$day], 'variant_key' => 0, 'fulfillment' => $mode, 'inventory_item_id' => $mode === 'takeaway' ? $packaging : null, 'quantity' => 1, 'price_included' => true]);
                        }
                        $sale = $pricing->prepare($tenant->id, $branch->id, $items, false);
                        $key = $this->key('request:'.$branch->id);
                        $record = (object) ['public_menu_link_id' => $link, 'request_id' => $key];
                        $this->record('customer_order_requests', ['public_menu_link_id' => $link, 'request_id' => $key], ['merchant_id' => $branch->id, 'table_id' => $table, 'customer_name' => 'Nadia Demo', 'notes' => 'Contoh permintaan dari QR. Silakan konfirmasi melalui kasir.', 'items' => json_encode($items, JSON_THROW_ON_ERROR), 'lines' => json_encode($sale['lines'], JSON_THROW_ON_ERROR), 'total_minor' => $sale['total'], 'request_hash' => hash('sha256', $key), 'tracking_hash' => hash('sha256', CustomerOrders::trackingToken($record))]);
                    }
                }
            }
        });
        $this->command?->info('Demo operasional tersedia. Login: demo.operasional@kasiraja.test / DemoKasirAja2026! (password akun yang sudah ada tidak direset).');
        $this->command?->line('Buka /dashboard, /pos, /customer-orders, dan /customer-menu. Data contoh ditambahkan tanpa menghapus data lama.');
    }

    private function key(string $value): string
    {
        return substr(hash('sha256', 'kasiraja-operational-demo:'.$value), 0, 32);
    }

    private function record(string $table, array $keys, array $data, bool $timestamps = true): int
    {
        $id = DB::table($table)->where($keys)->value('id');
        if ($id !== null) {
            return (int) $id;
        }

        return DB::table($table)->insertGetId([...$keys, ...$data, ...($timestamps ? ['created_at' => now('UTC'), 'updated_at' => now('UTC')] : [])]);
    }
}
