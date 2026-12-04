# Checkout mandiri dan split bill — 3 Desember 2026

## Mencoba di Herd

Jalankan `herd php artisan migrate`, lalu `herd php artisan db:seed --class=KasirAjaSelfServiceSeeder`. Seeder bersifat tambahan dan khusus akun sintetis `loyalty@kasiraja.test` (Ruang Rasa). Jika akun sudah ada, kata sandi, poin, transaksi dan konfigurasi dipertahankan. Akun baru memperoleh kata sandi acak yang ditampilkan sekali oleh seeder dasar. Seeder memuat contoh QRIS menunggu verifikasi dan split dua pembayar dengan bukti sintetis. QR dan bukti fixture bukan pembayaran nyata.

Buka **Meja & menu pelanggan → QR universal → Lihat & unduh QR → Buka menu**. Pembuatan meja langsung menyediakan QR meja tanpa publikasi terpisah. Satu QR universal membuka semua produk; pelanggan memilih meja aktif atau bawa pulang. QR meja lama tetap berlaku dan mengunci meja terkait. Jika QR universal dicabut/dihapus, aplikasi menyediakan penggantinya.

1. Pelanggan dapat memesan sebagai tamu. Untuk poin dan voucher, gunakan **Masuk / Daftar**: nama, nomor HP, PIN enam digit dan konfirmasi PIN. Email tidak diperlukan. Nomor Indonesia dinormalisasi dan akun terpisah per cabang.
2. Pelanggan lama atau yang lupa PIN meminta **Aktivasi / ganti PIN** pada detail poin pelanggan di kasir. Kasir memeriksa identitas pelanggan, lalu membagikan tautan sekali pakai yang berlaku 15 menit. Penggantian PIN membatalkan sesi pelanggan lama.
3. Tambahkan produk, pilih varian/kemasan/add-on, lalu tekan **Periksa pesanan & checkout** untuk membuka modal identitas, meja, catatan dan voucher. Rincian harga server, potongan, pajak bila aktif dan total ditampilkan sebelum konfirmasi.
4. Pada pelacakan, bayar penuh atau **Ubah pembagian** berdasarkan nominal maupun item/porsi. Seluruh porsi wajib dibagi sekali dan jumlah pembayaran harus sama persis dengan total. Pembagian terkunci setelah bukti/pembayaran pertama.
5. QRIS dan dropzone langsung muncul pada wizard untuk setiap bagian setelah nominal dikonfirmasi saat checkout. Pembayar membayar sesuai nominal lalu mengunggah bukti. Tautan panjang tidak ditampilkan sebagai kolom formulir. Pelanggan tidak dapat menyatakan pembayarannya sendiri sudah lunas.
6. Kasir membuka **Pesanan → Lihat pesanan → Pembayaran & pembagian tagihan**, memeriksa gambar bukti lalu mengonfirmasi atau menolaknya dengan alasan. Bukti ditolak dapat dikirim ulang tanpa membuat tagihan baru.
7. Seluruh bagian harus lunas sebelum pesanan masuk antrean dapur. Wizard mengikuti pembayaran → verifikasi → antrean → disiapkan → siap → selesai. **Pesan lagi** dapat dipakai sebelum pesanan terdahulu selesai. **Riwayat pesanan** pada header dapat membuka kembali wizard; pesanan tamu disimpan pada perangkat yang sama dan dipisahkan per cabang. Beberapa pesanan pada meja sama tetap terpisah.
8. Bill tersedia setelah lunas, menggunakan snapshot identitas/logo cabang dan rincian metode setiap bagian. Cetak lewat dialog browser ke printer thermal 58/80 mm yang telah terpasang.

## Kasir dan loyalitas

Di checkout POS, pilih **Bagi tagihan setelah membuat pesanan**, simpan pesanan, lalu tentukan bagian dan terima pembayaran tunai/transfer/QRIS masing-masing. Uang diterima dan kembalian dicatat untuk tunai. Metode campuran tidak membuat pemasukan ganda.

Poin hanya diberikan sekali saat seluruh tagihan lunas kepada pemilik pesanan. Voucher dipakai sekali pada keseluruhan pesanan; pembayar bagian tidak memperoleh poin pesanan pemilik lain. Pesanan total nol menunggu konfirmasi kasir tanpa bukti QRIS, pemasukan kas maupun poin fiktif.

`Simulasi loyalitas` pada data sebelumnya hanyalah nama shift fixture, bukan mode aplikasi. Seeder mengubahnya menjadi **Shift pagi**, terbatas pada akun sintetis tersebut.

## Operasional dan kompatibilitas

- Reservasi stok 15 menit sebelum ada bukti. Bukti yang sedang diperiksa mempertahankan reservasi sampai kasir memutuskan. Pembatalan/expiry melepaskan reservasi; checkout POS memperhitungkan stok yang sudah dipesan.
- Jalankan scheduler Laravel (`herd php artisan schedule:work` saat development; scheduler tiap menit di server). `orders:expire-reservations` juga tersedia manual. Pembacaan/tindakan pembayaran memeriksa expiry, dan perhitungan stok mengabaikan reservasi kedaluwarsa.
- `menus:ensure-universal` menyediakan QR default untuk cabang lama. `payments:backfill-parts` tersedia untuk menampilkan pembayaran transaksi lama sebagai satu bagian tanpa membuat pemasukan baru; tidak wajib untuk mempertahankan transaksi lama.
- Laporan/CSV menampilkan total penjualan tanpa kolom rincian pajak. Pengaturan pajak tetap opsional untuk checkout/bill. Penerimaan per bagian mengikuti waktu uang diterima; pembagian metode memakai metode aktual.
- Login staf dan pelanggan memakai identitas sesi berbeda. Bukti/QR pembayaran disimpan privat; tautan bagian tidak membuka identitas, akun poin, tautan pemilik atau bagian pembayar lain.
- QRIS masih diverifikasi manual. Gateway pembayaran dan OTP tidak termasuk pekerjaan ini. Cetak fisik membutuhkan printer/driver terpasang; verifikasi saat ini memakai HTML dan browser, bukan perangkat thermal fisik.

## Bukti verifikasi

Lihat `tests/Feature/SelfServiceTest.php`, `tests/browser/self-service.mjs` dan `docs/screenshots/self-service/`. Pemeriksaan mencakup registrasi/PIN, aktivasi sekali pakai, perubahan PIN, reservasi/expiry/overselling, item dan nominal split, pembulatan diskon/pajak, pembayaran campuran/refund, beberapa pesanan satu meja, privasi tautan bagian, poin sekali dan transaksi nol. Browser melalui Herd/Vite memeriksa kedua tema pada 390/768/1440 px serta alur checkout → bukti → konfirmasi kasir → lunas.

Jika QRIS belum diunggah, modal menjelaskan bahwa kasir perlu menyiapkannya sebelum checkout berbayar. Jika program poin mati, penukaran hadiah ditahan dengan keterangan yang jelas. Saldo tidak dihapus.
