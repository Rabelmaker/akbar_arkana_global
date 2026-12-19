# Konversi bahan, reservasi, dan terjemahan katalog

## Menjalankan melalui Herd

```powershell
herd php artisan migrate
herd php artisan db:seed --class=StoreOperationsDefaultsSeeder
herd php artisan queue:restart
herd php artisan queue:work --sleep=1 --tries=3 --timeout=90
herd php artisan schedule:work
herd php artisan reverb:start --host=127.0.0.1 --port=8080
npm run dev
```

Herd melayani aplikasi di http://kasiraja2.test. Reverb dan queue worker diperlukan untuk notifikasi; scheduler mengantrekan ulang terjemahan yang tertunda setiap lima menit. Worker perlu dimulai kembali setelah `queue:restart` jika tidak memakai supervisor. Produksi memerlukan supervisor, WSS/origin yang benar, kredensial provider dan anggaran terjemahan yang disetujui operator. Jangan memuat kredensial ke browser.

## Harga bahan dan satuan

Bahan mempunyai satuan stok dasar; satuan lama tidak diubah. Buka ikon **Penerimaan dan konversi bahan** pada Bahan baku. Masukkan jumlah pembelian, satuan, total biaya perolehan, tanggal, dan catatan. Nilai ini bukan harga per ml dan tidak otomatis membuat catatan arus kas.

Satu liter susu seharga Rp31.000 menghasilkan Rp31/ml; resep 100 ml memakai HPP Rp3.100. Jika sisa 900 ml bernilai Rp27.900 lalu menerima 1 liter Rp41.000, nilai baru Rp68.900 untuk 1.900 ml. Biaya rata-rata dihitung dari jumlah dan nilai, bukan rata-rata sederhana dua harga.

Konversi standar: kg/g/mg dan liter/ml. Alias seperti Liter dan Gram diterima. Kemasan khusus bisa bertingkat: kotak = 1 liter, dus = 12 kotak. Server meratakan faktor menjadi satuan dasar dan menolak siklus, kode duplikat, atau penimpaan konversi standar. Konversi massa ke volume memerlukan faktor khusus bahan. Faktor resep serta penerimaan tersimpan sebagai snapshot; mengubah preset pembelian tidak menulis ulang transaksi lama. Resep tersimpan mempertahankan faktor yang dipakai saat disimpan dan dapat diedit untuk menggunakan faktor terbaru.

Nilai stok dihitung dengan desimal presisi tinggi; kuantitas stok tetap empat desimal. Hasil konversi di bawah presisi tersebut ditolak. HPP total porsi dibulatkan sekali ke presisi uang aplikasi, sehingga pecahan kecil tidak hilang akibat pembulatan setiap porsi. Quote merupakan estimasi; snapshot biaya difinalkan ketika stok dikonsumsi. Pembayaran tertunda tidak membekukan biaya bahan lama. Refund baru mengembalikan nilai mutasi aslinya. Transaksi lama tanpa snapshot HPP tidak dianggap memiliki laba terverifikasi.

Bahan lama dengan biaya tersimpan diinisialisasi dari biaya tersebut ketika ada transaksi stok berizin. Bahan tanpa biaya tidak ditebak: isi biaya/nilai saldo awal sebelum penerimaan baru jika stok sudah ada. Pengisian massal lokal sengaja dibatasi ke tenant demo/sandbox yang diverifikasi:

```powershell
herd php artisan inventory:initialize-values TENANT_ID --preview
herd php artisan inventory:initialize-values TENANT_ID
```

Perintah ini menolak tenant merchant nyata. Data stok, harga historis, dan snapshot penjualan merchant nyata tidak direset.

## Reservasi

Menu Reservasi tersedia bagi role yang memiliki izin `reservations.view/create/manage/settings`, pada semua paket. Pengaturan default: slot 30 menit, durasi 90 menit, toleransi 15 menit, rentang pemesanan maksimal 90 hari. Reservasi publik awalnya mati; aktifkan setelah mengatur jadwal buka/tutup tiap hari menurut timezone toko. Jam lintas tengah malam belum didukung.

Pelanggan masuk menggunakan nomor HP/PIN lalu memilih Reservasi meja pada menu. Staf juga dapat memasukkan nama, nomor HP, jumlah orang, waktu, preferensi meja dan catatan. Permintaan Menunggu tidak mengunci meja. Saat konfirmasi, satu meja wajib memiliki kapasitas cukup dan tidak berbenturan dengan reservasi Dikonfirmasi/Hadir lain; pemeriksaan berjalan dalam transaksi dengan lock toko. Versi lama ditolak dengan konflik.

Alur: Menunggu → Dikonfirmasi → Hadir → Selesai. Penolakan dan pembatalan staf membutuhkan alasan. Tidak hadir ditandai staf setelah toleransi; tidak berubah otomatis. Pelanggan hanya dapat melihat dan membatalkan reservasinya sendiri sebelum Hadir. Tombol Buka kasir pada reservasi Hadir membawa pelanggan dan meja ke checkout, tanpa membuat penjualan otomatis. Belum mencakup DP, prapesan atau penggabungan meja.

Antrean, kalender tujuh hari/filter tanggal, riwayat, dan detail audit tersedia. Mobile memakai kartu. Kanal `stores.{merchant}.reservations` memerlukan keanggotaan dan izin reservasi; payload hanya ID. Pemberitahuan mengarahkan staf ke detail yang tetap diambil lewat API berizin. Maintenance/langganan berakhir menghentikan permintaan baru dan pengaturan; pembatalan/kedatangan/penyelesaian yang sudah berjalan tetap tersedia.

## Terjemahan

Data katalog Indonesia diterjemahkan ke Inggris melalui job setelah penyimpanan berhasil. Identitas cache adalah tenant, hash teks sumber, dan bahasa tujuan, sehingga toko dalam satu tenant tidak menerjemahkan teks yang sama berulang. Cache lama yang cocok dapat digunakan kembali. Nama pelanggan/staf, nomor telepon dan catatan pribadi tidak dikirim ke provider.

Perubahan harga/stok tanpa teks baru tidak mengantrekan panggilan baru. Halaman hanya membaca terjemahan tersimpan; jika belum tersedia, bahasa sumber tetap ditampilkan. Cache tetap dapat dibaca saat provider mati. Form edit mempertahankan bahasa sumber. Teks UI menggunakan kamus, bukan panggilan AI.

Super admin → AI mempunyai **Anggaran panggilan terjemahan / hari**, default 500 permintaan. Ini anggaran panggilan terpisah dari waiter, bukan estimasi biaya rupiah provider. Batas nol menunda seluruh panggilan baru. Kegagalan/batas provider tidak menggagalkan penyimpanan katalog. Job dibatasi 25 teks per batch, tiga percobaan per job, dan sepuluh percobaan per teks sebelum membutuhkan retry eksplisit:

```powershell
herd php artisan catalog:translate-pending
herd php artisan catalog:translate-pending --tenant=TENANT_ID --retry-failed
```

Retry eksplisit harus memilih tenant dan tetap mengikuti anggaran platform. Demo/sandbox tidak memanggil provider berbayar; fixture Inggris berada pada `database/seeders/data/cafe-translations-en.json`. Pengujian provider menggunakan HTTP fake, bukan panggilan produksi.

## Aset dan tampilan laporan

Aset tidak memiliki input lokasi/kategori atau tombol arsip. Pembuatan hanya jumlah Baik. Audit menyediakan Rusak, Hilang, Maintenance, Tambah aset. Maintenance mempunyai saldo sendiri; Selesaikan maintenance mengembalikan jumlah ke Baik atau Rusak. Hilang dapat mengurangi kondisi asal. Semua perubahan dibatasi saldo dan dicatat. Riwayat serta tabel menggunakan nomor urut.

Donat berukuran maksimal sekitar 240 px di kartu sepertiga lebar desktop. Di sebelahnya tersedia tab 10 Makanan dan 10 Minuman dengan foto, peringkat, porsi serta penjualan sebelum pajak. Kelompok kategori utama ditetapkan eksplisit dan diwarisi subkategori. Donat/peringkat memakai seluruh hasil filter sebelum pagination, bukan hanya halaman tabel pertama.

Ringkasan pembayaran memakai urutan Subtotal → Potongan beserta nama → Subtotal setelah potongan → Pajak → Total pembayaran. Tombol cetak bill/tiket dapur sejajar, berjarak konsisten dan mengikuti izin. Tiket tetap satu pesanan, tanpa harga, berukuran 58/80 mm dari pengaturan toko.

## Membangun ulang demo

```powershell
herd php artisan demo:rebuild --preview
herd php artisan demo:rebuild --confirm=TOKEN_DARI_PRATINJAU
```

Konfirmasi terkait daftar tenant pada pratinjau. Hanya tenant KasirAja Demo dengan owner berpenanda demo dan sandbox demo aktif yang ditargetkan. Fixture lama diarsipkan dengan kepemilikan arsip, tautan publik dicabut, dan akun/password asli dipertahankan. Seeder mengikat kembali akun demo secara eksplisit ke toko demo pengganti; akun toko arsip biasa tidak otomatis dipindahkan. Merchant nyata tidak dipilih. Tidak memakai `migrate:fresh` atau penghapusan global.

`KasirAjaFreshDemoSeeder` membuat tepat 50 produk aktif/arsip katalog yang tersedia pada tenant demo baru, dengan foto, varian, kelompok makanan/minuman, resep, dua penerimaan bahan, biaya rata-rata, kemasan per mode, aset/audit/maintenance, pelanggan PIN awal, meja, promosi, voucher, shift, transaksi ber-HPP lengkap, refund dan reservasi. Beberapa produk sengaja tidak aktif sebagai contoh status katalog; jumlah produk yang tidak dihapus tetap tepat 50. Seeder biasa idempotent dan mempertahankan perubahan setelah marker awal. Gunakan reset terpisah untuk mengganti data lama.

Bukti verifikasi dan keterbatasan lingkungan dicatat pada `docs/PROGRESS.md`.


## Penyederhanaan operasional — 6 Desember 2026

Bahan baku memakai alur Pembelian → Resep per porsi. Pada bahan baru, pilih satuan pemakaian dan stok minimum; pembelian awal opsional disimpan atomik bersama bahan. Pembelian menggunakan jumlah kemasan × isi per kemasan, satuan isi, total harga beli, tanggal waktu toko, dan catatan opsional. Kemasan dapat disimpan/dipilih kembali dengan izin pengaturan bahan. Bagian Pengaturan lanjutan menampung konversi bertingkat dan faktor khusus; biaya rata-rata dihitung server. Harga bahan tidak diedit dari formulir metadata normal. Saldo lama tanpa biaya dilengkapi lewat Nilai stok awal, dengan pemeriksaan saldo terbaru dan catatan mutasi; tidak menulis ulang transaksi lama.

Pratinjau pembelian menunjukkan jumlah masuk, biaya per satuan, dan rata-rata setelah penerimaan. Editor resep menampilkan biaya tiap bahan serta HPP bahan untuk satu porsi dari layanan server. Biaya pilihan tambahan dan kemasan tetap ditentukan dari konfigurasi transaksi, bukan ditebak dari resep.

Ringkasan dashboard/laporan memakai penjualan setelah diskon sebelum pajak − modal bersih tercatat − refund sebelum pajak. Label kartu mengikuti permintaan, Penjualan bersih; angka ini mengurangi HPP dan tidak boleh disamakan dengan laba bersih setelah biaya operasional. Pajak penjualan, pajak refund, dan pajak neto ditampilkan terpisah. Arus kas tetap berdasarkan uang masuk/keluar aktual. Pengurangan modal saat refund memerlukan bukti pembalikan stok atau penanda pengembalian yang ditulis layanan stok. Biaya historis tidak lengkap tetap ditandai. Ekspor dan rekap harian memakai rumus yang sama.

Reservasi pelanggan/staf memilih tanggal, jumlah orang, lalu tombol jam tersedia. Pengaturan toko tetap menentukan jam layanan, durasi dan toleransi; interval awal 30 menit ditangani server. Pilihan jam tidak menjamin meja sampai staf mengonfirmasi dengan pemeriksaan konflik atomik. Reservasi, riwayat pesanan, dan Masuk/Akun berada pada header menu. Setelah masuk, pelanggan kembali ke tindakan reservasi. Pengaturan jadwal memakai sakelar menyala untuk hari buka. Tab Tampilan pada Profil dihapus; URL lama diarahkan ke Profil, tema/bahasa navbar tetap tersedia.

Semua permintaan HTTP aplikasi KasirAja menggunakan helper same-origin bersama. Token diperbarui antartab; respons 419 memicu pembaruan sesi/token dan satu kali percobaan ulang. Timeout/kegagalan jaringan tidak diulang otomatis. CSRF dan otorisasi server tetap aktif, termasuk kanal Reverb. Pembaruan halaman, baseline notifikasi, dan klik pembuka audio senyap; Uji suara tersedia terpisah. Event baru hanya berbunyi sekali antartab. Kamus Inggris diperluas untuk label, pilihan, dialog, status, pesan umum, dan teks bantuan; katalog tetap membaca cache database tanpa panggilan AI saat membuka halaman.

API tambahan: GET `/session/csrf`; GET `/api/v1/reservations/{merchant}/slots`; endpoint ketersediaan pelanggan menerima `date` + `party_size` dengan respons `slots` berisi jam dan meja sesuai kapasitas. Bentuk lama `starts_at` tetap kompatibel. POST `/api/v1/ingredients/{merchant}/{item}/preview` dan `/opening-value`; penerimaan mendukung `package_size` serta `package_name` opsional. POST `/api/v1/operations/{merchant}/recipe-preview` memberi estimasi biaya privat. Metadata bahan baru dapat menyertakan `opening_purchase`. Snapshot dan data merchant tidak direset.


## Drawer pelanggan dan usulan jadwal reservasi — 6 Desember 2026

Pada layar di bawah 960 px, tombol pelanggan beserta pengubah bahasa/tema/fullscreen berada di drawer kanan. Keranjang dan pelayan AI tidak menutupi drawer. Desktop tetap memakai toolbar. Reservasi pelanggan tersedia hanya melalui tautan menu tanpa meja terikat (menu universal); seluruh endpoint reservasi pelanggan memeriksa batas ini, termasuk ketersediaan, riwayat, pengajuan, pembatalan, dan persetujuan usulan. QR meja tetap digunakan untuk memesan pada meja tersebut.

Staf mengonfirmasi jadwal yang dipilih pelanggan, cukup memilih meja yang tersedia pada waktu itu. Input tanggal tidak muncul lagi pada konfirmasi normal. Jika tidak ada meja yang cukup, pilih Usulkan jadwal lain atau Batalkan. Usulan memuat waktu, meja dan alasan; hanya tersedia untuk reservasi yang terhubung dengan akun pelanggan. Pembatalan staf tetap memerlukan alasan.

Usulan tidak mengganti tanggal/status awal maupun mengunci meja baru. Pelanggan melihat jadwal lama dan usulan pada Reservasi saya, lalu menyetujui atau membatalkan reservasi. Saat menyetujui, server mengunci konteks toko/reservasi, memeriksa versi, kapasitas dan benturan kembali. Jika meja sudah terisi, usulan tidak diterapkan dan jadwal awal tidak berubah. Usulan serta hasil persetujuan tersimpan dalam audit. Dialog pelanggan mengambil pembaruan secara senyap saat terbuka.

API perubahan status menerima `reschedule_proposed` untuk staf dan `proposal_accepted` untuk pelanggan pemilik reservasi. `schedule_proposal` menyimpan usulan aktif; `reservation_events.details` menyimpan jejaknya. Status reservasi tetap pending/confirmed sampai usulan disetujui. Perubahan langsung tanggal pada konfirmasi reservasi akun pelanggan ditolak. Migrasi bersifat tambahan dan tidak mengubah jadwal lama.


## Satuan, voucher hadiah, dan pajak — 15 Desember 2026

### Bahan dan pembelian

Katalog satuan bersama berada di `resources/data/inventory-units.json`. Pilihan g/gram, l/liter, dan alias lain disatukan untuk input/perhitungan. Kode satuan stok lama dan snapshot mutasi tetap dipertahankan. Tersedia satuan berat, volume, hitungan, dan kemasan; kemasan khusus serta massa ke volume tetap memerlukan faktor khusus bahan. Menambah nama satuan tidak berarti mengasumsikan isi kemasan.

Form pembelian memakai **Jumlah langsung** atau **Per kemasan**. Pilih kemasan tersimpan untuk mengisi isinya kembali. Total biaya, jumlah masuk, dan rata-rata tertimbang dihitung server; konversi khusus berada di Pengaturan lanjutan. Contoh 1 kotak × 1.000 ml Rp31.000 menghasilkan Rp31/ml dan resep 100 ml memiliki HPP Rp3.100.

### Voucher produk gratis otomatis

Pada Voucher umum maupun Hadiah poin, pilih **Produk gratis otomatis**. Cakupan minimum belanja mengacu hanya pada produk berbayar yang memenuhi cakupan promosi. Atur pool hadiah secara terpisah: produk terpilih, kategori (termasuk subkategori), atau semua produk; gunakan batas harga normal sebelum tambahan/kemasan bila diperlukan.

Atur jumlah tetap atau kelipatan minimum belanja, batas keseluruhan 1–100 unit, dan urutan prioritas beserta batas jumlah tiap kandidat. Untuk pool kategori/semua, kandidat eksplisit didahulukan lalu produk lain berurutan menurut ID. Varian dan pilihan tambahan wajib harus ditentukan; produk dengan konfigurasi belum lengkap tidak dipilih secara otomatis. Pilihan opsional tidak ditambahkan.

Hadiah muncul otomatis sebagai baris baca saja pada tinjauan checkout. Harga produk, tambahan wajib, dan kemasan standar dibebaskan seluruhnya. Stok, hold, HPP, dan pengembalian stok tetap dicatat. Hadiah tidak ikut memenuhi minimum belanja atau menambah kelipatan. Jika seluruh jumlah hadiah tidak tersedia, voucher ditolak dan tidak mencatat sebagian hadiah atau membebankan pengganti berbayar.

Quote mengembalikan `gift_signature`; checkout mengirim `expected_gift_signature`. Perubahan hadiah/ketentuan memerlukan tinjauan ulang dengan respons 409. Perubahan biaya persediaan/counter penggunaan saja tidak memerlukan tinjauan ulang. Kunci request tetap mencegah transaksi ganda. Aturan baru memakai versi 4; terms voucher poin yang sudah diterbitkan tetap memakai snapshot masing-masing.

### Langganan dan pajak

Halaman **Langganan** menampilkan paket dari konfigurasi platform, penanda rekomendasi, kuota, paket aktif/trial, serta tagihan. Blok koneksi pembayaran toko dihapus dari halaman ini; akun gateway dan kemampuan pembayaran pesanan tetap berjalan.

Ringkasan **Pajak penjualan** merupakan pajak pembayaran terverifikasi dikurangi pajak refund tercatat pada tanggal refund. Status dapur tidak mengecualikan transaksi lunas. Rincian dapat dibuka per pesanan dengan tanggal lokal, status, dasar pengenaan setelah diskon, tarif historis, dan pajak bertanda positif/negatif. Periode refund saja dapat bernilai negatif. Endpoint `/api/v1/insights/{merchant}/taxes` memerlukan izin laporan, mempertahankan isolasi toko, dan menghitung total sebelum pagination.

### Progres dapur per porsi dan formulir ringkas

Dapur menampilkan jumlah siap per baris. Gunakan −/+ untuk sebagian porsi atau centang untuk menandai seluruh porsi baris tersebut. Membatalkan centang diperbolehkan selama pesanan belum diselesaikan. Setelah semua porsi siap, tekan **Selesaikan pesanan**; pesanan masuk riwayat baca saja. Pelanggan melihat kesiapan tiap item melalui pembaruan otomatis lima detik. Pembaruan progres tidak mengubah pembayaran, stok, HPP, atau membunyikan notifikasi pesanan baru. Konflik versi menampilkan data terbaru.

Tambah aset hanya memerlukan nama dan jumlah baik; nilai per unit opsional. Server mencatat alasan awal **Saldo awal aset**. Perubahan dan audit tetap memerlukan catatan. Riwayat menampilkan perpindahan kondisi secara ringkas; buka **Lihat rincian** untuk saldo yang berubah.

Bahan memakai satuan pemakaian resep. Pembelian awal tidak terbuka secara default. Dialog penerimaan dibagi menjadi **Pembelian**, **Satuan pembelian**, dan **Riwayat**. Pilih jumlah langsung atau per kemasan; tanggal dan catatan tersedia pada **Detail pembelian**. Pratinjau konversi menggunakan resolver server tanpa menyimpan atau mengubah stok. Saldo lama tanpa nilai tetap harus dilengkapi melalui tindakan khusus.

Katalog menampilkan **Promo bersyarat** dengan informasi melalui hover, fokus keyboard, atau ketukan. Minimum menjelaskan total belanja yang memenuhi cakupan promo, bukan minimum membeli satu produk. Checkout menampilkan promo diterapkan dekat total dan melipat promo lain dalam **Promo tersedia**. Label **Produk gratis** tetap memakai mekanisme hadiah otomatis server.

### Penerapan aman

Jalankan `herd php artisan migrate` untuk penambahan kolom nullable/default tanpa reset. `InventoryUnitSeeder` dapat dijalankan ulang secara idempotent. Tidak memerlukan reset demo, perubahan akun/password, atau perhitungan ulang transaksi lama. Gunakan `npm run dev` untuk Vite pada Herd. Pengujian penuh yang merender PDF memerlukan `herd php artisan test --compact -d memory_limit=512M` pada instalasi dengan batas default 128 MB.
