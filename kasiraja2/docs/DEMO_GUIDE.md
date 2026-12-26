# Panduan data contoh rejify

Data ini untuk lokal/pengujian dan staging terisolasi yang diaktifkan eksplisit melalui STAGING_SHOWCASE_ENABLED. Seeder: `herd php artisan db:seed --class=RejifyShowcaseSeeder`. Semua akun baru pada tabel menggunakan password **`CobaRejify2026!`**. Email memakai domain lokal `.test`, tidak mengirim email ke orang lain. Seeder dapat dijalankan ulang: transaksi, saldo yang telah diedit, kata sandi akun lama, dan histori tidak direset.

## Akun untuk mencoba

Mulai dari **budi.santoso@rejify.test** (Kopi Senja) untuk admin toko atau **dian.puspita@rejify.test** untuk marketing dan demo simulasi. Super Admin lokal yang sudah ada tetap digunakan; passwordnya tidak diubah. Terdapat tepat 20 akun login showcase: 12 pemilik, 6 anggota, 2 marketing. Dua sandbox marketing juga memiliki kasir teknis contoh di domain `demo.rejify.test`, tanpa password login yang dibagikan.

| Nama | Email | Peran | Toko/akses |
| --- | --- | --- | --- |
| Budi Santoso | budi.santoso@rejify.test | Pemilik toko | Kopi Senja |
| Siti Aminah | siti.aminah@rejify.test | Pemilik toko | Dapur Siti |
| Andi Pratama | andi.pratama@rejify.test | Pemilik toko | Roti Pagi |
| Dewi Lestari | dewi.lestari@rejify.test | Pemilik toko | Kedai Lestari |
| Rizky Saputra | rizky.saputra@rejify.test | Pemilik toko | Ayam Sambal Kita |
| Rina Wulandari | rina.wulandari@rejify.test | Pemilik toko | Teh Rindu |
| Agus Setiawan | agus.setiawan@rejify.test | Pemilik toko | Warung Setia |
| Maya Putri | maya.putri@rejify.test | Pemilik toko | Pasta Maya |
| Fajar Hidayat | fajar.hidayat@rejify.test | Pemilik toko | Kopi Fajar |
| Nadia Safitri | nadia.safitri@rejify.test | Pemilik toko | Rasa Nusantara |
| Dimas Ramadhan | dimas.ramadhan@rejify.test | Pemilik toko | Bakery Dimas |
| Lina Marlina | lina.marlina@rejify.test | Pemilik toko | Bistro Melati |
| Eko Prasetyo | eko.prasetyo@rejify.test | Anggota | Kopi Senja |
| Ratna Sari | ratna.sari@rejify.test | Anggota | Dapur Siti |
| Bayu Nugroho | bayu.nugroho@rejify.test | Anggota | Roti Pagi |
| Intan Permata | intan.permata@rejify.test | Anggota | Kedai Lestari |
| Yoga Firmansyah | yoga.firmansyah@rejify.test | Anggota | Ayam Sambal Kita |
| Ayu Kartika | ayu.kartika@rejify.test | Anggota | Teh Rindu |
| Dian Puspita | dian.puspita@rejify.test | Marketing | Sandbox privat |
| Rudi Hartono | rudi.hartono@rejify.test | Marketing | Sandbox privat |

## Fitur dan contoh yang tersedia

| Fitur | Data dan cara mencoba |
| --- | --- |
| Toko & pengguna | 12 toko dengan pemilik terpisah, 6 anggota satu toko. Bistro Melati ditangguhkan sebagai contoh; Bakery Dimas mempunyai langganan kedaluwarsa. Tidak ada cabang atau admin kedua. |
| Trial dan langganan | Kombinasi aktif, trial, segera berakhir dan kedaluwarsa; paket Pro versi bulanan terkini. Trial global dan pengaturan yang sudah ada tidak ditimpa. |
| Riwayat pembayaran | 12 contoh verifikasi langganan bertanda CONTOH-LANGGANAN; komisi demo terkunci untuk dua rujukan. Snapshot baru berunit bulan, snapshot lama tidak diubah. |
| Produk dan kategori | Tiap toko mempunyai enam menu, kategori Makanan/Minuman, subkategori Kopi, ukuran M/L untuk Kopi Susu, foto contoh dan extra shot. |
| Bahan, kemasan dan resep | Tepung, cup kertas, stok awal, konversi pak, pembelian bahan, resep Pasta, pemetaan dine-in/takeaway. Lihat penerimaan bahan dan riwayat stok. |
| Kasir dan dapur | Tiga transaksi per toko dengan metode tunai, transfer, QRIS statis; satu pesanan preparing untuk papan dapur, shift terbuka dan arus kas otomatis. Tidak ada uang nyata diproses. |
| Cashflow dan laporan toko | Modal awal, pengeluaran perlengkapan, pembayaran POS dan pembelian bahan. Buka tanggal hari seeder dijalankan untuk melihat ringkasannya. |
| Promosi dan voucher | Diskon menu pilihan, voucher HEMAT10, hadiah dengan penukaran poin; pelanggan pertama memiliki 25 poin. |
| Pelanggan dan loyalitas | Dua pelanggan tiap toko; pelanggan pertama memiliki nomor lokal sintetis, PIN contoh 123456, akun poin dan riwayat penyesuaian. Nomor ini tidak dihubungi. |
| Meja dan pesanan QR | Dua meja dengan kapasitas empat orang dan tautan menu universal. Buka ikon QR di halaman meja. |
| Reservasi | Jadwal 09.00–22.00 dan reservasi terkonfirmasi besok pukul 12.00 waktu Jakarta. |
| Aset | Piring keramik, saldo peralatan dan audit awal. Dapat mencoba audit kerusakan/perawatan dari akun demo. |
| Anggota dan hak akses | Pemilik memiliki peran admin; anggota memiliki peran staf/kasir. Kelola izin melalui akun pemilik. |
| Profil toko dan pembayaran | Identitas pemilik terpisah, rekening Bank Contoh bernomor sintetis. Jangan gunakan untuk pembayaran nyata. |
| Referral dan marketing | Semua akun mendapat kode referral otomatis. Dian dan Rudi memiliki masing-masing satu rujukan dan komisi pending; dashboard profil marketing menampilkan miliknya sendiri. |
| Sandbox | Dua toko demo privat terisi katalog, stok, resep, pelanggan, anggota, transaksi, aset, promosi; pembayaran pending/failed/expired dan log AI success/error simulasi. Reset hanya memengaruhi sandbox pemilik. |
| Keamanan | Contoh login berhasil/gagal dan satu insiden peringatan, alamat dokumentasi 192.0.2.x dienkripsi. Tidak memblokir IP atau akun nyata. Sesi aktif berasal dari login sungguhan, bukan sesi palsu seeder. |
| AI | Pengaturan toko tersedia; log success/error model simulasi-demo hanya pada sandbox. Seeder tidak memanggil provider atau mengganti API key. |
| Maintenance dan pengumuman | Pengumuman informasi aktif dan contoh draft. Konfigurasi maintenance yang sedang digunakan dipertahankan; jika aktif, transaksi baru toko normal mengikuti pembatasannya. Gunakan sandbox untuk simulasi tanpa memengaruhi toko nyata. |
| Audit dan dashboard | Audit persiapan toko, lima aktivitas terbaru dengan Selengkapnya menuju audit berpagination; toko segera berakhir memakai data baru yang terbaca. |
| Laporan langganan/cashflow platform | Tidak dibatasi 92 hari; rentang harus berurutan. **Data demo tetap dikecualikan**, termasuk CSV. Riwayat pembayaran demo bisa dilihat di Riwayat dan audit; angka laporan bisnis tidak dipalsukan untuk demo. |
| SEO dan kesehatan sistem | Tetap membaca konfigurasi/status server sebenarnya, tidak diberi status sehat palsu oleh seeder. Provider, worker dan scheduler perlu verifikasi layanan tersendiri. |

## Pembersihan akun QA lama

`herd php artisan rejify:clean-qa` menampilkan pratinjau; tambahkan `--apply` untuk menghapus logis fixture beridentitas QA yang dikenali. Sasaran berupa pasangan pola email domain uji dan nama QA, bukan semua akun berdomain test. Super Admin dan akun lain dipertahankan. Sesi dicabut, toko diarsipkan, tautan menu dicabut dan referral diarsipkan. Histori order, pembayaran, audit dan identitas historis tetap tersimpan. Laporan rinci lokal berada di `storage/app/private/rejify/qa-cleanup-apply.json`.

Akun demo lama yang namanya sudah jelas tetap tersedia, di luar 20 akun showcase baru. Tidak memakai migrate:fresh, truncate, penghapusan histori atau deployment.
