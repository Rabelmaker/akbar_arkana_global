# Demo loyalitas dan checkout terbaru

Jalankan `herd php artisan db:seed --class=KasirAjaLoyaltyCheckoutSeeder`. Cabang sintetis Ruang Rasa menggunakan akun `loyalty@kasiraja.test`; kata sandi acak dicetak saat pertama dibuat dan dipertahankan pada seed berikutnya. Panduan skenario poin, voucher, pajak, QRIS serta bill: [LOYALTY_CHECKOUT_DEMO.md](LOYALTY_CHECKOUT_DEMO.md).

# Mencoba demo KasirAja

## Poin pelanggan

1. Buka **Pengaturan cabang → Poin pelanggan**, aktifkan program, pilih Tetap per transaksi atau Per kelipatan belanja, lalu simpan. Program awalnya nonaktif; nilai awal 1 poin per transaksi.
2. Di **Voucher → Tambah voucher**, pilih **Hadiah poin**. Atur biaya poin, masa berlaku, dan hadiah Nominal/Persentase/Gratis satu produk. Untuk produk bervarian, pilih varian yang tepat.
3. Saat **POS → Checkout**, masukkan nomor HP. Pilih pelanggan yang ditemukan atau tekan Daftarkan pelanggan lalu isi namanya. Nomor 08 dan +628 dikenali sebagai identitas yang sama pada cabang tersebut.
4. Pembayaran lunas menambahkan poin sesuai aturan pesanan. Di panel pelanggan → Hadiah, pilih Tukar, konfirmasi biaya poin, lalu gunakan voucher dari tab Voucher. Membatalkan checkout tidak menghapus voucher yang sudah diterbitkan.
5. Lihat ledger dan voucher melalui **Pelanggan → Detail poin pelanggan**. Pemilik dapat melakukan Koreksi poin dengan catatan atau membatalkan voucher tersedia yang belum kedaluwarsa. Filter Dihapus menyediakan pemulihan pelanggan; akun poin tetap dipertahankan.

Contoh rumus: 2 poin per Rp10.000 pada total setelah potongan Rp25.000 menghasilkan 4 poin, tanpa sisa Rp5.000 dibawa ke transaksi berikutnya. Hadiah gratis memotong satu unit produk/varian; add-on dan kemasan Exclude tetap dibayar. Transaksi dengan total nol tidak menghasilkan poin.

Poin/voucher hanya berlaku di cabang asal. Refund membalik poin asli; jika poin sudah ditukar, poin dapat negatif dan hadiah ditahan sampai dipulihkan. Voucher pada pesanan batal/refund dikembalikan dengan tenggat yang sama. Tidak ada pemberian poin retroaktif untuk transaksi lama, login pelanggan, OTP, atau pengiriman WhatsApp otomatis.

## Promosi dan logo toko

Di Diskon/Voucher, pilih **Berlaku untuk → Semua produk** atau **Produk tertentu**, lalu pilih produk dari katalog. Minimum pembelian dan potongan hanya dihitung dari item yang memenuhi cakupan. Cakupan lama tetap tercatat pada pesanan setelah promosi diubah/dihapus.

Aksi ikon hapus tersedia pada Diskon, Voucher, Menu pelanggan dan Pelanggan. Data dihapus dari daftar aktif; riwayat tetap tersimpan. Menghapus menu juga menonaktifkan token/QR-nya.

Di **Pengaturan cabang → Informasi cabang → Logo toko**, tarik gambar ke dropzone dan tekan **Simpan logo**. Logo tampil pada ringkasan pembayaran POS dan disediakan sebagai identitas untuk pengembangan cetak bill.

## Empat jenis produk dan stok

Jenis produk sekarang **Ritel, Berbasis resep, Jasa, Bundel**. Nonstok dihapus; produk lama dialihkan ke Ritel. Halaman Resep dan pilihan produknya hanya menampilkan Berbasis resep.

Untuk Ritel/Jasa/Bundel, isi **Stok awal** saat membuat produk, atau **Stok awal varian** jika memakai varian. Setelah disimpan, buka daftar **Produk → ikon tumpukan stok pada kolom aksi** → ikon kelola SKU untuk mencatat stok masuk/keluar dan melihat riwayat. Di dialog tersebut, isi **Stok minimal → Simpan batas** untuk menentukan peringatan. Stok awal pada produk baru berada di samping Jenis produk. Untuk bahan dan alat/kemasan, Stok minimal tersedia pada form tambah/ubah. Saldo pada atau di bawah batas muncul di daftar dan kartu **Peringatan stok** pada dasbor; aset pakai ulang dikecualikan. Setiap cabang dan SKU varian memiliki saldo sendiri. Harga/kemasan yang mengikuti default tidak menyatukan saldo varian. Produk berbasis resep tetap mengurangi bahan baku per porsi.

Contoh yang siap dicoba di masing-masing cabang demo: Air Mineral Botol 100 unit, Paket Sarapan 30 unit, Jasa Giling Kopi 20 unit, Air Putih Dine-in 200 unit. Checkout mengurangi unit; refund mengembalikan snapshot aslinya. Menjalankan ulang seeder tidak mengisi ulang stok terpakai. Jenis berbasis resep atau penggunaan varian tidak dapat diubah setelah memiliki mutasi stok; buat produk baru jika perlu mengubah model stok tersebut.

## 50 produk kafe bergambar

Seeder **sudah dijalankan lokal**. Buka POS/Produk pada akun demo operasional di Demo Cabang, atau akun demo yang terikat Demo Pusat. Katalog berisi 50 produk dengan SKU `CF50-…`; sembilan produk generik lama sudah dikeluarkan dari katalog. Nama bahan, kategori, alat/kemasan dan add-on memakai nama langsung tanpa awalan Kafe. Akun demo operasional: `demo.operasional@kasiraja.test`, password awal `DemoKasirAja2026!` (password yang sudah diganti tidak direset).

Daftar produk memiliki filter **Varian produk → Dengan varian** untuk menemukan 18 produk bervarian (72 varian tersimpan). Cold Brew dan Kopi Tubruk juga sudah memiliki pilihan Reguler/Small/Large. Kartu kasir yang bertanda **Pilih varian** meminta pilihan ukuran sebelum masuk keranjang.

Pagination seluruh daftar dimulai dari **10 baris**. Ubah **Baris per halaman** menjadi 25, 50, atau 100 sesuai kebutuhan. Filter berjalan otomatis setelah jeda ketik singkat; tidak perlu tombol Cari. Mengubah filter atau ukuran halaman mengembalikan daftar ke halaman pertama.

Untuk instalasi lokal lain, jalankan `herd php artisan db:seed --class=KasirAjaCafeSeeder`. Seluruh gambar sudah dibundel; seeder tidak memerlukan internet. Hanya lingkungan local/testing dan tenant demo yang diizinkan. Menjalankan ulang tidak mengisi ulang stok yang terpakai atau menimpa harga/foto produk yang sudah ada.

| Coba | Contoh |
| --- | --- |
| Resep delapan bahan per porsi | Nasi Goreng Kampung: nasi 200 g, telur 1 pcs, ayam 50 g, bawang merah 10 g, bawang putih 5 g, minyak 10 ml, garam 2 g, kecap 15 ml |
| Varian mewarisi harga/kemasan | Americano Reguler, Atur khusus mati |
| Varian khusus dan nonaktif | Small/Large, Atur khusus aktif; Extra Large nonaktif |
| Include/Exclude | Kopi Susu Gula Aren dengan Cup M sudah termasuk; Americano dengan Cup M menambah Rp2.000 |
| Aset dine-in | Gelas kaca dan piring keramik; tidak mengurangi stok habis pakai |
| Add-on bahan/alat | Extra shot, susu oat tambahan, telur, keju, alat makan, hand glove, sedotan, paper bag |
| Pilihan wajib dan opsional | Tambahan manis/sambal memilih satu; pelengkap dan perlengkapan opsional |
| Persediaan sedikit/habis | Cinnamon roll lima buah; cheesecake nol, perlu penerimaan stok sebelum checkout |
| Produk belum dijual | Red Velvet Latte nonaktif |
| Harga desimal | Espresso Rp18.000,50 |
| Tipe lain | Air Mineral Botol (ritel), Paket Sarapan (bundel dengan stok sendiri), Jasa Giling Kopi (jasa), Air Putih Dine-in (ritel gratis dengan stok sendiri) |

Resep memakai takaran per produk/per porsi yang sama untuk seluruh varian; varian saat ini mengatur harga dan kemasan. Foto merupakan ilustrasi sumber Commons, bukan foto sajian asli cabang. [Atribusi dan lisensi 50 gambar](http://kasiraja2.test/demo-image-credits.html) tersedia per menu.

## Form produk dan harga kemasan terbaru

Isi harga pokok dan harga jual per unit di **Alat dan kemasan**. Di produk, tab **Informasi & Harga** memuat informasi, harga default, pilihan kemasan dan varian. Pilih kemasan lalu aktifkan **Include harga kemasan** bila harga produk sudah mencakupnya; matikan untuk menambahkan harga jual master kemasan saat checkout.

Aktifkan **Gunakan varian** untuk membuka daftar varian. Harga dan kemasan varian mengikuti default produk dalam keadaan disabled. Centang **Atur khusus** pada varian yang memerlukan pengaturan berbeda. Pada Add-on, pilih jenis komponen **Alat / kemasan tambahan** untuk mencatat pemakaian seperti alat makan atau hand glove; bahan baku juga tetap tersedia.

Konfigurasi harga total kemasan lama tetap berlaku sampai produk disimpan lewat editor terbaru. Pesanan lama tidak berubah. Bukti alur terbaru memakai fixture sintetis terpisah yang dibersihkan setelah pengujian, bukan perubahan pada transaksi demo pengguna.

## Ruang Super Admin

Masuk di [halaman login](http://kasiraja2.test/login) dengan `demo.platform@kasiraja.test`, password awal `DemoPlatform2026!`. Seeder sudah dijalankan di lokal; bila password pernah diganti, password lama tidak ditimpa.

Halaman `/platform` membuka langganan tenant. Coba paket dan audit melalui sidebar. Aktivasi/perpanjangan langsung mengubah masa aktif tenant; gunakan tenant demo untuk mencoba pembayaran sintetis. Akun Super Admin dapat melihat seluruh tenant.

[Manajemen cabang](http://kasiraja2.test/platform/branches) menampilkan Demo Pusat dan Demo Cabang. Gunakan **Kelola admin** untuk melihat anggota dan undangan admin cabang. Cabang demo yang masih memiliki shift/pesanan menunggu tidak dapat diarsipkan sampai operasionalnya diselesaikan. Penugasan admin tidak mengubah password atau hak Super Admin. Undangan disalin dan dibagikan manual, bukan dikirim otomatis melalui email.

[Referral](http://kasiraja2.test/platform/referrals) menyediakan kode contoh **DEMOAJAK** (tarif awal 10%). Aktifkan **Sertakan data demo**, lalu **Cari** untuk menampilkannya. Kode demo hanya menerima akun demo, sehingga tidak dapat dipakai pada onboarding akun produksi. Seeder tidak mengganti tarif atau membuka kembali kode yang sudah Anda arsipkan. Komisi hanya terbentuk setelah tenant yang dirujuk melakukan pembayaran langganan pertama yang positif; pembayaran komisi dicatat manual dan tidak mengirim uang.

Perintah seeder terpisah: `herd php artisan db:seed --class=KasirAjaPlatformDemoSeeder`. Seeder hanya untuk local/testing dan tidak mengubah akun yang sudah menggunakan email tersebut menjadi Super Admin.

Menu [Cashflow platform](http://kasiraja2.test/platform/cashflow) menyediakan contoh modal Rp250.000 dan hosting Rp100.000. Aktifkan **Sertakan data demo**, lalu **Terapkan filter**. Contoh dibuat pada tanggal pertama seeder dijalankan (lokal ini: 1 Desember 2026); seeder ulang mempertahankan tanggal, nominal dan pembatalan/koreksi yang sudah dilakukan. Catatan baru dari akun demo juga dipisahkan dari laporan utama. Pemasukan langganan muncul otomatis bila pembayaran diverifikasi untuk tenant pada tanggal tersebut.

Untuk mencoba koreksi, buka [Riwayat dan audit](http://kasiraja2.test/platform/history), pilih pembayaran sintetis terakhir, lalu **Koreksi / refund**. Pratinjau menunjukkan nominal penuh dan langganan yang dipulihkan. Catat referensi refund dan alasan, lalu konfirmasi. Aplikasi hanya mencatat pengembalian manual; tidak mengirim uang. Pembayaran asli tetap terlihat dengan penanda Sudah dibalik. Komisi yang sudah dibayar menahan refund sampai alur pemulihan komisi selesai.

## Operasional cabang

Data demo sudah dimasukkan ke database lokal melalui Laravel Herd.

Menu publik Demo Pusat dapat langsung dilihat melalui [tautan demo pelanggan](http://kasiraja2.test/menu/97fa9c9c48090c7b4900adec13d37d1a9bd8804f52c7c24f5f593514cdb21303). Tautan ini berhenti bekerja jika Anda mencabutnya melalui UI; seeder tidak membuka kembali tautan yang sudah dicabut.

1. Buka [halaman login](http://kasiraja2.test/login).
2. Gunakan email `demo.operasional@kasiraja.test` dan kata sandi awal `DemoKasirAja2026!`.
3. Periksa nama **Cabang aktif** di header. Akun sekarang terikat ke satu cabang dan tidak dapat berpindah melalui header. Penetapan akun lama mengikuti sesi sah pertama atau cabang pertama menurut nama/id.
4. Buka **Kasir**, **Dasbor**, **Pesanan pelanggan**, atau **Menu pelanggan**.

Akun ini merupakan fixture lokal, bukan akun produksi. Jika kata sandinya sudah Anda ubah, seeder mempertahankan kata sandi tersebut.

## Pengaturan cabang

Buka [Pengaturan cabang](http://kasiraja2.test/merchant/settings). Gunakan tab **Informasi cabang** dan **Kontak cabang**, lalu **Simpan pengaturan**. Provinsi, kota/kabupaten dan kecamatan dipilih bertingkat dari database lokal; daftar dapat dicari dengan mengetik. Mengganti provinsi/kota mengosongkan pilihan turunannya. Tab **Rekening pembayaran** menampilkan kartu rekening. Klik **Tambah rekening** atau **Ubah rekening** untuk membuka modal nama bank, nomor rekening, dan nama pemilik. **Simpan rekening** menyimpan rekening tanpa ikut menyimpan draf profil di tab lain.

Pada tab **QR pembayaran statis**, tarik gambar ke dropzone atau klik **Pilih gambar**. Periksa pratinjau lalu klik **Simpan QR**. Gunakan PNG/JPG/WebP maksimal 3 MB (128–4096 piksel). Unggah gambar lain untuk mengganti, atau **Hapus QR** dengan konfirmasi inline. Gambar tetap privat bagi pengelola cabang. Header menunjukkan efek bayangan ketika halaman digulir; nama cabang tetap hanya informasi, tanpa pemilih cabang.

## Isi contoh

- Dua cabang, masing-masing enam meja serta tiga pelanggan sintetis.
- Sembilan produk bersama dalam kategori kopi, non-kopi, dan makanan; contoh varian Besar serta add-on Extra shot/Susu oat.
- Bahan dan kemasan dengan saldo awal, komponen resep, serta mutasi pemakaian dari contoh penjualan.
- Diskon 10% dan voucher `DEMO10` dengan minimum pembelian Rp25.000, maksimum potongan Rp10.000, serta kuota 100.
- Tujuh pembayaran historis per cabang, shift riwayat yang ditutup, dan shift **Demo Pagi** untuk akun demo jika belum pernah dibuat/ditutup.
- Satu catatan belanja operasional Rp15.000 per cabang dan contoh permintaan QR **Nadia Demo** yang menunggu konfirmasi.
- Tautan **Demo Menu Umum** dan **Demo QR Meja 01** pada halaman Menu pelanggan. Klik **Lihat QR dan tautan**, lalu **Buka menu** untuk mencoba sebagai pelanggan.

## Alur pesanan QR

Pelanggan memilih varian/add-on dan jumlah, lalu mengirim nama pemesan dan catatan. Simpan tautan **Lihat status pesanan** yang muncul setelah pengiriman.

Di akun kasir, buka **Pesanan pelanggan** dan pilih **Lihat permintaan**. Gunakan **Terima pesanan** setelah mengonfirmasi ketersediaan/harga, atau tolak dengan alasan. Penerimaan memerlukan shift aktif dan memotong stok dalam satu transaksi; pembayaran belum tercatat pada tahap ini.

Lanjutkan ke **Pesanan** untuk menerima pembayaran serta mengubah status antrean, disiapkan, siap, dan selesai. Halaman status pelanggan membaca pembayaran serta status pesanan tersebut. Tautan status tetap dapat dibaca walaupun tautan menu lama dicabut.

Permintaan QR tidak memakai diskon/voucher saat ini; pelanggan yang ingin promosi memesan langsung melalui kasir POS. Belum ada pembayaran online, refund parsial, atau AI Waiter pada alur ini.

## Menjalankan seeder kembali

```powershell
herd php artisan migrate --force
herd php artisan db:seed
```

Seeder operasional juga dapat dipanggil langsung:

```powershell
herd php artisan db:seed --class=KasirAjaOperationalSeeder
```

Seeder hanya berjalan pada lingkungan local/testing. Ia tidak menghapus tabel, menggandakan contoh transaksi, mereset stok terpakai, mereset password yang sudah ada, atau membuka kembali shift/tautan yang sudah ditutup/dicabut. Perpanjangan masa trial hanya berlaku untuk tenant sintetis KasirAja Demo yang sudah terverifikasi. Data dengan SKU `DEMO-...` dipertahankan pada pemanggilan berikutnya.

Jika data demo sudah Anda ubah atau arsipkan sehingga resep/produk tidak dapat dipakai, seeder dapat menolak penambahan fixture baru. Pulihkan data demo melalui UI bila ingin mencoba alur tersebut kembali; jangan memakai `migrate:fresh` pada database berisi data yang ingin dipertahankan.

Screenshot dataset ada di `docs/screenshots/demo` dan pengujian alur QR ada di `docs/screenshots/cash-desk`.

## Profil Saya dan notifikasi

Klik avatar di header untuk melihat nama/email, Profil Saya, Keamanan Akun dan Keluar. Halaman Profil Saya menyimpan nama/email; perubahan nama juga tampil pada dropdown. Profil dan pengaturan cabang memakai SweetAlert untuk sukses, kegagalan dan konfirmasi hapus. Klik OK untuk menutup pesan. Akun pemilik bisnis tetap tidak dapat dihapus; server memberi pesan kegagalan tanpa menghapus data.

Referensi wilayah sudah dimasukkan ke database lokal. Untuk instalasi baru gunakan `herd php artisan db:seed --class=AdministrativeRegionSeeder` setelah migrasi. Tidak diperlukan koneksi ke layanan wilayah ketika mengisi alamat.

## Kategori dan subkategori

Buka [Kategori](http://kasiraja2.test/categories) untuk menambah nama kategori. Buka [Subkategori](http://kasiraja2.test/subcategories) untuk memilih kategori utama dan mengisi nama. Form tidak memuat kode, urutan, terjemahan manual atau arsip. Aksi Edit/Hapus tersedia pada tabel desktop dan accordion mobile.

Hapus memakai konfirmasi SweetAlert. Kategori yang masih memiliki subkategori atau dipakai produk tidak dapat dihapus; pindahkan relasinya terlebih dahulu. Terjemahan AI belum aktif, dan bahasa Inggris memakai terjemahan tersimpan yang masih valid atau nama asli sebagai fallback.

## Mencoba bahan baku, resep dan kemasan

1. Buka **Bahan baku**, tambahkan bahan dan pilih satuan melalui pencarian. Isi stok lewat **Mutasi stok** beserta Catatan. Takaran resep memakai satuan bahan tersebut; misalnya nasi dalam gram, telur dalam butir, minyak dalam ml.
2. Buka **Resep → Tambah resep**. Pilih produk, tambahkan seluruh bahan dan pemakaian satu porsi. Contoh: nasi 200 g, telur 1 butir, minyak 15 ml. Produk resep harus memiliki bahan sebelum dijual.
3. Buka **Kemasan**. Pilih ukuran/bentuk dan produk yang menggunakannya. Untuk Bowl/Box/cup sekali pakai, pilih jenis stok lalu catat stok masuk. Untuk gelas/piring cafe pilih **Aset / wadah pakai ulang**; jenis ini tidak memiliki mutasi persediaan.
4. Buka shift, lalu tambahkan produk di **Kasir**. Pilih kemasan/wadah sebelum memasukkan ke keranjang. Dua porsi contoh mengurangi nasi 400 g, telur 2 butir, minyak 30 ml dan dua kemasan habis pakai. Wadah aset tidak dikurangi. Pilihan tersimpan pada struk/detail pesanan.

Hapus tersedia untuk bahan/kemasan yang belum memiliki stok atau riwayat terkait. Data yang masih dirujuk dilindungi dengan pesan penolakan agar riwayat stok dan transaksi tetap dapat ditelusuri. Data demo lama dapat diedit untuk menambahkan pilihan ukuran dan wadah aset sesuai kebutuhan.

## Produk lengkap dan harga alat/kemasan

- Di **Tambah produk**, isi informasi/harga/kategori, unggah foto lewat dropzone, tambahkan varian dan pilih grup add-on sebelum menekan Simpan produk. Form tambah/edit menyediakan bagian yang sama. Galeri maksimal delapan foto; foto diunggah setelah produk berhasil disimpan.
- Pada **Alat dan kemasan produk**, pilih wadah dan pemakaian per item. Harga pilihan adalah harga jual akhir sebelum add-on, bukan biaya tambahan kemasan. Contoh: cup M Rp22.000. Pada varian Besar, pilihan cup L bisa Rp30.000. Harga kosong mengikuti harga produk/varian. Tanpa pilihan khusus varian, pilihan produk digunakan.
- Di **Add-on**, setiap opsi memiliki satuan dan beberapa baris pemakaian stok. Contoh Extra susu Rp2.000 per porsi memakai susu 30 ml, satu sedotan dan satu sarung tangan. Dua produk dengan add-on itu memakai susu 60 ml dan masing-masing dua alat. Pemakaian ini digabung dengan resep dan kemasan yang dipilih di kasir.
- Harga per item langsung ditampilkan saat kasir memilih varian, alat/kemasan dan add-on. Contoh varian dengan cup L Rp30.000 + Extra susu Rp2.000 menjadi Rp32.000. Harga dan ketersediaan divalidasi ulang oleh server; stok kurang menggagalkan checkout tanpa mutasi sebagian.
- Pengaturan harga cabang terpisah tidak lagi tampil. Saat menyimpan form produk lengkap, harga/status utama berlaku pada cabang aktif dan override lama produk tersebut dilepas. Cabang lain tetap mempertahankan pengaturannya. Add-on lama perlu diisi komponen stoknya sebelum dapat mengurangi bahan/alat secara otomatis.

## Form produk tiga tab dan penghapusan katalog

- **Informasi** berisi identitas, pengelompokan, status dan foto. Buka Detail tambahan untuk SKU/barcode. **Varian & Harga** memuat harga default dan switch Gunakan varian. **Add-on** memilih grup yang ditawarkan. Satu tombol Simpan produk menyimpan seluruh data produk dari ketiga tab.
- Aktifkan Gunakan varian bila ukuran/pilihan wajib ditentukan. Tambahkan varian dan pilihan kemasannya. Saat switch mati, varian tetap tersimpan tetapi tidak ditawarkan di kasir/menu pelanggan; aktifkan kembali untuk memakainya. Saat aktif harus ada minimal satu varian aktif dan kasir wajib memilih varian. Untuk konfigurasi bersama, buka Atur kemasan default bersama.
- Harga pokok total dan harga jual total pada pilihan kemasan mencakup produk beserta kemasan. Nilai kosong mengikuti default varian/produk; harga pokok belum diketahui tetap kosong. Harga jual add-on ditambahkan setelah harga pilihan tersebut. HPP tersimpan internal untuk transaksi baru; aplikasi tidak menghitung ulang HPP transaksi lama atau menambahkan laporan laba pada perubahan ini.
- Angka Indonesia memakai contoh `1.234.567,89`; bahasa Inggris memakai `1,234,567.89`. Input uang mendukung dua desimal dan takaran persediaan empat desimal. Database/API tetap menyimpan angka tanpa pemisah ribuan. SKU, barcode, rekening, telepon, kode pos dan tanggal tidak ikut diformat.
- Tombol **Hapus produk**, **Hapus grup** dan **Hapus opsi** mengeluarkan data dari katalog tanpa menghilangkan transaksi lama. Penghapusan opsi yang melanggar minimum grup ditolak; simpan minimum yang sesuai dahulu. Produk terhapus membebaskan kuota, tetapi SKU/barcode lamanya tetap dicadangkan. Nama grup/opsi dapat dipakai kembali. Riwayat dan refund tetap tersedia setelah penghapusan.
