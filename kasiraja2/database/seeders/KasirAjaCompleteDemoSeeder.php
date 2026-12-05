<?php

namespace Database\Seeders;

use App\Domains\Operations\CashShifts;
use App\Domains\Operations\PosSales;
use App\Domains\Operations\SalePricing;
use App\Domains\Operations\SalePromotions;
use App\Domains\Operations\SaleTax;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Local synthetic fixtures. Never changes historical transaction snapshots. */
class KasirAjaCompleteDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Seeder lengkap hanya untuk lokal/pengujian.');
        }
        $this->call([KasirAjaSaasSeeder::class, KasirAjaCafeSeeder::class, KasirAjaOperationalSeeder::class, StoreOperationsDefaultsSeeder::class, KasirAjaSelfServiceSeeder::class, KasirAjaSandboxSeeder::class]);
        DB::transaction(function () {
            $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
            $tenant = DB::table('tenants')->where('owner_id', $owner->id)->where('name', 'KasirAja Demo')->firstOrFail();
            abort_unless($owner->is_demo_account, 403);
            $marker = 'complete-demo-v1-'.$tenant->id;
            if (DB::table('platform_settings')->where('key', $marker)->exists()) {
                return;
            }
            // One-time completion of earlier synthetic fixtures; never touches real merchants.
            foreach (DB::table('merchants')->where('tenant_id', $tenant->id)->whereNull('archived_at')->get() as $shop) {
                DB::table('merchants')->where('id', $shop->id)->lockForUpdate()->firstOrFail();
                foreach (DB::table('inventory_items')->where('merchant_id', $shop->id)->whereNull('cost_price')->get() as $item) {
                    DB::table('inventory_items')->where('id', $item->id)->update(['cost_price' => $item->kind === 'ingredients' ? '0.50' : ($item->is_asset ? '15000' : '500')]);
                }
                foreach (DB::table('products')->where('tenant_id', $tenant->id)->whereNull('deleted_at')->get() as $p) {
                    $old = DB::table('product_packaging as p')->join('inventory_items as i', 'i.id', '=', 'p.inventory_item_id')->where('p.merchant_id', $shop->id)->where('p.product_id', $p->id)->select('p.*', 'i.is_asset')->get();
                    foreach (['dine_in', 'takeaway'] as $mode) {
                        $packing = $old->first(fn ($x) => (bool) $x->is_asset === ($mode === 'dine_in'));
                        DB::table('fulfillment_packaging')->insertOrIgnore(['merchant_id' => $shop->id, 'product_id' => $p->id, 'variant_key' => 0, 'fulfillment' => $mode, 'inventory_item_id' => $packing?->inventory_item_id, 'quantity' => $packing?->quantity ?? 1, 'price_included' => true]);
                    }
                    if ($p->type !== 'recipe' && $p->cost_price === null) {
                        DB::table('products')->where('id', $p->id)->update(['cost_price' => '3000']);
                    }
                }
                $asset = DB::table('inventory_items')->where('merchant_id', $shop->id)->where('is_asset', true)->first();
                if ($asset && ! DB::table('asset_events')->where('inventory_item_id', $asset->id)->exists()) {
                    DB::table('inventory_items')->where('id', $asset->id)->update(['stock_units' => max(20, (int) ($asset->stock_units / 10000)) * 10000, 'asset_damaged' => 1, 'asset_missing' => 1]);
                    DB::table('asset_events')->insert(['merchant_id' => $shop->id, 'inventory_item_id' => $asset->id, 'user_id' => $owner->id, 'reason' => 'Fixture audit: satu aset hilang dan satu perlu diperbaiki', 'snapshot' => json_encode(['action' => 'fixture', 'good' => 20, 'damaged' => 1, 'missing' => 1]), 'created_at' => now()]);
                }
            }
            DB::table('products')->where('tenant_id', $tenant->id)->whereNull('custom_tags')->where('sku', 'like', 'CF50-%')->update(['custom_tags' => json_encode(['Pilihan barista'])]);
            DB::table('platform_settings')->insert(['key' => $marker, 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->seedSandboxSales();
    }

    private function seedSandboxSales(): void
    {
        $admin = User::where('is_platform_admin', true)->where('is_demo_account', true)->firstOrFail();
        $tenant = DB::table('tenants')->where('owner_id', $admin->id)->where('is_sandbox', true)->whereExists(fn ($q) => $q->selectRaw('1')->from('merchants')->whereColumn('merchants.tenant_id', 'tenants.id')->whereNull('merchants.archived_at'))->orderByDesc('id')->firstOrFail();
        $shop = DB::table('merchants')->where('tenant_id', $tenant->id)->whereNull('archived_at')->firstOrFail();
        $marker = 'complete-sandbox-sales-v1-'.$tenant->id;
        if (DB::table('platform_settings')->where('key', $marker)->exists()) {
            return;
        }
        DB::transaction(function () use ($admin, $tenant, $shop, $marker) {
            DB::table('merchants')->where('id', $shop->id)->lockForUpdate()->firstOrFail();
            if (DB::table('platform_settings')->where('key', $marker)->exists()) {
                return;
            }
            $session = app('session')->driver();
            $session->put('merchant_id', $shop->id);
            $request = function (array $body) use ($admin, $session) {
                $r = Request::create('/', 'POST', $body);
                $r->setLaravelSession($session);
                $r->setUserResolver(fn () => $admin);

                return $r;
            };
            if (! DB::table('cashier_shifts')->where('merchant_id', $shop->id)->whereNull('closed_at')->exists()) {
                app(CashShifts::class)->store($request(['request_id' => bin2hex(random_bytes(16)), 'name' => 'Shift demo lengkap', 'opening_amount' => '100000']), $shop->id);
            }
            foreach (DB::table('products')->where('tenant_id', $tenant->id)->whereNull('deleted_at')->get() as $index => $p) {
                $variants = $p->has_variants ? DB::table('product_variants')->where('product_id', $p->id)->where('is_active', true)->pluck('id')->all() : [null];
                foreach ($variants as $variant) {
                    $items = [['product_id' => $p->id, 'variant_id' => $variant, 'quantity' => $index + 1, 'addon_ids' => []]];
                    $quote = app(SalePricing::class)->prepare($tenant->id, $shop->id, $items);
                    $promotion = app(SalePromotions::class)->calculate($shop->id, $quote['total'], [], $quote['lines']);
                    $total = app(SaleTax::class)->calculate($shop->id, $promotion['total_minor'])['total_minor'];
                    $sale = app(PosSales::class)->checkout($request(['request_id' => bin2hex(random_bytes(16)), 'items' => $items, 'method' => 'cash', 'paid' => true, 'received_amount' => (string) ($total / 100), 'expected_total_minor' => $total]), $shop->id)->getData(true);
                    if ($index % 2 === 0) {
                        DB::table('sales_orders')->where('id', $sale['id'])->update(['status' => 'ready', 'kitchen_completed_at' => now(), 'kitchen_version' => 1]);
                        DB::table('sales_order_lines')->where('order_id', $sale['id'])->update(['ready_quantity' => DB::raw('quantity')]);
                    }
                }
            }
            DB::table('platform_settings')->insert(['key' => $marker, 'value' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        });
    }
}
