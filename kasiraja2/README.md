# KasirAja V2

SPA kasir multi-merchant berbasis Laravel 13, Vue 3, dan Materialize. SaaS Core dan katalog memakai data persisten. Dashboard dan POS masih menampilkan pratinjau.

## Development lokal dengan Laravel Herd

1. Tautkan direktori proyek ke Herd sebagai kasiraja2. Jika sudah tercantum di herd links, tautan siap dipakai.
2. Gunakan PHP 8.4 di Herd, ekstensi GD dengan WebP, Node yang didukung Vite 8, dan MySQL lokal. Atur APP_URL=http://kasiraja2.test di .env.
3. Jalankan herd composer install, npm ci, dan herd php artisan migrate. Untuk instalasi baru, siapkan .env dari .env.example, atur database, dan buat APP_KEY.
4. Jalankan npm run dev untuk Vite, lalu buka http://kasiraja2.test/login. Setelah npm run build, Herd juga dapat menyajikan aset hasil build tanpa Vite berjalan.
5. Jalankan herd php artisan test dan npm run types:check. Uji browser yang membuat data harus memakai database QA khusus.

## Run locally

Link the project to Laravel Herd as kasiraja2. Install dependencies with herd composer install and npm ci, configure MySQL, then run herd php artisan migrate and npm run dev. Open http://kasiraja2.test/login. Run browser tests that create records against a dedicated QA database.

## Akun demo lokal

Jalankan php artisan db:seed --class=KasirAjaDemoSeeder setelah migrasi. Seeder menghasilkan dan menampilkan kata sandi acak saat akun dibuat. Menjalankan perintah lagi mempertahankan kata sandi dan data akun.

| Email | Akses |
|---|---|
| superadmin@kasiraja.test | Area platform |
| admin@kasiraja.test | Demo Cabang dan Demo Pusat |
| staff@kasiraja.test | Demo Pusat dan akses POS |

Masuk di /login. Admin dapat mengubah merchant aktif melalui sidebar. Untuk menguji ketiga akun di browser, set KASIRAJA_TEST_URL, KASIRAJA_BROWSER_PATH bila perlu, dan tiga variabel KASIRAJA_ADMIN_PASSWORD, KASIRAJA_STAFF_PASSWORD, KASIRAJA_SUPERADMIN_PASSWORD. Jalankan node tests/browser/demo-access.mjs.

Untuk mengundang staf, buka /staff sebagai Admin pada merchant yang sesuai. Pilih email dan peran, lalu bagikan tautan secara langsung kepada penerima. Tautan berlaku tujuh hari.

Halaman /staff menampilkan kuota pengguna tenant. Variabel KASIRAJA_DEFAULT_* di .env.example menentukan nilai awal paket ketika migrasi pertama dijalankan. Setelah migrasi, sumber konfigurasi paket adalah database.

Pemilik tenant dapat membuat dan memilih cabang melalui /merchants. Paket awal memiliki batas tiga cabang yang disimpan dalam database.

Untuk memperbarui profil, pilih merchant aktif dan buka /merchant/settings. Perubahan memerlukan izin merchant.settings.manage pada merchant tersebut.

Buat klasifikasi aktif di /categories, lalu gunakan /products untuk menambah atau mengubah produk dan menyaring daftar berdasarkan klasifikasi.

Setelah menyimpan produk, buka Ubah di /products untuk mengelola varian. Kosongkan harga jual atau harga pokok varian untuk mengikuti harga produk.

Buat grup dan opsi di /add-ons. Buka Ubah pada produk yang sudah tersimpan, pilih grup di bagian Add-on produk, lalu simpan penugasan.

Di Ubah Produk, atur harga dan ketersediaan untuk merchant aktif. Harga cabang yang kosong mengikuti harga dasar produk.

Kelola hingga delapan foto pada panel Foto Produk setelah produk tersimpan. Pilih foto utama untuk thumbnail katalog. PHP GD dengan dukungan WebP diperlukan. Foto utama juga muncul sebagai thumbnail di daftar.


Di daftar produk, Ekspor CSV mengunduh data dasar tenant. Impor CSV menerima maksimal 100 produk baru per berkas. Unduh template, isi kode klasifikasi, periksa pratinjau, lalu konfirmasi impor.

Spreadsheet XLSX menggunakan PhpSpreadsheet dan ekstensi PHP ZIP. Di Impor Produk, unduh template XLSX, isi satu sheet hingga 100 produk, jalankan pratinjau, lalu konfirmasi. Template menandai barcode dan kode sebagai teks.

Untuk pembaruan harga massal, ekspor daftar produk, pertahankan SKU, ubah harga, lalu pilih mode Perbarui Harga di /products/import. Satu berkas memuat hingga 100 SKU dan hanya memperbarui harga dasar.

