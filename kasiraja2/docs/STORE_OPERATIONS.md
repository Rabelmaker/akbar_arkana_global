# Operasional toko dan dapur

## Menjalankan lokal melalui Herd

Aplikasi tetap berada di http://kasiraja2.test. Jalankan migrasi dan default baru:

```powershell
herd php artisan migrate
herd php artisan db:seed --class=StoreOperationsDefaultsSeeder
npm run dev
```

`StoreOperationsDefaultsSeeder` menambahkan izin dapur/aset kepada role admin dan mengaktifkan PIN awal 123456 hanya untuk pelanggan dengan nomor ternormalisasi unik yang belum memiliki PIN. PIN yang sudah ada tidak ditimpa. Seed ini idempotent; PIN hanya disimpan ter-hash.

Realtime memerlukan dua proses tambahan:

```powershell
herd php artisan reverb:start --host=127.0.0.1 --port=8080
herd php artisan queue:work --sleep=1 --tries=3 --timeout=30
```

Reverb dan worker telah dijalankan saat verifikasi lokal. Setelah komputer/proses dihentikan, jalankan kembali. Produksi harus menjalankannya sebagai service/supervisor, menggunakan WSS serta origin/domain yang benar. Konfigurasi server menggunakan `BROADCAST_CONNECTION=reverb` dan `REVERB_APP_ID/KEY/SECRET/HOST/PORT/SCHEME/ALLOWED_ORIGIN`; secret tidak dikirim ke browser. Endpoint klien hanya mengembalikan app key publik dan alamat koneksi.

Buka Notifikasi pesanan lalu Aktifkan suara satu kali. Browser mensyaratkan interaksi pengguna sebelum audio. Bunyi tidak bekerja bila browser ditutup. WebSocket menjadi jalur utama; polling lima detik tetap menjadi fallback. Event dikirim setelah transaksi database commit dan hanya berisi identitas toko/pesanan/event. Kanal privat memverifikasi keanggotaan dan izin. Notifikasi dibaca hilang dari daftar per pengguna, tanpa menghapus audit.

## Pengaturan wajib sebelum penjualan

Produk lama tidak dipetakan otomatis. Buka editor produk dan tentukan kemasan Dine-in serta Takeaway, atau pilih Tanpa kemasan secara eksplisit. Produk belum lengkap ditandai dan ditolak server. Varian mewarisi produk bila tidak mempunyai pemetaan khusus; pemetaan khusus mengikuti konfigurasi varian aktif. Harga master kemasan dapat termasuk harga produk atau ditambahkan.

Kasir/pelanggan memilih jenis pesanan sebelum memilih produk. Kemasan ditentukan server; input packaging_id dari keranjang lama diabaikan. Pergantian jenis pesanan menghitung ulang harga/kemasan/stok dan menampilkan total untuk ditinjau kembali. Transaksi lama mempertahankan snapshot.

Harga modal bahan mengikuti satuan stok: contoh harga per gram dan resep dalam gram. Tidak ada konversi satuan otomatis. Produk resep menggunakan biaya bahan + komponen tambahan terpilih + kemasan habis pakai. Aset dine-in tidak dibebankan per sajian. Nilai kosong berarti belum lengkap dan memblokir penjualan resep; biaya nol harus diisi eksplisit. HPP bahan terlihat di editor; HPP transaksi disimpan sebagai snapshot saat checkout.

## Dapur, aset, promosi, dan pelanggan

- Halaman Dapur memisahkan Antrean dan Riwayat dapur. Satu kartu berisi seluruh item pesanan. Tekan Selesai setelah semua item siap; server secara atomik memindahkan pesanan ke riwayat dan status Siap. Ini belum menandai pesanan disajikan/Selesai di kasir. Pesanan lama berstatus Siap/Selesai juga muncul di riwayat. Penyelesaian memakai versi untuk menolak konflik. Pembaruan latar belakang tidak menyalakan ulang loading atau mengganti kartu yang tidak berubah.
- Cetak tiket dapur dari detail pesanan atau dapur. Ukuran 58/80 mm mengikuti Pengaturan toko → Pajak dan struk → Bill & tiket dapur, sama dengan ukuran default cetak bill. Pengaturan cetak terbaru berlaku juga saat mencetak ulang pesanan lama; snapshot identitas dan nominal transaksi tetap dipertahankan. Tiket tidak memuat harga/pajak/HPP; pembukaan cetak berikutnya berlabel CETAK ULANG. Gunakan dialog cetak browser dengan ukuran kertas printer yang sesuai.
- Berikan izin kitchen.view/update/print sesuai tugas staf. Role dapur tidak otomatis memperoleh laporan/keuangan. Aset memakai izin assets.view/create/update/delete.
- Menu Aset toko memakai inventaris yang sama dengan wadah aset. Tambah aset hanya menerima jumlah kondisi baik, kategori, nilai perolehan per unit dan alasan; lokasi dihapus dari formulir. Gunakan Audit aset untuk mencatat kerusakan (baik → perlu diperbaiki), kehilangan (mengurangi saldo baik/rusak dan mencatat pengurangan), perbaikan (rusak → baik), serta penambahan. Setiap perpindahan dibatasi saldo dan dicatat beserta alasan. Aset tidak habis saat penjualan, tanpa penyusutan. Arsip memerlukan saldo baik/rusak nol dan tidak digunakan kemasan; catatan kehilangan tetap tersimpan.
- Diskon/voucher mendukung semua produk atau beberapa produk. Diskon terbaik dipilih per baris produk, tanpa menumpuk pada item sama. Satu voucher mengganti diskon otomatis setelah konfirmasi. Minimum memakai subtotal produk yang memenuhi cakupan, sebelum pajak serta potongan. Tambahan dan biaya kemasan terpisah tetap mengikuti dasar promosi produk yang sudah berlaku.
- Aturan promosi baru memakai rules_version3. Nominal tetap berlaku sekali pada subtotal eligible promosi, bukan dikalikan porsi. Aturan versi lama tetap dapat dipakai sesuai versi tersimpannya. Snapshot memuat alokasi diskon untuk laporan.
- Pelanggan buatan kasir dengan nomor valid memakai PIN awal 123456. Pelanggan boleh mengganti PIN dari akun menu mandiri menggunakan PIN lama dan konfirmasi PIN baru. Penggantian opsional, mencabut sesi lama melalui pin_version; kasir tetap dapat memilih pelanggan tanpa PIN.

## Laporan

Laporan produk tersedia di halaman Laporan, dengan grafik donat lima produk terlaris dan Lainnya, pencarian, rentang, urutan porsi/transaksi/penjualan/laba, rincian varian otomatis dan CSV sesuai izin serta paket. Porsi/transaksi menunjukkan penjualan lunas bruto. Nilai penjualan setelah potongan tidak termasuk pajak; refund dibukukan pada tanggal reversal dan mengembalikan HPP ketika stok dikembalikan.

Laba kotor = penjualan terverifikasi sebelum pajak − HPP. Ini belum dikurangi gaji, sewa dan biaya operasional. Histori tanpa snapshot biaya ditandai, tidak dihitung sebagai laba akurat. Harga bahan terbaru tidak mengubah transaksi lama. Alokasi diskon histori yang belum memiliki kolom per baris dihitung dari snapshot yang tersimpan untuk tampilan laporan, tanpa menulis ulang baris transaksi. Nominal besar dialokasikan dengan operasi integer agar tidak overflow atau kehilangan pecahan rupiah.

## Seeder dan verifikasi

```powershell
herd php artisan db:seed --class=KasirAjaOperationsDemoSeeder
```

Seeder ini hanya mengisi tenant berpenanda sandbox. Fixture mencakup pemetaan mode, aset, biaya bahan, diskon semua/sebagian menu, voucher, dan PIN awal. Sandbox baru memuat pesanan tiga porsi sebagai satu pesanan dapur. Seeder sandbox lama dan fixture kafe/loyalitas telah disesuaikan; tidak menjalankan reset data merchant nyata.

```powershell
herd php artisan test --compact
npm run check
npm run build
node tests/browser/store-operations.mjs
```

Browser membuat akun/toko QA sintetis tersendiri, menguji event Reverb sungguhan, notifikasi dibaca, bunyi antartab, progres dapur, tiket tanpa harga, serta layout 390/768/1440 pada dua tema. Screenshot: docs/screenshots/store-operations. Hasil milestone: docs/PROGRESS.md.


## Seeder lengkap lokal

```powershell
herd php artisan db:seed --class=KasirAjaCompleteDemoSeeder
```

Perintah ini menyatukan konfigurasi SaaS, 50 produk kafe bergambar, kategori, varian, bahan/resep, tambahan, kemasan per mode, aset/audit, pelanggan/PIN, loyalitas/promosi, meja/QR, staf/role, shift, transaksi kas/QRIS/split sintetis, dan sandbox dengan antrean serta riwayat dapur dan penjualan berbagai varian. Seeder dibatasi local/testing dan tidak mengirim pembayaran atau AI berbayar. Ia hanya melengkapi biaya kosong dan pemetaan fixture tenant KasirAja Demo yang owner-nya berpenanda demo. Marker menjaga pengubahan pengguna setelah seed pertama, stok terpakai, dan transaksi lama. Snapshot HPP historis tidak diisi ulang dari harga bahan saat ini. Password akun yang sudah ada tidak ditimpa.

Laporan menampilkan kartu Penjualan total, Modal, Pengembalian, Penjualan bersih. Modal merupakan HPP snapshot yang diketahui, dibalik pada tanggal refund; transaksi tanpa biaya ditandai. Catatan kas yang dibatalkan tetap tersedia untuk audit tetapi tidak dihitung sebagai pengeluaran laporan. Respons laporan tidak disimpan cache dan tampilan dimuat ulang saat jendela kembali aktif.

Tag produk bebas dibuat dengan mengetik lalu Enter (maksimal 12 tag, 40 karakter). Tag bawaan dan Top Selling otomatis tetap tersedia. Jenis retail dan dua input stok ditampilkan sebagai tiga kolom pada desktop, menumpuk saat ruang tidak cukup.
