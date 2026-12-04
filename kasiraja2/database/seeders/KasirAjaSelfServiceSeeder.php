<?php

namespace Database\Seeders;

use App\Domains\Operations\SaleTax;
use App\Domains\Operations\SelfCheckout;
use App\Domains\Operations\SplitPayments;
use App\Domains\Operations\UniversalMenu;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Additive examples, isolated to the synthetic Ruang Rasa account. Never resets real data. */
class KasirAjaSelfServiceSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(KasirAjaLoyaltyCheckoutSeeder::class);
        $owner = User::where('email', 'loyalty@kasiraja.test')->firstOrFail();
        abort_unless($owner->is_demo_account, 409, 'Akun ini bukan fixture.');
        $merchant = (int) $owner->assigned_merchant_id;
        DB::table('cashier_shifts')->where('merchant_id', $merchant)->where('name', 'Simulasi loyalitas')->update(['name' => 'Shift pagi']);
        $link = app(UniversalMenu::class)->ensure($merchant);
        $token = Crypt::decryptString($link->token_ciphertext);
        $product = DB::table('products')->where('tenant_id', $owner->tenant_id ?? DB::table('merchants')->where('id', $merchant)->value('tenant_id'))->where('sku', 'RR-5')->firstOrFail();
        $session = new Store('self-service-fixture', new ArraySessionHandler(120));
        $session->put('merchant_id', $merchant);
        $request = function (array $body) use ($session, $owner) {
            $r = Request::create('/fixtures/self-service', 'POST', $body);
            $r->setLaravelSession($session);
            $r->setUserResolver(fn () => $owner);

            return $r;
        };
        $total = app(SaleTax::class)->calculate($merchant, (int) round($product->selling_price * 100))['total_minor'];
        foreach (['Pembayaran QRIS menunggu verifikasi', 'Split bill dua pelanggan'] as $index => $name) {
            $key = substr(hash('sha256', 'self-service-v1:'.$index), 0, 32);
            $existing = DB::table('sales_orders')->where('merchant_id', $merchant)->where('request_id', $key)->first();
            if ($existing && $existing->hold_locked) {
                continue;
            }
            $o = app(SelfCheckout::class)->checkout($request(['request_id' => $key, 'customer_name' => $name, 'fulfillment' => 'takeaway', 'expected_total_minor' => $total, 'items' => [['product_id' => $product->id, 'quantity' => 1, 'addon_ids' => []]]]), $token)->getData(true);
            if ($index) {
                $o = app(SplitPayments::class)->splitPublic($request(['request_id' => substr(hash('sha256', $key.':split'), 0, 32), 'mode' => 'amount', 'parts' => [['label' => 'Bagian 1', 'amount_minor' => (int) floor($total / 2)], ['label' => 'Bagian 2', 'amount_minor' => $total - (int) floor($total / 2)]]]), basename($o['tracking_url']))->getData(true);
            }
            foreach ($o['parts'] as $part) {
                app(SplitPayments::class)->begin($request(['request_id' => substr(hash('sha256', $key.':qr:'.$part['id']), 0, 32), 'expected_amount_minor' => $part['amount_minor']]), $part['token']);
                $path = DB::table('order_payment_parts')->where('id', $part['id'])->value('qr_path');
                $upload = $request(['request_id' => substr(hash('sha256', $key.':proof:'.$part['id']), 0, 32)]);
                $upload->files->set('proof', new UploadedFile(Storage::disk('local')->path($path), 'bukti-sintetis.png', 'image/png', null, true));
                app(SplitPayments::class)->upload($upload,$part['token']);
            }
        }
        $this->command?->info('Contoh QRIS dan split bill tersedia pada Pesanan. Bukti hanya sintetis; bukan pembayaran nyata.');
    }
}
