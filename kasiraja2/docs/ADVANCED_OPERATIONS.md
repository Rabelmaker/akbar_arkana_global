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
