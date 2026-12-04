<?php

namespace App\Domains\Operations;

use App\Domains\Tenancy\MerchantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StoreGuide
{
    private function shop(Request $request, int $merchant): object
    {
        $shop = app(MerchantContext::class)->active($request);
        abort_unless($shop && (int) $shop->id === $merchant, 404);
        abort_unless(DB::table('tenants')->where('id', $shop->tenant_id)->where('owner_id', $request->user()->id)->exists(), 403);

        return $shop;
    }

    public function show(Request $request, int $merchant)
    {
        $shop = $this->shop($request, $merchant);
        $branch = DB::table('merchants')->find($merchant);
        $progress = DB::table('store_guide_progress')->where('merchant_id', $merchant)->where('user_id', $request->user()->id)->first();
        $sale = DB::table('sales_orders')->where('merchant_id', $merchant);
        $has = fn ($table) => DB::table($table)->where('merchant_id', $merchant)->exists();
        $steps = [
            ['account', 'Akun dan toko dibuat', '/dashboard', true, false, 'Pendaftaran membuat akun owner, bisnis, dan toko pertama Anda.'],
            ['identity', 'Identitas dan pembayaran', '/merchant/settings', ! empty($branch->address) && ! empty($branch->phone) && ! empty($branch->payment_qr_key), false, 'Lengkapi identitas, pajak, logo, dan QRIS toko sebelum menerima pesanan mandiri.'],
            ['catalog', 'Siapkan katalog', '/products', DB::table('products')->where('tenant_id', $shop->tenant_id)->whereNull('deleted_at')->exists(), false, 'Buat kategori, produk, harga, stok, varian, tambahan, dan kemasan sesuai kebutuhan.'],
            ['tables', 'Meja dan QR menu', '/tables', $has('dining_tables'), true, 'Buat meja dan unduh QR menu; gunakan QR universal untuk pesanan bawa pulang.'],
            ['staff', 'Akun staf dan izin', '/staff', DB::table('merchant_memberships')->where('merchant_id', $merchant)->count() > 1, true, 'Buat akun staf dan peran, lalu pilih izin sesuai tugas.'],
            ['promotions', 'Promosi dan pelanggan', '/vouchers', $has('sales_promotions'), true, 'Atur diskon produk, voucher, serta poin pelanggan bila diperlukan.'],
            ['shift', 'Buka shift kasir', '/shifts', $has('cashier_shifts'), false, 'Buka shift dengan saldo awal kas untuk mulai menerima pembayaran.'],
            ['sale', 'Transaksi pertama', '/pos', (clone $sale)->whereNotNull('paid_at')->exists(), false, 'Pilih produk, periksa opsi dan pelanggan, lalu terima pembayaran transaksi nyata.'],
            ['public', 'Verifikasi pesanan mandiri', '/orders', (clone $sale)->where('origin', 'public')->whereNotNull('paid_at')->exists(), true, 'Pelanggan memesan melalui QR menu dan mengunggah bukti; periksa bukti melalui Pesanan.'],
            ['complete', 'Selesaikan dan lihat struk', '/orders', (clone $sale)->where('status', 'completed')->exists(), false, 'Ubah Antrean menjadi Diproses, Siap, lalu Selesai. Struk tersedia setelah lunas.'],
            ['close', 'Tutup shift dan laporan', '/shifts', DB::table('cashier_shifts')->where('merchant_id', $merchant)->whereNotNull('closed_at')->exists(), false, 'Hitung uang kas aktual, tutup shift, lalu periksa rincian pembayaran dan laporan penjualan.'],
        ];

        return response()->json(['version' => 2, 'step_key' => $progress->step_key ?? null, 'finished' => (bool) ($progress->finished ?? false), 'dismissed' => (bool) ($progress->dismissed ?? false), 'skipped' => json_decode($progress->skipped ?? '[]', true), 'steps' => array_map(fn ($s) => array_combine(['key', 'title', 'path', 'done', 'optional', 'description'], $s), $steps)]);
    }

    public function save(Request $request, int $merchant)
    {
        $this->shop($request, $merchant);
        $data = $request->validate(['dismissed' => ['required', 'boolean'], 'step_key' => ['sometimes', 'nullable', 'string', 'max:80'], 'finished' => ['sometimes', 'boolean'], 'skipped' => ['present', 'array', 'max:30'], 'skipped.*' => ['in:identity,categories,catalog,variants,ingredients,packaging,addons,recipes,tables,staff,customers,discounts,promotions,shift,sale,public,receipt,close,reports']]);
        DB::table('store_guide_progress')->updateOrInsert(['merchant_id' => $merchant, 'user_id' => $request->user()->id], ['step_key' => $data['step_key'] ?? null, 'finished' => $data['finished'] ?? false, 'guide_version' => 2, 'skipped' => json_encode(array_values(array_unique($data['skipped']))), 'dismissed' => $data['dismissed'], 'updated_at' => now(), 'created_at' => now()]);

        return $this->show($request, $merchant);
    }
}
