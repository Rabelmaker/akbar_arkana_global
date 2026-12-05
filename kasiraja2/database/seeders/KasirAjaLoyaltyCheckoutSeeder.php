<?php

namespace Database\Seeders;

use App\Domains\Catalog\ProductPhotoFiles;
use App\Domains\Catalog\ProductStock;
use App\Domains\Operations\CashShifts;
use App\Domains\Operations\CustomerOrders;
use App\Domains\Operations\CustomerPhone;
use App\Domains\Operations\Loyalty;
use App\Domains\Operations\PosSales;
use App\Domains\Operations\QrisPayments;
use App\Domains\Operations\SaleBill;
use App\Domains\Operations\SaleTax;
use App\Domains\Subscription\TenantEntitlements;
use App\Domains\Tenancy\MerchantAccess;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class KasirAjaLoyaltyCheckoutSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Fixture loyalitas hanya untuk lokal/pengujian.');
        }
        $email = 'loyalty@kasiraja.test';
        $existing = User::where('email', $email)->first();
        if ($existing) {
            if (! $existing->is_demo_account || ! DB::table('tenants')->where('owner_id', $existing->id)->where('name', 'Ruang Rasa · Simulasi')->exists()) {
                throw new RuntimeException('Identitas fixture dipakai akun lain.');
            }
            $this->publicSamples($existing);
            $this->command?->info('Fixture loyalitas sudah ada. Transaksi, poin, konfigurasi, dan kata sandi dipertahankan.');

            return;
        }
        $password = Str::password(24, symbols: false);
        DB::transaction(function () use ($email, $password) {
            $owner = new User(['name' => 'Pengelola Ruang Rasa', 'email' => $email, 'password' => $password]);
            $owner->forceFill(['is_demo_account' => true, 'email_verified_at' => now()])->save();
            $tenant = DB::table('tenants')->insertGetId(['owner_id' => $owner->id, 'name' => 'Ruang Rasa · Simulasi', 'locale' => 'id', 'created_at' => now(), 'updated_at' => now()]);
            app(TenantEntitlements::class)->startTrial($tenant);
            $branch = DB::table('merchants')->insertGetId(['tenant_id' => $tenant, 'name' => 'Ruang Rasa', 'timezone' => 'Asia/Jakarta', 'address' => 'Jl. Contoh No. 25', 'city' => 'Bandung', 'phone' => '0221234567', 'whatsapp' => '081234500001', 'tax_enabled' => true, 'tax_rate_bps' => 1100, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('merchant_memberships')->insert(['tenant_id' => $tenant, 'merchant_id' => $branch, 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
            $owner->forceFill(['assigned_merchant_id' => $branch])->save();
            app(MerchantAccess::class)->provision($owner, $branch, MerchantAccess::ADMIN);
            $session = new Store('loyalty-fixture', new ArraySessionHandler(120));
            $session->put('merchant_id', $branch);
            $request = function (string $action, array $body = []) use ($owner, $session): Request {
                $r = Request::create('/fixtures/'.$action, 'POST', $body);
                $r->setUserResolver(fn () => $owner);
                $r->setLaravelSession($session);

                return $r;
            };
            $category = function ($name, $parent = null) use ($tenant) {
                return DB::table('product_categories')->insertGetId(['tenant_id' => $tenant, 'parent_id' => $parent, 'code' => (string) Str::ulid(), 'name' => $name, 'name_key' => mb_strtolower($name), 'created_at' => now(), 'updated_at' => now()]);
            };
            $drinks = $category('Minuman');
            $coffee = $category('Kopi', $drinks);
            $tea = $category('Teh', $drinks);
            $food = $category('Makanan');
            $products = [];
            foreach ([['Kopi Susu', 25000, $coffee, true, false], ['Americano', 22000, $coffee, false, true], ['Lemon Tea', 18000, $tea, false, false], ['Croissant', 24000, $food, true, false], ['Air Mineral', 8000, $drinks, false, false]] as $index => [$name, $price, $cat, $featured, $specialty]) {
                $id = DB::table('products')->insertGetId(['tenant_id' => $tenant, 'category_id' => $cat, 'name' => $name, 'description' => json_decode(file_get_contents(database_path('seeders/data/loyalty-product-descriptions.json')), true, flags: JSON_THROW_ON_ERROR)['RR-'.($index + 1)]['description'], 'sku' => 'RR-'.($index + 1), 'selling_price' => $price, 'cost_price' => $price / 2, 'type' => 'retail', 'is_active' => true, 'is_featured' => $featured, 'is_specialty' => $specialty, 'has_variants' => $index === 0, 'created_at' => now(), 'updated_at' => now()]);
                $products[] = $id;
                $key = (string) Str::uuid();
                $file = new UploadedFile(database_path('seeders/assets/cafe/CF50-'.str_pad((string) ([10, 3, 21, 36, 47][$index]), 2, '0', STR_PAD_LEFT).'.jpg'), 'menu.jpg', 'image/jpeg', null, true);
                app(ProductPhotoFiles::class)->store($file, $tenant, $id, $key);
                DB::table('products')->where('id', $id)->update(['photo_key' => $key]);
            }
            $variants = [];
            foreach (['Regular' => 25000, 'Large' => 30000] as $name => $price) {
                $variants[] = DB::table('product_variants')->insertGetId(['tenant_id' => $tenant, 'product_id' => $products[0], 'name' => $name, 'name_key' => strtolower($name), 'sku' => 'RR-KOPI-'.strtoupper($name), 'selling_price' => $price, 'custom_configuration' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ($products as $id) {
                foreach (['dine_in', 'takeaway'] as $mode) {
                    DB::table('fulfillment_packaging')->insertOrIgnore(['merchant_id' => $branch, 'product_id' => $id, 'variant_key' => 0, 'fulfillment' => $mode, 'inventory_item_id' => null, 'quantity' => 1, 'price_included' => true]);
                }
                app(ProductStock::class)->sync($tenant, $branch, $id, $owner->id, [0 => 100, $variants[0] => 100, $variants[1] => 100], false, [0 => 10, $variants[0] => 10, $variants[1] => 10]);
            }
            DB::table('loyalty_settings')->insert(['merchant_id' => $branch, 'enabled' => true, 'mode' => 'amount', 'points' => 1, 'step_minor' => 1000000, 'minimum_minor' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $loyalty = app(Loyalty::class);
            $members = [];
            foreach (['Rina' => '081234500101', 'Budi' => '081234500102', 'Sari' => '081234500103', 'Dimas' => '081234500104'] as $name => $phone) {
                $id = DB::table('customers')->insertGetId(['merchant_id' => $branch, 'name' => $name, 'phone' => $phone, 'phone_normalized' => CustomerPhone::normalize($phone), 'created_at' => now(), 'updated_at' => now()]);
                $members[$name] = $id;
                $loyalty->account($branch, $id);
            }
            $rewards = [];
            foreach ([['Potongan Rp5.000', 'fixed', 500000, 5], ['Potongan 10%', 'percentage', 1000, 10], ['Kopi Susu Regular gratis', 'free_product', 0, 15]] as [$name, $type, $value, $cost]) {
                $rewards[] = DB::table('sales_promotions')->insertGetId(['merchant_id' => $branch, 'kind' => 'vouchers', 'name' => $name, 'type' => $type, 'value_units' => $value, 'min_purchase_minor' => 0, 'is_active' => true, 'issuance_mode' => 'points', 'point_cost' => $cost, 'valid_days' => 30, 'product_scope' => $type === 'free_product' ? 'selected' : 'all', 'product_ids' => json_encode($type === 'free_product' ? [$products[0]] : []), 'reward_product_id' => $type === 'free_product' ? $products[0] : null, 'reward_variant_id' => $type === 'free_product' ? $variants[0] : null, 'created_at' => now(), 'updated_at' => now()]);
            }
            app(CashShifts::class)->store($request('shift', ['request_id' => $this->key('shift'), 'name' => 'Shift pagi', 'opening_amount' => '500000']), $branch);
            $sale = function ($label, $product, $method, $customer = null, $voucher = null, $variant = null, $paid = true) use ($request, $branch) {
                $items = [['product_id' => $product, 'variant_id' => $variant, 'quantity' => 1, 'addon_ids' => []]];
                $body = ['items' => $items, 'customer_id' => $customer, 'reward_voucher_id' => $voucher];
                $quote = app(PosSales::class)->quote($request('quote', $body), $branch)->getData(true);

                return app(PosSales::class)->checkout($request('checkout', [...$body, 'method' => $method, 'paid' => $paid, 'received_amount' => (string) ($quote['total_minor'] / 100), 'expected_total_minor' => $quote['total_minor'], 'request_id' => $this->key($label)]), $branch)->getData(true)['id'];
            };
            foreach (range(1, 4) as $n) {
                $sale('rina-'.$n, $products[0], ['cash', 'transfer', 'qris_static'][$n % 3], $members['Rina'], null, $variants[0]);
            }
            $sale('guest', $products[1], 'cash');
            foreach (['Rina' => 40, 'Budi' => 1, 'Dimas' => 5] as $name => $delta) {
                $loyalty->entry($loyalty->account($branch, $members[$name]), $delta, 'adjust', 'fixture:'.$branch.':'.$name, 'Poin awal simulasi', $owner->id);
            }
            $used = $loyalty->redeem($branch, $members['Rina'], $rewards[0], $owner->id);
            $sale('used', $products[2], 'transfer', $members['Rina'], $used['id']);
            $free = $loyalty->redeem($branch, $members['Rina'], $rewards[2], $owner->id);
            $sale('free', $products[0], 'cash', $members['Rina'], $free['id'], $variants[0]);
            $available = $loyalty->redeem($branch, $members['Rina'], $rewards[0], $owner->id);
            $reserved = $loyalty->redeem($branch, $members['Rina'], $rewards[0], $owner->id);
            $sale('reserved', $products[3], 'cash', $members['Rina'], $reserved['id'], null, false);
            $revoked = $loyalty->redeem($branch, $members['Rina'], $rewards[0], $owner->id);
            $loyalty->revoke($branch, $revoked['id'], $owner->id, 'Contoh pembatalan hadiah');
            $expired = $loyalty->redeem($branch, $members['Rina'], $rewards[0], $owner->id);
            DB::table('loyalty_vouchers')->where('id', $expired['id'])->update(['expires_at' => now('UTC')->subDay()]);
            $negativeOrder = $sale('negative', $products[0], 'transfer', $members['Dimas'], null, $variants[0]);
            $loyalty->redeem($branch, $members['Dimas'], $rewards[0], $owner->id);
            app(PosSales::class)->reverse($request('refund', ['request_id' => $this->key('refund'), 'reason' => 'Contoh refund sesudah poin dibelanjakan']), $branch, $negativeOrder);
            // Dimas has zero points after this refund; demonstrate a justified owner correction below zero.
            $loyalty->entry($loyalty->account($branch, $members['Dimas']), -3, 'adjust', 'fixture:'.$branch.':negative', 'Contoh koreksi poin negatif', $owner->id);
            $token = bin2hex(random_bytes(32));
            DB::table('public_menu_links')->insert(['merchant_id' => $branch, 'label' => 'Menu Ruang Rasa', 'token_hash' => hash('sha256', $token), 'token_ciphertext' => Crypt::encryptString($token), 'created_at' => now(), 'updated_at' => now()]);
            $this->command?->line('Menu: '.url('/menu/'.$token));
            $logoKey = (string) Str::uuid();
            if (is_file(public_path('kasiraja-light.png'))) {
                Storage::disk('local')->put('branch-logo/'.$branch.'/'.$logoKey.'.png', file_get_contents(public_path('kasiraja-light.png')));
                DB::table('merchants')->where('id', $branch)->update(['logo_key' => $logoKey]);
            }
            // Fixture image is intentionally not a scannable payment code.
            $image = imagecreatetruecolor(480, 480);
            $white = imagecolorallocate($image, 255, 255, 255);
            $black = imagecolorallocate($image, 20, 25, 30);
            imagefill($image, 0, 0, $white);
            imagestring($image, 5, 55, 200, 'QRIS SIMULASI - BUKAN PEMBAYARAN', $black);
            ob_start();
            imagepng($image);
            $bytes = ob_get_clean();
            $qrKey = (string) Str::uuid();
            Storage::disk('local')->put('branch-payment-qr/'.$branch.'/'.$qrKey.'.png', $bytes);
            DB::table('merchants')->where('id', $branch)->update(['payment_qr_key' => $qrKey]);
            // Persist logo in all initial receipts just as it would be captured on creation.
            DB::table('sales_orders')->where('merchant_id', $branch)->update(['bill_snapshot' => json_encode(app(SaleBill::class)->snapshot($branch))]);
        }, 3);
        $this->publicSamples(User::where('email', $email)->firstOrFail());
        $this->command?->line($email.' / '.$password);
        $this->command?->info('Fixture sintetis siap. Simpan kata sandi ini; seeder berikutnya tidak mengubahnya.');
    }

    private function publicSamples(User $owner): void
    {
        $branch = $owner->assigned_merchant_id;
        $session = new Store('loyalty-fixture', new ArraySessionHandler(120));
        $session->put('merchant_id', $branch);
        $request = function (string $action, array $body = []) use ($owner, $session): Request {
            $r = Request::create('/fixtures/'.$action, 'POST', $body);
            $r->setUserResolver(fn () => $owner);
            $r->setLaravelSession($session);

            return $r;
        };
        DB::transaction(function () use ($branch, $request) {
            DB::table('merchants')->where('id', $branch)->lockForUpdate()->firstOrFail();
            $link = DB::table('public_menu_links')->where('merchant_id', $branch)->whereNull('revoked_at')->whereNull('deleted_at')->orderBy('id')->first();
            $product = DB::table('products')->where('tenant_id', DB::table('merchants')->where('id', $branch)->value('tenant_id'))->where('sku', 'RR-2')->first();
            if (! $link || ! $product || ! DB::table('cashier_shifts')->where('merchant_id', $branch)->whereNotNull('active_user_id')->exists()) {
                return;
            }
            foreach (['Menunggu verifikasi QRIS' => false, 'QRIS terverifikasi' => true] as $label => $paid) {
                if (DB::table('customer_order_requests')->where('public_menu_link_id', $link->id)->where('request_id', $this->key($label))->exists()) {
                    continue;
                }
                $total = app(SaleTax::class)->calculate($branch, (int) round($product->selling_price * 100))['total_minor'];
                $orders = app(CustomerOrders::class);
                $created = $orders->submit($request('public-order', ['request_id' => $this->key($label), 'customer_name' => $label, 'items' => [['product_id' => $product->id, 'quantity' => 1, 'addon_ids' => []]], 'expected_total_minor' => $total]), Crypt::decryptString($link->token_ciphertext))->getData(true);
                $accepted = $orders->accept($request('accept', ['expected_total_minor' => $total]), $branch, $created['id'])->getData(true);
                $token = basename($created['tracking_url']);
                $qris = app(QrisPayments::class);
                $qris->begin($request('qris', ['request_id' => $this->key('qr:'.$label), 'expected_total_minor' => $total]), $token);
                $attempt = DB::table('qris_payment_attempts')->where('order_id', $accepted['order_id'])->firstOrFail();
                $upload = $request('proof', ['request_id' => $this->key('proof:'.$label)]);
                $upload->files->set('proof', new UploadedFile(Storage::disk('local')->path($attempt->qr_path), 'bukti-simulasi.png', 'image/png', null, true));
                $qris->upload($upload, $token);
                if ($paid) {
                    $qris->review($request('verify', ['request_id' => $this->key('verify:'.$label), 'approve' => true]), $branch, $accepted['order_id']);
                }
            }
        }, 3);
    }

    private function key(string $label): string
    {
        return substr(hash('sha256', 'loyalty-checkout:'.$label), 0, 32);
    }
}
