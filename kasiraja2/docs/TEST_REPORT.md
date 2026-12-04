# Hasil pengujian

- Build Vite dan pemeriksaan tipe Vue lulus.
- Pest mencatat 27 lulus dan 2 dilewati dari 29 tes pada SQLite dan MySQL 8.4 terisolasi, termasuk validasi dan pencegahan onboarding ganda.
- Playwright lulus pada 64 kombinasi halaman, perangkat, dan tema. Pengujian mencakup fokus dialog, Escape, navigasi keyboard mobile, perubahan mode sistem, serta pilihan bahasa Inggris dan Indonesia.
- Playwright dengan MySQL lulus untuk registrasi, pembuatan tenant dan merchant awal, serta redirect pada kunjungan ulang.
- Pengujian lintas tenant pada akses data merchant menunggu endpoint konteks dan RBAC. Pengujian provider sandbox dan audit aksesibilitas menyeluruh belum dilakukan.

Milestone RBAC dasar: Vite dan tipe lulus. Pest 28 lulus dan 2 dilewati. Playwright dengan database MySQL lokal lulus untuk Admin, Staff, dan Super Admin. Seeder ulang mempertahankan kata sandi.

Milestone pengelolaan peran: Pest 29 lulus dan 2 dilewati. Tes mencakup peran duplikat, izin yang tidak boleh diberikan, perlindungan role bawaan, dan akses lintas merchant. Pemeriksaan tipe dan build Vite lulus.

Chrome dan MySQL lokal lulus untuk membuat, mengubah, dan menghapus peran kustom sebagai Admin, serta menolak akses Staff ke halaman pengelolaan.

Milestone undangan: build dan type check lulus. Pest 30 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Chrome dengan MySQL QA lulus untuk Admin membuat tautan, penerima baru mendaftar dan menerima undangan, serta role Staff berlaku pada merchant yang diundang.

Pengelolaan anggota: Pest 31 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Uji mencakup perlindungan pemilik, penolakan peran dari merchant lain, perubahan izin saat peran diganti, dan pencabutan membership. Vite dan pemeriksaan tipe lulus.

Chrome dan MySQL QA lulus untuk alur undangan, registrasi, perubahan role ke role kustom, dan pencabutan akses. Penerima kehilangan izin POS setelah role diganti dan kehilangan merchant setelah akses dicabut.

Milestone entitlement: Pest 32 lulus dan 2 dilewati pada SQLite serta MySQL 8.4. Uji membuktikan kuota dicek saat undangan dibuat dan diterima, pengguna lintas merchant dihitung satu kali, dan langganan kedaluwarsa tetap dapat membaca daftar anggota. Build, pemeriksaan tipe, dan regresi alur staf di Chrome lulus.

Milestone pembuatan merchant: Pest 33 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Chrome pada MySQL QA lulus untuk pembuatan merchant, aktivasi otomatis, pemulihan pilihan setelah reload, dan indikator saat kuota penuh. Migrasi MySQL lokal, build dan pemeriksaan tipe lulus.

Penutupan SaaS Core: Pest 34 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Tes mencakup pemilik dua tenant, penolakan Staff, dan ID cabang aktif yang kedaluwarsa. Chrome dengan MySQL QA lulus untuk menyimpan profil, memuat ulang, dan memastikan cabang lain tidak berubah. Migrasi MySQL lokal, Vite, dan pemeriksaan tipe lulus.

Fase 4, kategori dan subkategori: Pest 35 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Chrome dengan MySQL QA lulus untuk pembuatan kedua tingkat, kategori bersama lintas cabang, dan pengarsipan induk. API diuji untuk izin baca Staff, penolakan perubahan lintas tenant, duplikasi nama, tingkat ketiga, serta pemulihan arsip. Migrasi MySQL lokal, build, dan pemeriksaan tipe lulus.

Fase 4, produk dasar: Pest 36 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Chrome dengan MySQL QA lulus untuk membuat produk berharga dua desimal, mengedit klasifikasi, mengosongkan subkategori ketika induk berubah, dan memuat ulang produk. Migrasi, build, dan pemeriksaan tipe lulus.

Fase 4, varian: Pest 37 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Chrome dengan MySQL QA lulus untuk menambah varian, mewarisi harga induk, mengganti harga, menonaktifkan, dan memuat ulang. Migrasi lokal, build, dan pemeriksaan tipe lulus.

Fase 4, add-on: Pest 38 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Chrome dengan MySQL QA lulus untuk membuat grup dan opsi berharga dua desimal, menugaskan grup ke produk, dan memuat ulang penugasan. API juga membuktikan penggunaan ulang di dua produk, grup nonaktif tidak dapat ditugaskan ulang, dan isolasi tenant. Migrasi lokal, build, dan pemeriksaan tipe lulus.

Fase 4, harga cabang: Pest 39 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Chrome dengan MySQL QA lulus untuk menyimpan override, memuat ulang, serta memastikan merchant lain mempertahankan harga dan ketersediaan dasar. Migrasi MySQL lokal, build, dan pemeriksaan tipe lulus.

Fase 4, foto produk: Pest 40 lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Chrome dengan MySQL QA lulus untuk pratinjau, unggah, ganti, hapus, akses thumbnail, harga pecahan, dan daftar tanpa scroll horizontal pada desktop terang 1440 px serta mobile gelap 390 px. Migrasi lokal, build, dan pemeriksaan tipe lulus.

Fase 4, CSV dan Herd: PHP Herd 8.4 menjalankan 41 tes lulus dan 2 dilewati pada SQLite dan MySQL 8.4. Tes mencakup pratinjau tanpa perubahan, kegagalan atomik, kuota, ekspor dan perlindungan sel rumus. Chrome membuka kasiraja2.test melalui Herd dan memverifikasi login, unduh ekspor dan template, serta penolakan per baris tanpa menulis katalog aktif. Build dan pemeriksaan tipe lulus.

Fase 4, Excel: PHP Herd menjalankan 42 tes lulus dan 2 dilewati pada SQLite dan MySQL QA. Pengujian penyimpanan XLSX memastikan nol awal barcode, ketelitian harga, penolakan rumus, dan ekspor teks literal. Chrome pada kasiraja2.test lulus untuk ekspor, template, dan validasi unggah CSV/XLSX. Build Vite dan pemeriksaan tipe lulus.

Fase 4, pembaruan harga: PHP Herd menjalankan 43 tes lulus dan 2 dilewati pada SQLite dan MySQL QA. Tes mencakup CSV dan XLSX, pratinjau sebelum dan sesudah, konflik perubahan setelah pratinjau, harga cabang tetap berlaku, dan batch tanpa perubahan. Chrome melalui kasiraja2.test lulus untuk pemilihan mode serta validasi SKU tanpa menulis katalog utama. Build dan pemeriksaan tipe lulus.

Fase 4, galeri: PHP Herd menjalankan 44 tes lulus dan 2 dilewati di SQLite dan MySQL QA. Chrome di kasiraja2.test lulus untuk unggah, ganti, tambah ke galeri, pilih foto utama, hapus, dan thumbnail desktop/mobile. Tenant sintetis dibersihkan setelah tes. Build dan pemeriksaan tipe lulus.
