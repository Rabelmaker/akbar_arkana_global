# Operasional platform KasirAja

## Konfigurasi awal

Jalankan melalui Laravel Herd:

```powershell
herd php artisan migrate
herd php artisan db:seed --class=KasirAjaSaasSeeder
```

Seeder konfigurasi memasukkan Starter Rp99.000, Growth Rp249.000, Pro Rp299.000 serta default platform secara idempotent. Tidak mengganti paket pelanggan lama atau transaksi. Paket baru menggunakan versi; perubahan paket berkode membuat versi berikutnya. Paket legacy yang sudah digunakan mempertahankan batas dan hak fitur.

Trial pendaftaran baru: Pro 14 hari, sekali per tenant. Pengaturannya ada di super admin, durasi 0–90 hari. Harga menggunakan integer minor (100 minor = Rp1). Kuota toko, pengguna unik, produk, AI dihitung per tenant. Starter tidak mencakup resep, promosi, loyalti, laporan lanjutan, atau AI. Growth AI 50/hari; Pro 200/hari. Override AI hanya dapat memperketat batas efektif. Cache terjemahan tidak mengonsumsi panggilan provider.

Upgrade menagih selisih prorata sisa periode, dibulatkan ke rupiah terdekat. Downgrade dijadwalkan untuk akhir periode. Langganan kedaluwarsa mempertahankan data baca; transaksi baru dan perubahan bisnis ditolak. Pesanan berjalan tetap dapat diselesaikan. Kuota berlebih tidak menghapus data.

## Xendit

Isi variabel server di `.env` dengan kredensial akun yang berwenang, tanpa menaruhnya di frontend:

- `XENDIT_ENABLED=true`
- `XENDIT_MODE=test`
- `XENDIT_SECRET_KEY` — development secret
- `XENDIT_WEBHOOK_TOKEN`
- `XENDIT_BUSINESS_ID` — akun platform

Gunakan `APP_URL` HTTPS publik untuk pengujian provider. Webhook: `POST /api/v1/gateway/webhook`. Daftarkan event Payment Session completed/expired, account verification, serta refund succeeded/failed yang digunakan integrasi. Scheduler Laravel harus berjalan; `gateway:reconcile` dijadwalkan tiap menit untuk transaksi pending.

Langganan menggunakan akun platform. Pesanan menggunakan subakun tenant terverifikasi melalui `for-user-id`, kanal QRIS. Tidak ada biaya komisi KasirAja. Toko memilih gateway setelah subakun aktif; QRIS manual tetap tersedia. Redirect browser hanya menampilkan hasil, tidak mengaktifkan paket atau melunasi pesanan. Callback diverifikasi token dan status provider, akun, referensi, mata uang, nominal. Retry menggunakan ID invoice yang sama; invoice pending tidak dibuat ganda.

Pembayaran gateway pesanan masuk tahap verifikasi operasional. Kasir mengonfirmasi pesanan untuk mengonsumsi stok dan mencatat pembayaran pada shift aktif. Tidak ada unggah bukti pelanggan untuk gateway. Saat layanan/berlangganan dibatasi, penyelesaian pesanan berjalan tetap tersedia; penambahan transaksi baru diblokir.

Refund dan payout dilakukan di fasilitas Xendit, bukan aplikasi. Callback refund mengambil status resmi provider dan menyimpan hasil rekonsiliasi. Status refund tidak otomatis melakukan reversal pembukuan/langganan atau transfer dana; administrator meninjau dan menggunakan prosedur reversal yang sesuai. Refund sebagian diblokir dari konfirmasi atau refund penuh lokal agar tidak salah catat.

Aktivasi produksi membutuhkan persetujuan XenPlatform, verifikasi merchant, kanal aktif, webhook HTTPS publik, kredensial production, dan `XENDIT_MODE=live`. Kredensial dan pengujian provider sungguhan belum disediakan pada implementasi ini; pengujian otomatis menggunakan HTTP fake.

## Sandbox

Super admin membuka `/platform/sandbox`, membuat lalu masuk toko sintetis. Banner Mode Sandbox selalu tampil pada halaman toko. Seeder katalog, kemasan, varian, resep/bahan, pelanggan, staf, promosi, shift dan transaksi tersedia; menu toko memakai modul bisnis yang sama. AI dan pembayaran disimulasikan, tidak memanggil provider. Pembayaran sandbox tidak masuk pendapatan platform atau referral.

Seeder demo terpisah, hanya lokal/testing:

```powershell
herd php artisan db:seed --class=KasirAjaSandboxSeeder
```

Simulasi paket dan maintenance hanya memengaruhi sandbox milik super admin aktif. Reset memerlukan teks `RESET SANDBOX`, memverifikasi pemilik dan penanda sandbox, mencabut link lama dan mengarsipkan generasi sebelumnya. Reset tidak menghapus tenant nyata atau jejak audit.

## Maintenance, AI dan SEO

Pengumuman mendukung audiens merchant/pelanggan/semua dan jadwal. Maintenance menolak transaksi baru/perubahan dengan `PLATFORM_MAINTENANCE` HTTP503 serta Retry-After; laporan, pelacakan, billing, webhook dan penyelesaian pesanan lama tetap tersedia. Super admin tidak terkunci. Jadwal dan perubahan pengaturan diaudit.

Pengaturan AI berada di `/platform/ai`. Pengaturan toko lama tetap dihormati sebagai pembatas; owner/staf tidak lagi dapat mengubahnya. Model dan batas platform/tenant/toko mengikuti batas paling ketat serta entitlement langganan. Penggunaan/gagal tersimpan di ai_calls. Kredensial tetap pada server.

Landing `/` dan `/pricing` dirender server. Pengaturan SEO mengendalikan metadata, canonical HTTPS, organisasi, favicon dan gambar sosial. Sitemap hanya memuat halaman publik. SPA akun/admin/menu token/pembayaran/sandbox memakai noindex. Robots dinamis melarang jalur privat; token dan data merchant tidak dimasukkan sitemap.

## Verifikasi

```powershell
herd php artisan test --compact
npm run check
npm run build
node tests/browser/platform-saas.mjs
```

Browser layout menggunakan fixture sintetis pada 390/768/1440 px, kedua tema, dengan screenshot pada `docs/screenshots/platform-saas`. Catatan hasil dan blocker berada di `docs/PROGRESS.md`.
