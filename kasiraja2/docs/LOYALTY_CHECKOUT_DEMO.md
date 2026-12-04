# Simulasi loyalitas, katalog, pajak, dan QRIS

Gunakan `herd php artisan db:seed --class=KasirAjaLoyaltyCheckoutSeeder`. Seeder hanya tersedia di local/testing, membuat tenant sintetis **Ruang Rasa · Simulasi** dan cabang **Ruang Rasa**. Akun `loyalty@kasiraja.test` mendapat kata sandi acak yang dicetak sekali pada pemanggilan pertama. Pemanggilan ulang mempertahankan kata sandi, pengaturan, stok, poin, dan transaksi yang telah diubah pengguna. Seeder tidak memasukkan data ke cabang produksi atau Sandbox.

## Poin dan voucher

Program contoh menggunakan 1 poin per Rp10.000 belanja sesudah potongan, sebelum pajak. Pajak 11% ditambahkan pada tagihan. Transaksi gratis tidak menghasilkan poin atau pemasukan kas.

| Pelanggan | Nomor HP | Kondisi awal |
| --- | --- | --- |
| Rina | 081234500101 | 14 poin, riwayat transaksi, voucher tersedia/terpakai/dicadangkan/dibatalkan/kedaluwarsa |
| Budi | 081234500102 | 1 poin, contoh poin belum cukup |
| Sari | 081234500103 | 0 poin, pelanggan baru |
| Dimas | 081234500104 | -3 poin, contoh refund dan koreksi dengan audit; penukaran ditahan |

Hadiah: potongan Rp5.000 dengan 5 poin; potongan 10% dengan 10 poin; satu Kopi Susu Regular gratis dengan 15 poin. Hadiah gratis yang sudah digunakan juga terdapat pada riwayat Rina. Template hadiah tidak memiliki kode publik.

1. Pengaturan cabang → Poin pelanggan: lihat simulasi nilai belanja; ubah metode dan minimum bila ingin mencoba aturan lain.
2. Kasir → tambah produk → Checkout → cari nomor Rina → **Pilih pelanggan**. Panel Hadiah & voucher menggantikan isi dialog; tombol kembali mengembalikan pembayaran.
3. Tukar hadiah nominal dengan konfirmasi, lalu Gunakan voucher. Periksa potongan, pajak, dan total sebelum menyimpan pembayaran.
4. Untuk mencoba penambahan poin, pilih Sari lalu beli Kopi Susu Regular Rp25.000. Dengan aturan awal: pajak Rp2.750, total Rp27.750, memperoleh 2 poin.
5. Pelanggan → detail: bandingkan Hadiah, Voucher dan Riwayat poin. Coba Budi untuk kondisi tidak cukup; Dimas untuk kondisi negatif. Koreksi pemilik wajib memiliki catatan.
6. Pesanan → refund transaksi berpelanggan: poin asli dibalik, dan voucher hadiah dikembalikan dengan tenggat semula. Periksa buku poin serta laporan.

## Katalog

Tersedia 5 produk beserta foto, 2 varian Kopi Susu, kategori Minuman/Makanan, dan subkategori Kopi/Teh. Unggulan dan Specialty dapat dipilih pada formulir produk. Top Selling otomatis memakai 5 produk tersedia dengan jumlah transaksi lunas terbanyak selama 30 hari kalender cabang; varian digabung dan satu produk dihitung sekali per pesanan. Kuantitas menjadi penentu urutan jika frekuensi sama. Pesanan gratis, refund, dan pembatalan dikecualikan. Kasir dan menu pelanggan memakai kategori tab serta subkategori yang sama.

## Pembayaran dan bill

Kasir menerima Tunai, Transfer, dan QRIS. Transaksi tunai meminta nominal diterima dan menghitung kembaliannya; transfer/QRIS memerlukan konfirmasi penerimaan. Pelanggan hanya dapat membayar QRIS sendiri; pembayaran tunai/transfer dilakukan di kasir.

- Pengaturan cabang → Pajak & Bill: aktif/nonaktif pajak, tarif, serta lebar kertas 58/80 mm. Tarif awal cabang baru 11%. Pesanan lama tetap memiliki pajak nol; pesanan yang sudah dibuat memakai snapshot tarifnya.
- Tab QRIS: unggah QRIS merchant sesungguhnya sebelum menerima pembayaran nyata. **Gambar QRIS fixture dan contoh bukti sengaja bertuliskan simulasi dan bukan kode pembayaran.**
- Menu pelanggan → pilih produk/varian/add-on/kemasan → kirim pesanan → tunggu diterima kasir → setujui total → bayar QRIS → unggah bukti (PNG/JPG/WebP, maksimal 3 MB dan 4096 px).
- Pesanan pelanggan menyertakan dua contoh: Menunggu verifikasi QRIS dan QRIS terverifikasi. Pada Pesanan, buka detail yang menunggu verifikasi untuk meninjau bukti; konfirmasi memerlukan shift aktif. Tolak dengan alasan untuk meminta bukti baru. Mengunggah bukti tidak membuat pesanan lunas.
- Setelah lunas, Cetak bill membuka halaman tanpa sidebar. Pilih ukuran kertas dan gunakan dialog cetak browser ke printer terpasang. Gunakan skala 100%, margin printer sesuai perangkat, serta matikan header/footer browser.
- Bill menyertakan logo/identitas cabang, item/varian/add-on/kemasan, potongan, pajak, metode, tunai/kembali, pelanggan dan poin. Nomor HP dimasking. Identitas dan salinan logo dipertahankan untuk cetak ulang. Cetak ulang tidak menambah transaksi.
- Laporan memisahkan penjualan sebelum pajak, pajak, pembayaran diterima, dan refund. Kas/shift tetap memakai uang yang benar-benar diterima/dikembalikan.

## Batas integrasi

Payment gateway belum dihubungkan ke penyedia nyata dan pilihannya dinonaktifkan sampai adapter/provider dikonfigurasi pada pengembangan berikutnya. Mode manual berfungsi penuh. Pemeriksaan bill dilakukan melalui browser/PDF 58/80 mm; printer fisik bergantung pada perangkat dan driver yang terpasang.
