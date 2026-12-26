# Progres

**Prioritas aktif: perbaikan fitur pengguna sesuai arahan terbaru. Urutan fase dan persentase tidak dipakai untuk menentukan pekerjaan berikutnya. Fokus saat ini: penyempurnaan loyalitas, katalog, QRIS, pajak dan bill thermal.** Catatan di bawah tetap dipertahankan sebagai riwayat.

## Katalog, checkout pelanggan langsung dan penyegaran loyalitas — 3 Desember 2026

- Selesai: katalog POS/pelanggan memakai 12 produk per halaman dengan pilihan 12/24/36/48 agar halaman reguler selaras grid 2/3 kolom. Sisa produk pada halaman terakhir tetap ditampilkan tanpa duplikasi. Ukuran lama API tetap didukung. Filter anggaran per item dan teks penjelas dihapus dari pelanggan.
- Sidebar ringkas menampilkan simbol logo saja dari aset merek yang sama, untuk kedua tema; tombol logo memperluas sidebar. Header admin/publik/pelacakan memiliki fullscreen berbasis browser. Header ponsel dirapikan menjadi baris logo/kontrol dan baris akun/riwayat.
- Periksa pesanan & checkout membuka modal berisi identitas, meja, catatan/voucher dan ringkasan yang dikonfirmasi server. Setelah konfirmasi, wizard langsung memuat QRIS serta dropzone. Tidak perlu membuka tautan panjang atau tombol persetujuan nominal tambahan. Pembagian nominal/item tetap tersedia, dengan QRIS dan unggah bukti langsung di setiap bagian. Kesalahan memuat QRIS tampil inline dengan tombol coba lagi.
- Riwayat tersedia pada header menu/pelacakan: akun memuat pesanan miliknya dari server, tamu memuat tautan aman yang disimpan per cabang pada perangkat tersebut. Status aktif didahulukan dan tombol Lanjutkan pesanan membuka wizard. Satu meja dapat memiliki beberapa pesanan belum selesai. Riwayat dari format penyimpanan menu lama tetap dibaca.
- Add-on POS dan pelanggan menonaktifkan opsi yang belum dipilih setelah maksimum tercapai. Opsi terpilih tetap dapat dilepas untuk mengganti pilihan; validasi server dipertahankan.
- Penukaran/koreksi wallet memperbarui saldo baris pelanggan di belakang modal melalui hasil server. Akun pelanggan memuat ulang saldo/voucher saat dibuka atau kembali ke tab, dan setelah penukaran. Program nonaktif menampilkan alasan eksplisit alih-alih kartu hadiah dengan tombol yang tampak rusak.
- Penyebab pembayaran/checkout lanjutan terhambat ditemukan pada throttle publik baru yang berbagi penghitung antartindakan. Prefix limiter kini dipisah untuk quote, status, checkout, register/login, QRIS begin/proof, penukaran dan aktivasi PIN; alur QRIS lama dan lookup juga terpisah. Batas tetap dipertahankan. Tes regresi memanggil quote/status 15 kali lalu memastikan checkout berikutnya berhasil.
- Kondisi data lokal terverifikasi secara baca: Demo Cabang belum memiliki gambar QRIS dan program poin nonaktif. Konfigurasi tersebut tidak diubah otomatis. Modal memberi keterangan QRIS belum tersedia sebelum membuat pesanan berbayar; pengujian positif memakai fixture Ruang Rasa dengan QR simulasi.
- Bukti backend: `herd php artisan test` 181 tes, 179 lulus, 2 skip, 2.832 assertions. Mencakup penukaran publik dengan poin cukup/idempotensi/saldo segar, program nonaktif, QRIS yang belum disiapkan lalu diunggah, ukuran halaman 12, serta limiter independen. Pint dijalankan pada PHP terkait.
- Browser Herd/Vite lulus untuk kedua tema pada 390/768/1440 px: simbol sidebar, fullscreen masuk/keluar, katalog tanpa budget, batas add-on, penukaran publik dan kasir dengan refresh saldo, modal checkout, QRIS otomatis dan unggah bukti, serta dua pesanan tamu aktif yang dibuka kembali dari riwayat. Tidak ada pageerror atau overflow horizontal pada viewport yang diuji. Fixture add-on sementara dibersihkan. Bukti: `tests/browser/customer-checkout.mjs`, `docs/screenshots/customer-checkout/`.
- Build akhir dan TypeScript lulus; chunk utama 498,61 kB. Kontrol header dan simbol sidebar dimuat sebagai komponen terpisah agar bundle awal tetap ringan.
- Blocker kode: tidak ada. Pembayaran riil Demo Cabang memerlukan pemilik mengunggah QRIS yang benar; penukaran hadiah memerlukan program poin diaktifkan oleh pemilik. Tidak ada gateway pembayaran atau OTP baru.

## Perapian kasir, laporan dan QR meja — 3 Desember 2026

- Selesai: jarak informasi nomor belum terdaftar dan form nama pelanggan diperbaiki. Identitas pelanggan tetap terlihat saat dipilih; saldo poin dan tombol hadiah hanya muncul ketika program aktif. Receipt kasir serta bill HTML pelanggan menyembunyikan poin berdasarkan status program cabang saat dibuka; ledger historis dipertahankan.
- Rincian pembayaran/split hanya ditampilkan untuk pesanan mandiri atau transaksi yang memakai pembagian. Transaksi biasa memakai alur penerimaan pembayaran normal. Receipt POS menampilkan pengaturan split hanya jika kasir memilihnya saat checkout.
- Status memakai warna konsisten: menunggu bayar amber, verifikasi ungu, antrean biru, disiapkan oranye, siap teal, selesai hijau, dibatalkan merah. Berlaku pada tabel/detail/mobile dan pelacakan pelanggan, termasuk pelacakan lama.
- Laporan diringkas menjadi empat kartu: Penjualan total, Pengembalian, Penjualan bersih, Transaksi lunas.
- Pengelolaan meja kini satu halaman kartu QR, kapasitas, ubah, hapus, lihat/unduh QR dan QR universal. Simpan meja membuat QR dalam transaksi database yang sama; meja lama dilengkapi otomatis saat halaman dibuka, dengan penggunaan ulang tautan aktif tanpa duplikasi. Tidak perlu mengisi publikasi menu lagi. Hapus menyembunyikan meja aktif dan mencabut semua tautan QR meja; riwayat tetap tersimpan. Meja dengan pesanan aktif harus diselesaikan/dibatalkan sebelum dihapus.
- Diperbaiki konteks sesi untuk permintaan API staf dari helper bersama (referer hanya pada origin yang sama), sehingga provisioning QR dan tindakan pembayaran tidak mendapat respons Unauthenticated ketika sesi staf masih aktif.
- Verifikasi: `herd php artisan test` 177 tes, 175 lulus, 2 skip, 2.741 assertions. Pengujian baru mencakup QR otomatis/idempotensi provisioning, penghapusan/revokasi/isolasi cabang serta poin tersembunyi pada bill saat program dinonaktifkan. `npm run check` dan `npm run build` lulus (chunk utama 499,87 kB). Browser Herd/Vite: 18 screenshot kedua tema pada 390/768/1440, QR otomatis dan hapus, serta pemeriksaan warna status dan transaksi biasa tanpa split. Tidak ada pageerror maupun overflow horizontal pada viewport yang diperiksa. Bukti: `docs/screenshots/checkout-polish/`, `tests/browser/checkout-polish.mjs`, `tests/browser/order-status-polish.mjs`.
- Blocker: tidak ada untuk lingkup perubahan ini. Tidak membutuhkan migrasi atau reset data.

## Checkout mandiri, akun PIN, split bill dan perapian tampilan — 3 Desember 2026

- Selesai: checkout pelanggan langsung dengan ringkasan server; login/daftar nomor HP + PIN; aktivasi/reset PIN sekali pakai 15 menit melalui kasir; voucher pelanggan; QRIS privat per bagian; unggah bukti dan verifikasi/penolakan kasir; wizard pelacakan dan pemesanan tambahan pada meja sama.
- Split nominal/item tersedia di pelanggan dan kasir. QRIS wajib untuk pelanggan; kasir mendukung tunai/transfer/QRIS campuran. Seluruh bagian wajib lunas sebelum diproses. Poin satu kali untuk pemilik pesanan, stok dicadangkan 15 menit sebelum bukti lalu dipertahankan selama verifikasi. Idempotensi, penguncian merchant/order, refund dan mutasi stok memakai transaksi database.
- Meja & menu pelanggan digabung dengan QR universal default. Pemilihan meja menggunakan autocomplete data cabang. Produk ponsel dua kolom; gap divider/pagination ditambah; program poin mati menonaktifkan isian dan meredupkan teks; biaya poin tersedia saat create/edit voucher. Nama shift sintetis Simulasi loyalitas diganti Shift pagi.
- Laporan/CSV sekarang menampilkan total penjualan tanpa rincian pajak. Pajak checkout/bill tetap opsional. Penerimaan dan refund split memakai uang aktual tanpa penggandaan; metode campuran dialokasikan ke metode tiap bagian. Bill thermal menyertakan rincian pembayar dan kembalian tunai.
- Migrasi MySQL lokal sudah diterapkan, termasuk pelebaran status fulfillment. Seeder `KasirAjaSelfServiceSeeder` sudah dijalankan; seeder ulangan mempertahankan data dan kata sandi. Menyediakan dua skenario QRIS verifikasi dan tiga bagian pembayaran sintetis.
- Bukti: `herd php artisan test` lulus 172 dari 174 tes (2 skip), 2.700 assertions; tes seeder tambahan lulus 1 tes/7 assertions. `npm run check` dan `npm run build` lulus; chunk utama 499,51 kB. Pint dijalankan pada file PHP terkait.
- Browser Chrome lewat Herd/Vite lulus: 24 tangkapan layar kedua tema pada 390/768/1440 px, ditambah review mobile, unggah bukti, konfirmasi kasir, pelacakan lunas dan detail pembayaran. Tidak ada pageerror atau komponen tak ditemukan; tidak ada overflow horizontal pada viewport yang diperiksa. Bukti di `docs/screenshots/self-service/`.
- Batas verifikasi: cetak fisik thermal belum dilakukan karena perangkat tidak dihubungkan. QRIS masih manual, tanpa gateway/OTP. Scheduler reservasi harus dijalankan pada server. Transaksi/token lama tetap dilayani. Panduan penggunaan dan seeder: `docs/SELF_SERVICE_CHECKOUT.md`.

## Loyalitas, katalog bertab, QRIS, pajak dan bill thermal — 2 Desember 2026

- Wallet pelanggan dirapikan menjadi identitas/nomor/poin dan tiga tab Hadiah, Voucher, Riwayat poin. Hadiah/voucher memakai kartu; ledger memakai tabel desktop dan accordion ponsel dengan pagination default 10. Pengaturan poin memiliki simulasi langsung, label metode yang jelas, dan switch sejajar judul. Checkout memakai ringkasan/pelanggan dan pembayaran; panel hadiah menggantikan isi dialog dengan tombol kembali.
- Produk memiliki tag manual Unggulan/Specialty. Top Selling otomatis untuk lima produk aktif/tersedia dengan transaksi lunas positif terbanyak pada 30 hari kalender zona cabang. Produk dihitung sekali per pesanan; varian digabung, tie-break kuantitas lalu ID. Refund/pembatalan/gratis/data di luar periode dikecualikan. Cache hanya dalam request agar pembayaran/refund langsung terlihat pada request berikutnya.
- Kasir dan menu publik memakai tab Semua produk/kategori utama, lalu select subkategori yang sesuai. Filter realtime dan pagination tetap berlaku. Metadata kategori tidak ikut berubah saat mengetik pencarian. Server memvalidasi tenant dan relasi induk subkategori. Publik juga dapat memilih kemasan sesuai produk/varian.
- Pengaturan Pajak & Bill menyediakan pajak aktif/nonaktif, tarif awal 11%, lebar kertas 58/80 mm dan mode QRIS. Pajak ditambahkan setelah potongan dengan pembulatan half-up dalam minor-unit. Poin/minimum poin memakai belanja setelah potongan tanpa pajak. Tarif/nominal dan identitas bill dibekukan saat pesanan dibuat; transaksi lama memiliki pajak nol. Laporan/CSV memisahkan penjualan, pajak, penerimaan dan refund; shift/cashflow memakai total uang sebenarnya.
- Pembayaran kasir Tunai/Transfer/QRIS berfungsi. Pelanggan mengirim permintaan, kasir menerima/mengecek stok dan total, pelanggan menyetujui total dan menampilkan QRIS, lalu mengunggah bukti melalui dropzone. Bukti tidak otomatis melunasi pesanan. Kasir meninjau bukti pada detail Pesanan; persetujuan memakai alur pembayaran yang sama, penolakan wajib alasan dan dapat diunggah ulang. Bukti dan salinan QR disimpan privat. Akses publik hanya dengan token pesanan; staf tetap mengikuti cabang terverifikasi dan izin pos.use.
- QRIS memakai transaksi/lock order+cabang serta kunci idempotensi penerbitan, unggahan dan keputusan verifikasi. Keputusan dengan kunci yang sama tetapi isi berbeda ditolak. Perubahan QRIS cabang tidak mengganti tujuan QR yang sudah disetujui pada payment attempt. UI memakai istilah QRIS, bukan QR statis.
- Bill tersedia setelah pembayaran lunas dari POS/Pesanan/status publik. Halaman khusus tanpa navigasi mendukung cetak browser ke printer terpasang, 58/80 mm, logo/kontak/alamat, kasir, item/varian/add-on/kemasan, potongan/pajak/metode, tunai/kembali dan poin. Telepon pelanggan dimasking; identitas serta salinan logo disimpan agar cetak ulang tidak mengikuti penggantian logo cabang. Cetak ulang tidak membuat stok/uang/poin baru.
- `KasirAjaLoyaltyCheckoutSeeder` membuat tenant/cabang sintetis terpisah Ruang Rasa; akun `loyalty@kasiraja.test` memakai kata sandi acak yang hanya dicetak saat pertama dibuat. Ada Rina/Budi/Sari/Dimas, kondisi poin cukup/tidak cukup/nol/negatif, hadiah nominal/persentase/varian gratis, seluruh status voucher, transaksi tiga metode, refund, bukti QRIS menunggu/sudah terverifikasi, lima foto produk dan dua varian. Seed ulang mempertahankan transaksi, stok, poin, kredensial serta edit pemilik. Panduan: `docs/LOYALTY_CHECKOUT_DEMO.md`.

### Pengujian Laravel

`herd php artisan test`: **163 lulus, 2 dilewati, 2.552 asersi** (165 tes). Sepuluh tes baru mencakup pajak sesudah promosi/pembulatan dan perubahan tarif saat menu sudah terbuka, poin tanpa pajak, snapshot pending dan logo, masking/escaping bill, rekonsiliasi laporan/refund, kategori, frekuensi Top Selling vs unit/baris duplikat/periode, transaksi nol, token/cabang/peran, bukti QRIS/reject/retry/keputusan idempoten, dan seed ulang. Migrasi lokal diterapkan; Pint lulus pada berkas yang diubah.

### TypeScript dan build

`npm run check` lulus. `npm run build` lulus; bundle utama 498,76 kB (gzip 156,58 kB), tanpa peringatan chunk besar.

### Browser dan gerbang visual

`tests/browser/checkout-experience.mjs` lulus melalui Chrome/Herd/Vite untuk kedua tema pada 390/768/1440 px: pengaturan poin/pajak, hadiah/ledger, katalog tab, checkout/member/hadiah, dan menu publik. Alur tunai Rp8.000 + pajak Rp880 = Rp8.880 dengan penerimaan Rp10.000/kembali Rp1.120; alur permintaan publik → penerimaan → unggah QRIS → verifikasi kasir → lunas juga lulus. Bukti: 55 PNG dan dua PDF bill pada `docs/screenshots/checkout-experience`. Pola dialog/grid/form dibandingkan dengan Materialize full-version UserInfoEditDialog, ecommerce/product/add dan screenshot referensi lokal. Tidak ada overflow horizontal, NaN, pageerror atau komponen unresolved pada hasil akhir.

`tests/browser/public-tax-change.mjs` lulus: tarif berubah dari 11% ke 12% setelah menu dibuka, total baru Rp8.960 dikonfirmasi tanpa reload dan hanya satu permintaan tersimpan; pengaturan fixture dikembalikan sesudah pengujian.

Regresi `tests/browser/loyalty.mjs` juga lulus dengan 27 screenshot: pendaftaran nomor HP, poin lunas, hadiah nominal/gratis varian, refund negatif, koreksi, pemulihan pelanggan dan persaingan dua kasir untuk poin/voucher. Fixture pengujian sementara dibersihkan.

### Batas integrasi

Gateway nyata belum diintegrasikan sesuai cakupan rencana; mode gateway dinonaktifkan dan server menolak aktivasi tanpa konfigurasi. QRIS manual sudah operasional. Bill diperiksa melalui browser/PDF; cetak fisik perlu printer/driver yang terpasang pada perangkat pengguna. Tidak ada deployment.

## Poin pelanggan dan hadiah voucher cabang — 2 Desember 2026

- Program poin tersedia pada Pengaturan cabang → Poin pelanggan. Default nonaktif, 1 poin per transaksi, minimum Rp0 dengan total wajib positif. Metode Tetap/per kelipatan belanja memakai total setelah potongan; pembagian nominal dibulatkan ke bawah tanpa membawa sisa. Poin tidak kedaluwarsa dan tidak berlaku lintas cabang.
- Kasir mencari nomor HP pada POS dan memilih pelanggan secara eksplisit. Nomor yang belum terdaftar dapat didaftarkan langsung dengan nama dan nomor saja. Format 08/628/+628 dinormalisasi. Nomor duplikat lama tidak digabung; pemilik harus memperbaikinya. Akun poin mempunyai identitas unik cabang+nomor dan pelanggan yang dihapus harus dipulihkan agar tidak membuat akun baru.
- Voucher dapat diterbitkan sebagai Voucher umum atau Hadiah poin. Hadiah mendukung nominal, persentase dan gratis tepat satu unit produk/varian; biaya poin serta masa berlaku ditentukan pemilik. Default 30 hari, dapat tanpa kedaluwarsa. Template hadiah tidak memiliki kode umum. Voucher pribadi menyimpan syarat saat diterbitkan sehingga perubahan template tidak mengubah voucher yang sudah dimiliki.
- Penukaran mengurangi poin dan menerbitkan voucher pribadi. Pemakaian memverifikasi pelanggan/cabang, minimum, produk, masa berlaku dan status. Satu promosi per pesanan tetap berlaku. Gratis satu unit hanya memotong komponen harga produk; add-on dan kemasan Exclude tetap dibayar. Identitas varian serta harga komponen produk disimpan pada baris pesanan baru. Transaksi nol tetap lunas/mengurangi stok tanpa pemasukan kas fiktif atau poin baru.
- Poin masuk hanya pada pembayaran lunas, termasuk pesanan tertunda yang dikaitkan ke pelanggan sebelum lunas. Aturan dibekukan saat pesanan dibuat, termasuk pesanan dari menu pelanggan saat diterima kasir. Pesanan lama tidak otomatis diberi poin. Identitas pelanggan tidak dapat diubah setelah lunas; perubahan nomor profil memerlukan catatan dan tidak mengubah snapshot nomor pesanan lama.
- Voucher dicadangkan saat pesanan dibuat, terpakai saat lunas, dan dilepas saat pembatalan/refund dengan tenggat semula. Refund membalik poin asli; poin dapat negatif bila sudah dibelanjakan. Kondisi negatif menahan penukaran/pemakaian hadiah sampai dipulihkan. Pemilik dapat mengoreksi poin atau membatalkan voucher tersedia yang belum kedaluwarsa dengan catatan; biaya poin kembali sekali.
- Detail pelanggan memiliki Informasi, Hadiah, Voucher dan Riwayat poin; saldo akun ditampilkan di daftar, dan pelanggan terhapus dapat dipulihkan melalui filter Dihapus. Pelanggan lama dengan nomor tidak valid dapat dipulihkan sebagai data CRM tanpa membuat identitas poin palsu. Tab ponsel tersusun 2×2, footer checkout/form hadiah tetap terjangkau, dan waktu riwayat mengikuti zona cabang.
- API `/api/v1/loyalty/{merchant}` menyediakan pengaturan, lookup, pendaftaran, hadiah, wallet, riwayat, penukaran, koreksi, pembatalan hadiah, pemulihan dan pengaitan pesanan. `pos.use` untuk operasional kasir; `merchant.settings.manage` untuk pengaturan/koreksi/pemulihan. Mutasi memakai transaksi, penguncian dan kunci idempotensi; ledger menyimpan nilai, poin akhir, pelaku, alasan dan sumber.
- Dua migrasi lokal diterapkan: `2026_12_02_132431_create_branch_customer_loyalty` dan `2026_12_02_134527_add_variant_identity_to_sale_lines`. Nilai/rule pesanan lama tetap dipertahankan. Panel wallet dimuat terpisah saat diperlukan; bundle utama 498,54 kB.
- Filter pelanggan aktif/dihapus mengosongkan baris lama sebelum memuat hasil baru agar aksi tidak tertukar. Server menolak pemulihan pelanggan yang sudah aktif; replay dengan kunci yang sama tetap aman. Kelipatan belanja divalidasi numerik minimal Rp1 untuk mencegah pembagian nol.
- Gerbang akhir: **153 lulus, 2 dilewati, 2.370 asersi**; Pint, `npm run check` dan build lulus. `tests/browser/loyalty.mjs` lulus dengan **27 screenshot** dua tema × 390/768/1440 px: signup lewat nomor, poin lunas, voucher nominal, gratis varian, refund negatif, koreksi, hapus/pulihkan pelanggan dan dua permintaan bersamaan untuk poin/voucher. Fixture browser sintetis dibersihkan. Tidak ada deployment.

## Galeri, promosi produk, aksi hapus dan logo toko — 2 Desember 2026

- Aksi galeri ditempatkan pada satu baris fleksibel dengan gap 12 px. Foto utama menjadi badge; Jadikan utama memakai tombol kecil dan hapus menjadi ikon 32 px berlabel aksesibel. Kolom galeri menumpuk pada ponsel agar tombol tidak berdesakan.
- Diskon dan voucher memiliki **Berlaku untuk: Semua produk / Produk tertentu**. Pilihan produk dicari langsung dari katalog tenant melalui endpoint terverifikasi dan mempertahankan pilihan di luar hasil awal. Server menghitung persentase/nominal dari subtotal baris produk yang memenuhi cakupan, termasuk varian, add-on dan kemasan pada baris tersebut. Minimum pembelian memakai subtotal yang memenuhi cakupan; potongan nominal dibatasi sebesar subtotal tersebut. Cakupan dan subtotal yang memenuhi dicatat dalam snapshot pesanan.
- Aksi Hapus ditambahkan pada diskon, voucher, menu pelanggan dan pelanggan, dengan SweetAlert konfirmasi/hasil. Penghapusan bersifat soft delete agar referensi dan snapshot lama tetap utuh, tetapi data menghilang dari daftar/pilihan transaksi. Token dan QR menu yang dihapus tidak dapat dipakai untuk permintaan baru. Otorisasi dan relasi cabang diperiksa ulang di server.
- Paragraf petunjuk yang diminta pada promosi dan menu pelanggan dihapus. Label stok kini memakai **Stok**, termasuk stok saat ini, stok persediaan, riwayat persediaan dan peringatan dasbor. Istilah saldo pada kas/keuangan tetap sesuai konteks.
- Informasi cabang menyediakan upload logo toko melalui dropzone, pratinjau, ganti/hapus dan penyimpanan privat. PNG/JPG/WebP hingga 3 MB dan 32–4096 px divalidasi server. Logo ikut tersedia pada lookup POS dan tampil di ringkasan pembayaran sebagai identitas toko; aset ini dapat digunakan oleh fitur cetak bill berikutnya. Logo SaaS KasirAja tetap merupakan identitas aplikasi.
- Navigasi memakai key halaman+cabang agar state komponen yang dipakai ulang tidak terbawa antarmenu. Rute baru kembali ke atas; back/forward mempertahankan posisi tersimpan. Kegagalan lazy chunk dari tab versi lama memulihkan URL tujuan otomatis dengan pembatas percobaan agar tidak membuat loop reload.
- Migrasi lokal `2026_12_02_104707_add_promotion_scope_branch_logo_and_master_deletion` sudah diterapkan. Suite Laravel **137 lulus, 2 dilewati, 2.120 asersi**. Pint, TypeScript dan build lulus; bundle utama 493,90 kB. **Browser lulus**: 32 screenshot terang/gelap pada 390/768/1440 px, penyimpanan cakupan promosi, empat aksi hapus, upload logo, dua foto galeri, stok tanpa label saldo, ringkasan pembayaran berlogo, 18 perpindahan menu dalam dokumen yang sama, serta satu lazy chunk sengaja digagalkan dan pulih ke menu tujuan otomatis. Fixture sintetis dibersihkan. Tidak ada deployment.

## Aksi stok, batas minimum dan modal persediaan — 2 Desember 2026

- Stok produk dipindahkan dari editor ke ikon tumpukan pada kolom aksi daftar Produk, termasuk aksi accordion ponsel. Dialog memuat saldo per SKU, stok masuk/keluar, catatan, riwayat dan pengaturan batas minimum. Setelah ditutup, daftar memuat ulang saldo/status.
- Stok awal berada di samping Jenis produk saat membuat produk tanpa varian. Stok minimal dapat diisi saat membuat produk/varian; setelah tersimpan, perubahan batas dan saldo dilakukan lewat aksi stok. Produk berbasis resep tidak memiliki stok mandiri.
- Batas minimum disimpan per persediaan cabang dalam satuan integer ledger (presisi 4 desimal untuk bahan/kemasan, unit bulat untuk produk). Saldo positif pada atau di bawah batas diberi tanda Menipis; saldo nol Habis. Dasbor menampilkan ringkasan dan hingga 10 persediaan bermasalah. Aset, data arsip, SKU nonaktif, produk terhapus dan cabang lain dikecualikan sesuai cakupan masing-masing. Mengubah batas tidak membuat mutasi atau mengisi ulang saldo.
- Modal resep diperlebar menjadi 1040 px dengan identitas produk/porsi, baris bahan bernomor, takaran dan satuan sejajar, serta footer aksi tetap terjangkau. Pada ponsel, takaran berada di bawah pilihan bahan.
- Modal add-on diperlebar menjadi 1120 px. Pengaturan grup disatukan di atas; tiap opsi menjadi accordion dengan ringkasan harga/satuan dan jumlah komponen. Pemakaian bahan maupun alat/kemasan tampil dalam baris terpisah, dengan tombol tambah/hapus dan footer simpan. Pola grid, kontrol, jarak dan dialog dibandingkan dengan sumber Materialize ecommerce/product/add serta UserInfoEditDialog dan screenshot referensi dialog.
- Migrasi `2026_12_02_090000_add_inventory_minimum_stock` sudah diterapkan lokal. Pengujian Laravel: **131 lulus, 2 dilewati, 2.010 asersi**. Pint, `npm run check`, `npm run build` lulus; bundle utama 493,46 kB. Browser Chrome/Herd/Vite lulus dengan **40 screenshot** pada kedua tema dan 390/768/1440 px: aksi stok daftar/accordion, batas minimum, mutasi, checkout/refund, penyimpanan minimum bahan pecahan, resep dan harga add-on. Fixture sementara dibersihkan. Tidak ada deployment.

## Jenis produk dan stok mandiri — 2 Desember 2026

- Pilihan Nonstok dihapus dari form serta validasi API/import. Migrasi mengalihkan produk lama bertipe non_stock ke retail tanpa mengubah transaksi lama. Jenis yang tersedia: Ritel, Berbasis resep, Jasa, Bundel.
- Ritel, jasa dan bundel memiliki saldo stok cabang sendiri, terpisah per SKU varian jika memakai varian. Form tambah menyediakan Stok awal dan Stok awal varian. Setelah tersimpan, kartu Stok produk di editor menyediakan penerimaan/pengeluaran, Catatan, saldo dan riwayat mutasi dengan pagination. Stok awal hanya diterapkan saat baris stok pertama dibuat; menyimpan ulang produk tidak mengisi ulang stok.
- Stok memakai ledger mutasi yang sama dengan persediaan agar checkout, pengembalian dan request ulang mengikuti mekanisme atomik/idempoten yang sudah ada. Jumlah stok produk bulat. Penjualan produk mandiri mengurangi unit produk/varian; bahan pada resep lama tidak ikut dikurangi. Kemasan dan komponen add-on tetap dikonsumsi sesuai konfigurasi. Refund memakai snapshot stok asli, termasuk setelah produk dihapus dari katalog. Mode berbasis resep/penggunaan varian terkunci setelah memiliki mutasi stok; perpindahan antarjenis mandiri dengan mode varian sama tetap diizinkan.
- Halaman resep, dropdown pilihan, detail dan penyimpanan API hanya menerima produk type recipe. Endpoint resep lama juga dibatasi. Data resep lama untuk produk tipe lain dipertahankan untuk audit tetapi tidak dipakai pada checkout baru. Stok mandiri tidak ditawarkan sebagai bahan/kemasan/add-on.
- Daftar produk dan POS menampilkan saldo mandiri. POS menonaktifkan tombol tambah bila saldo produk/seluruh varian habis. Server memvalidasi jumlah gabungan dan mengunci saldo saat checkout. Ringkasan stok habis mengabaikan aset, produk terhapus, SKU varian nonaktif serta baris stok yang tidak sedang dipakai oleh mode produk.
- Migrasi dan seeder lokal sudah dijalankan. Contoh Air Mineral Botol memiliki stok 100, Paket Sarapan 30, Jasa Giling Kopi 20 dan Air Putih Dine-in 200 per cabang; pengulangan seeder tidak mengisi ulang saldo yang sudah memiliki mutasi. Data contoh sekarang mempunyai 46 resep dan 62 bahan aktif, dengan 50 produk/18 produk bervarian tetap dipertahankan.
- Gerbang akhir: **129 lulus, 2 dilewati, 1.974 asersi**; Pint, TypeScript dan build lulus (bundle utama 482,76 kB). Browser stok produk: 21 screenshot di `docs/screenshots/product-stock`, kedua tema pada 390/768/1440 px. Fixture browser sementara dibersihkan. Tidak ada deployment.

## Katalog tanpa awalan, varian dan filter otomatis — 2 Desember 2026

- Nama kategori, bahan, alat/kemasan dan grup add-on fixture tidak lagi memakai awalan Kafe. SKU produk/varian menjadi `CF50-…`. Deskripsi generik yang mengulang nama dan kalimat fixture dihapus. Identitas cabang/akun demo tetap menjadi konteks pengujian.
- Cold Brew dan Kopi Tubruk mendapat varian, sehingga 50 produk sekarang mencakup **18 produk bervarian dan 72 varian** (Reguler/Small/Large aktif, Extra Large nonaktif). Varian yang belum ada dapat ditambahkan saat seeder diulang tanpa menimpa harga atau konfigurasi varian lama. Daftar produk memiliki penanda Varian dan filter Dengan/Tanpa varian; kartu POS menampilkan Pilih varian.
- `KasirAjaCatalogCleanupSeeder`, dipanggil seeder kafe, membatasi pembersihan pada tenant fixture dan cabang yang diverifikasi. Sembilan produk katalog lama dihapus logis; grup/opsi add-on generik dipensiunkan, bahan/kemasan generik serta kategori lama diarsipkan dan tidak ditawarkan pada daftar aktif. Transaksi, cashflow, snapshot dan mutasi lama tidak dihapus; refund snapshot lama tetap berhasil meskipun master dipensiunkan. Tenant lain tidak berubah. Seeder operasional lama mengalihkan ke katalog baru jika sudah tersedia, sehingga data generik tidak dibuat ulang.
- Seluruh daftar yang memiliki pagination memakai default **10** dan pilihan **10/25/50/100**. Server memvalidasi batas melalui PageSize; array lokal memakai ukuran reaktif yang sama. Riwayat stok, undangan admin, riwayat cabang, rujukan dan audit memiliki kontrol terpisah. Nomor baris mengikuti ukuran halaman dan pencarian baru kembali ke halaman pertama. Ekspor tetap mencakup sumber data penuh sesuai izin/filter ekspornya.
- Filter teks, kategori, status, tanggal dan anggaran memakai perubahan nilai secara otomatis; teks diberi debounce 300 ms. Tombol Cari/Terapkan/Tampilkan untuk filter daftar dihapus, termasuk pencarian pilihan form yang sebelumnya memakai tombol. Aksi transaksi seperti Terapkan promosi tetap merupakan proses validasi checkout tersendiri. Respons usang di daftar resep diabaikan.
- Seeder terbaru sudah dijalankan lokal, mempertahankan ID, foto dan saldo terpakai. Gerbang akhir: **125 lulus, 2 dilewati, 1.880 asersi**; Pint, TypeScript dan build lulus (bundle utama 482,55 kB). Browser memeriksa 26 daftar dan menghasilkan 28 screenshot; enam screenshot produk diperbarui setelah perapian filter mobile. Vite sementara ditutup dan public/hot dibersihkan. Rincian ada pada UI_QUALITY_REPORT.md. Tidak ada deployment.

## Resep, kemasan dan 50 produk kafe bergambar — 2 Desember 2026

- Judul Kemasan default pada produk menjadi **Kemasan**. Paragraf penjelas yang ditandai dihapus. Form master Alat dan kemasan tidak lagi memiliki pencarian maupun penugasan produk; menyimpan master tidak mengirim `product_ids`, sehingga hubungan dari editor produk tetap dipertahankan.
- Pencarian terpisah Cari produk atau bahan baku di modal resep dihapus. Autocomplete produk dan bahan tetap melakukan pencarian server dengan debounce; pilihan yang sudah dipakai dipertahankan sehingga data di luar 30 hasil awal dapat ditemukan. Aksi Edit/Hapus menjadi ikon dengan label aksesibel pada tabel dan accordion. Kolom nomor/produk/bahan/aksi diberi lebar proporsional, daftar bahan dapat membungkus dan aksi rata kanan.
- `KasirAjaCafeSeeder` sudah dijalankan lokal: **50 produk baru bergambar**, 63 bahan baku, 14 alat/kemasan, 48 resep per cabang, 64 varian dan lima grup add-on. Katalog milik tenant KasirAja Demo; resep/stok/pilihan kemasan disiapkan untuk Demo Pusat dan Demo Cabang. Produk lama tidak dihapus; cari SKU `DEMO-CF50-` untuk membatasi contoh baru.
- Contoh meliputi resep nasi goreng delapan bahan, takaran pecahan, varian Reguler yang mewarisi produk, Small/Large dengan pengaturan khusus, Extra Large nonaktif, kemasan S/M/L/XL/Bowl/Box, Include/Exclude, aset gelas/piring, add-on bahan serta alat, pilihan wajib/opsional, stok cheesecake habis, stok cinnamon roll sedikit, produk nonaktif, harga desimal, paket, ritel, jasa giling dan air putih gratis nonstok. Resep berlaku per produk/per porsi, bukan override takaran per varian.
- Seeder dibatasi lokal/pengujian dan memverifikasi akun/tenant demo. Pengujian ulang membuktikan produk/foto/resep tidak berganda, stok tidak diisi ulang dan harga yang diedit dipertahankan. Saldo awal memiliki mutasi stok. Tidak membuat checkout/refund atau menimpa transaksi lama saat dijalankan.
- Gambar ilustratif Wikimedia Commons dibundel lokal, dikonversi melalui pipeline foto yang sama dengan unggahan produk, dan tidak dimuat dari internet saat aplikasi berjalan. Tidak semua gambar sumber menampilkan sajian yang persis sama; atribusi/lisensi tiap gambar tersedia di `public/demo-image-credits.html` dan metadata aset. Foto produk nyata dapat menggantikannya dari editor.
- Gerbang akhir: **124 lulus, 2 dilewati, 1.861 asersi**; Pint, `npm run check` dan build lulus. Bundle utama 480,49 kB. Browser alur stok/resep/kemasan menghasilkan 52 screenshot diperbarui; katalog demo dan resep delapan bahan menghasilkan 18 screenshot pada kedua tema, 390/768/1440 px. Tidak ada deployment.

## Dua tab produk, harga master kemasan dan varian default — 2 Desember 2026

### Penyesuaian posisi Harga dan susunan varian

- Judul Harga default menjadi **Harga**. Kartu dipindahkan ke kolom kanan tepat di bawah Pengelompokan pada desktop; pada layar kecil tetap mengikuti susunan vertikal.
- Varian memakai accordion berbatas dengan ringkasan harga, jumlah kemasan, badge Aktif/Nonaktif serta Mengikuti produk/Pengaturan khusus. Isi dibagi menjadi Identitas varian dan Harga dan kemasan. Nama/SKU/barcode sejajar pada desktop, menumpuk pada ponsel. Checkbox Atur khusus berada bersama judul pengaturan; aksi hapus dipisahkan pada bagian bawah.
- TypeScript dan build lulus. Pengujian browser yang sama juga memeriksa judul Harga dan posisi kartu di bawah Pengelompokan. Perubahan ini hanya presentasi; kontrak penyimpanan dan perhitungan harga tetap sama.

- Informasi dan Varian & Harga digabung menjadi **Informasi & Harga**; Add-on tetap terpisah. Switch berada sejajar judul, dengan track 36 × 20 piksel dan area interaksi minimal 44 piksel. Form varian disembunyikan saat Gunakan varian mati, tanpa menghapus konfigurasi tersimpan.
- Setiap varian memiliki checkbox **Atur khusus**. Tanpa centang, harga serta pilihan kemasan mengikuti default produk dan kontrol disabled. Menghilangkan centang mempertahankan konfigurasi khusus untuk digunakan kembali, tetapi server mengabaikannya selama pewarisan aktif.
- Form kemasan produk/varian hanya memilih kemasan dan **Include harga kemasan**. Include sudah tercakup pada harga produk; Exclude menambahkan harga jual master kemasan saat checkout. Harga pokok/jual kemasan diatur di **Alat dan kemasan**. Server menghitung biaya tambahan, memvalidasi cabang/pilihan dan batas angka, serta menyimpan snapshot transaksi. HPP tidak diketahui tetap null.
- Harga total pada pivot kemasan lama tetap memakai kontrak lama sampai produk disimpan lewat editor baru; harga tersebut tidak disalin menjadi biaya master per unit. Migrasi lokal sudah diterapkan. Transaksi dan refund historis tidak dihitung ulang.
- Komponen pemakaian add-on memiliki pilihan jenis **Bahan baku** atau **Alat / kemasan tambahan**, termasuk alat makan dan hand glove. Pemakaian stok dikalikan jumlah produk; aset pakai ulang tetap tidak mengurangi stok habis pakai.
- Gerbang server: **122 lulus, 2 dilewati, 1.736 asersi**. TypeScript, Pint dan build lulus; bundle utama 481,27 kB tanpa peringatan ukuran chunk. Bukti visual kedua tema pada 390/768/1440 piksel: `docs/screenshots/packaging-master-defaults` (33 screenshot). Rincian browser ada di UI_QUALITY_REPORT.md. Tidak ada deployment.






## Produk tiga tab, switch varian, hapus katalog dan angka — 2 Desember 2026

- Form produk disusun menjadi tab Informasi, Varian & Harga, dan Add-on, dengan satu tombol Simpan produk pada bilah bawah. Isian tidak hilang saat berpindah tab; validasi membuka tab/detail terkait. SKU/barcode masuk Detail tambahan. Varian memakai ringkasan nama, SKU, harga dan jumlah pilihan; detailnya accordion. Pemakaian stok opsi add-on juga dipindahkan ke accordion. Konfigurasi kemasan bersama hanya dibuka saat diperlukan agar daftar varian lebih cepat terlihat.
- Switch Gunakan varian tersimpan pada produk. Saat mati, pembaruan varian tersembunyi diabaikan dan konfigurasi tersimpan tetap dipertahankan. Saat aktif, minimal satu varian aktif diperlukan dan kasir/menu pelanggan wajib memilih varian. Endpoint varian lama juga menolak penonaktifan varian aktif terakhir sebelum switch produk dimatikan. Migrasi mengaktifkan switch untuk produk lama yang memiliki varian aktif.
- Harga pokok total nullable ditambahkan pada pilihan kemasan produk/varian. HPP dan harga jual pilihan mencakup total produk dengan kemasan, bukan biaya tambahan. Nilai kosong mewarisi default varian/produk; HPP yang belum diketahui tetap null. Snapshot HPP internal disimpan pada baris transaksi baru. API publik tidak mengekspos HPP. Transaksi lama tidak dihitung ulang, dan laporan laba baru tidak ditambahkan.
- Produk, grup dan opsi add-on memiliki DELETE dengan SweetAlert serta penghapusan logis. Data terhapus tidak ditawarkan pada katalog, pencarian, ekspor dan pilihan formulir; referensi, foto, transaksi dan refund dipertahankan. Kuota hanya menghitung produk belum terhapus. SKU/barcode lama tetap dicadangkan; kunci nama grup/opsi dilepas agar nama dapat digunakan kembali.
- Hapus opsi yang membuat minimum grup tidak terpenuhi ditolak. Maksimum disesuaikan dengan jumlah opsi aktif yang tersisa, termasuk nol. Penghapusan grup menghilangkannya dari penugasan efektif seluruh produk terkait. Pesanan pending yang mengacu pada produk/opsi yang sudah tidak tersedia ditolak saat konfirmasi; tidak dipaksa memakai produk atau harga lain.
- Komponen NumberInput dipakai untuk seluruh input numerik aktif, termasuk produk, stok, resep, kasir, shift, cashflow, promosi dan Super Admin. Tampilan Indonesia memakai 1.234.567,89; Inggris 1,234,567.89. Uang maksimal dua desimal, takaran empat, jumlah bulat tanpa pecahan. Posisi kursor, pemisah desimal sementara dan blur ditangani tanpa mengirim pemisah ribuan ke API. Formatter tampilan mengikuti bahasa; telepon, rekening, SKU, barcode, kode pos, ID dan tanggal tetap teks.
- Migrasi lokal sudah diterapkan. Fixture sintetis browser dan data/foto uji sudah dibersihkan dengan verifikasi kepemilikan. **38 screenshot** pada 390/768/1440 px dan kedua tema berada di `docs/screenshots/catalog-simple`. Hasil dan batas cakupan ada di UI_QUALITY_REPORT.md.
- Gerbang akhir: **121 lulus, 2 dilewati, 1.693 asersi** pada pengujian Laravel; **3 pengujian formatter Node lulus**; TypeScript, Pint dan build lulus. ProductEditor dimuat terpisah sehingga bundle utama **479,22 kB**, tanpa peringatan ukuran chunk. Tidak ada deployment.

## Produk lengkap, harga alat/kemasan dan stok add-on — 2 Desember 2026

- Form tambah dan edit memakai konfigurasi yang sama: informasi, kategori/subkategori, jenis/status, harga, foto, varian, pilihan alat/kemasan serta penugasan grup add-on. Varian bisa disiapkan sebelum produk pertama kali disimpan. Produk, varian, pilihan wadah dan penugasan grup disimpan atomik; kegagalan SKU/relasi tidak meninggalkan produk setengah jadi. Varian lama dipertahankan dan dapat dinonaktifkan.
- Bagian Harga dan ketersediaan per cabang dihapus dari form. Penyimpanan lewat form lengkap memakai satu harga/status utama dan menghapus override lama hanya pada produk/cabang aktif agar nilai kasir tidak dibayangi pengaturan tersembunyi. Override cabang lain dan kontrak API lama tetap dipertahankan.
- Foto tambah/edit dan impor CSV/XLSX memakai FileDropzone bersama dengan drag/drop, tombol pilih, nama berkas, pratinjau gambar, batas jumlah/ukuran/format dan pelepasan object URL. QR cabang tetap memakai dropzone yang sudah ada. Galeri maksimal delapan foto. Foto diunggah setelah transaksi produk berhasil; bila unggahan gagal, pesan menyatakan produk sudah tersimpan, ID dan berkas yang belum berhasil dipertahankan untuk mencoba lagi tanpa membuat produk kedua.
- Menu Kemasan menjadi **Alat dan kemasan**, mencakup cup, box, sedotan, sarung tangan dan wadah aset. Produk maupun varian dapat memiliki beberapa pilihan wadah alternatif beserta jumlah pemakaian dan harga jual akhir. Harga pilihan menggantikan harga dasar/varian sebelum harga add-on ditambahkan. Harga kosong mengikuti harga dasar/varian; varian tanpa pilihan khusus mewarisi pilihan produk. Kasir memilih satu alternatif per item.
- Add-on memiliki satuan dari database dan daftar komponen bahan baku atau alat/kemasan pada cabang aktif. Takaran per satu pilihan add-on dikalikan jumlah produk. Pemakaian bahan yang sama pada resep dan add-on dijumlahkan. Wadah aset tidak dimasukkan ke snapshot stok habis pakai sehingga refund tidak mengubah stok aset. Snapshot harga/unit dan pemakaian lama tetap dipakai setelah konfigurasi berubah.
- Server menolak wadah yang tidak sesuai produk/varian, komponen duplikat, data cabang lain, harga klien yang basi, stok kurang dan staf tanpa izin. Stok kurang membatalkan transaksi seluruhnya; checkout dan refund berulang tidak menggandakan mutasi. Pencarian persediaan dibatasi cabang terverifikasi, termasuk ID pilihan yang sudah tersimpan. Takaran/harga produk lama tidak berubah hanya karena master alat/kemasan diedit.
- Migrasi harga pilihan, relasi varian dan komponen add-on telah diterapkan lokal tanpa menghapus transaksi lama. Add-on lama mendapat satuan awal pcs; pemakaian stok baru berlaku setelah dikonfigurasi. Bukti browser **33 screenshot** di `docs/screenshots/products-complete`, kedua tema pada 390/768/1440 px, memakai fixture sintetis yang telah dibersihkan beserta foto uji. Rincian inspeksi ada di UI_QUALITY_REPORT.md.
- Gerbang akhir: **119 lulus, 2 dilewati, 1.614 asersi**; Pint, `npm run check` dan `npm run build` lulus. Bundle utama 497,40 kB. Tidak ada deployment atau pemanggilan AI eksternal dalam perubahan ini.

## Bahan baku, resep per porsi dan kemasan kasir — 2 Desember 2026

- Bahan baku memakai autocomplete satuan dari tabel `inventory_units` (15 satuan awal). Pencarian memfilter pilihan yang tersedia. Satuan yang sudah memiliki mutasi/resep tidak dapat diganti sembarangan. Alasan pada mutasi menjadi Catatan. Aksi arsip di bahan baku/kemasan menjadi Hapus dengan SweetAlert; penghapusan nyata hanya untuk data tanpa stok, mutasi, resep atau riwayat transaksi.
- Resep disusun per produk dari beberapa bahan baku aktif cabang. Setiap baris menyimpan takaran dalam satuan bahan untuk satu porsi, sampai empat desimal. Menjual dua porsi mengalikan seluruh pemakaian dua kali. Simpan seluruh resep atomik, menolak bahan duplikat/kemasan/payload tambahan, dan menampilkan resep yang sudah ada saat produk yang sama dipilih kembali.
- Kemasan memiliki ukuran/bentuk (S/M/L/XL/Bowl/Box/Gelas/Lainnya), jenis habis pakai atau aset, serta daftar produk yang sesuai. Kasir wajib memilih wadah bila produk memiliki penugasan kemasan. Baris keranjang memisahkan pilihan wadah berbeda. Kemasan habis pakai dikurangi sesuai jumlah produk; aset seperti gelas kaca/piring dicatat pada snapshot pesanan tanpa mutasi stok. Jenis terkunci setelah ada riwayat. Ini klasifikasi wadah pakai ulang, bukan modul penyusutan/penilaian aset tetap.
- Harga tetap dihitung server. Pilihan wadah harus aktif dan milik cabang/produk; manipulasi ID, kemasan tidak sesuai, dan stok kurang ditolak. Snapshot bahan/kemasan mendukung refund sesuai pemakaian asli meski resep diubah. Checkout ulang tidak menggandakan konsumsi. Pesanan QR diteruskan tanpa pilihan wadah, lalu kasir memilih saat menerima; stok belum dikurangi sebelum penerimaan.
- Migrasi lokal telah diterapkan tanpa menghapus transaksi. Referensi kemasan pada resep lama disalin ke penugasan produk; resep lama tetap disimpan untuk kompatibilitas, sedangkan perhitungan baru memisahkan bahan dari wadah. Seeder operasional disesuaikan untuk pilihan kemasan; tidak dijalankan ulang pada data operasional pengguna dalam pengerjaan ini.
- Browser: alur bahan → resep → pilihan kemasan → checkout nyata lulus; **52 screenshot** kedua tema pada 390/768/1440 px tersimpan di `docs/screenshots/inventory-recipes-packaging`. Fixture sintetis telah dibersihkan; rincian berada di UI_QUALITY_REPORT.md.
- Verifikasi server: **117 lulus, 2 dilewati, 1.544 asersi**; Pint, TypeScript, dan build lulus (bundle utama 493,51 kB). Pengujian mencakup pemakaian per porsi, validasi unit/komponen, stok kurang tanpa perubahan parsial, checkout ulang, refund, aset tanpa mutasi, hapus yang masih dirujuk, dan penerimaan pesanan QR.

## Kategori dan subkategori sederhana — 2 Desember 2026

- Halaman kategori/subkategori tidak lagi menampilkan kode dan urutan pada tabel maupun accordion. Form kategori hanya meminta nama; form subkategori meminta kategori utama dan nama. Input terjemahan Inggris dan kontrol arsip dihapus. Daftar diurutkan berdasarkan nama.
- Aksi menjadi Edit dan Hapus pada desktop maupun mobile. Hapus menggunakan konfirmasi SweetAlert dan penghapusan persisten melalui DELETE, bukan pengarsipan terselubung. Pembatalan tidak mengubah data. Kategori dengan subkategori atau klasifikasi yang masih dirujuk produk ditolak dengan pesan yang menjelaskan cara memperbaikinya; produk dan transaksi tidak dihapus atau dilepas otomatis.
- Hapus memeriksa cabang aktif, izin kategori dan tenant kembali di dalam transaksi. Penguncian tenant/cabang mengikuti mutasi katalog yang sudah ada. Subkategori baru tidak dapat dipasang pada kategori induk arsip. Data arsip lama tetap terlihat sebagai Tidak aktif; menyimpan edit mengaktifkan kembali data yang diedit.
- Kode internal dipertahankan untuk kontrak impor/ekspor dan relasi data V2; hanya tampilannya yang dihapus. API lama masih menerima metadata urutan/arsip/terjemahan untuk kompatibilitas, tetapi form baru hanya mengirim nama dan induk. Terjemahan lama dipertahankan saat nama sama, lalu dikosongkan jika nama berubah agar tidak menampilkan terjemahan basi. AI penerjemah belum diaktifkan, sesuai arahan pengguna untuk nanti.
- Gerbang akhir server: **114 lulus, 2 dilewati, 1.468 asersi**; TypeScript/build/Pint lulus. Pengujian mencakup payload minimal, subkategori, duplikat/induk tidak sah, izin, konteks cabang, tenant asing, relasi produk dan penghapusan nyata. Bukti browser dan 25 screenshot kedua tema tersedia di `docs/screenshots/categories-simple`; fixture sintetis dibersihkan setelah pengujian.

## Profil Saya, wilayah database dan SweetAlert — 2 Desember 2026

- Dropdown akun memakai avatar inisial, nama/email yang membungkus rapi, tautan Profil Saya/Keamanan Akun, pemisah dan aksi Keluar satu baris penuh. Data berasal dari sesi dan diperbarui setelah nama/email disimpan. Halaman profil menggunakan kartu identitas, formulir pribadi, navigasi keamanan/tampilan dan area hapus terpisah.
- Provinsi, kota/kabupaten dan kecamatan pada Pengaturan Cabang menjadi autocomplete/select bertingkat. Mengganti induk mereset turunannya. Daftar dibaca dari database lokal: 38 provinsi, 514 kota/kabupaten, 7.265 kecamatan. Seeder idempotent, migrasi dan pengisian database lokal telah dijalankan. Sumber, commit, hash dan lisensi berada di `resources/data/regions`.
- Server memvalidasi kode/tingkat/induk dan mengambil nama kanonis dari database, bukan label klien. String wilayah lama tetap disimpan; perubahan baru harus memakai pilihan database. Pemilihan wilayah tidak mengubah data tenant lain. Daftar tidak membutuhkan API eksternal saat aplikasi digunakan.
- SweetAlert2 dipakai pada sukses/gagal profil dan pengaturan cabang, konfirmasi hapus akun/QR, serta kegagalan logout. Validasi tetap terlihat pada input terkait. SweetAlert menyesuaikan tema dan tidak menggeser lebar halaman; fokus FormDialog dilepas sementara ketika SweetAlert aktif. Pembatalan hapus tidak mengirim penghapusan. Perlindungan server terhadap akun pemilik bisnis dipertahankan.
- Respons update profil untuk klien JSON mengembalikan id/nama/email tersimpan; klien formulir biasa tetap mendapat redirect. Pengujian sumber billing yang bergantung jam saat ini dibekukan pada waktu eksplisit agar rentang hari lokal tidak gagal saat tanggal berganti; logika billing tidak diubah.
- Verifikasi akhir: **112 lulus, 2 dilewati, 1.440 asersi**; TypeScript/build/Pint lulus. Screenshot dan batas cakupan tersedia di UI_QUALITY_REPORT.md. Modul lain di luar profil/pengaturan cabang tetap memakai alur notifikasi masing-masing; helper SweetAlert tersedia untuk migrasi berikutnya.

## Tab Pengaturan Cabang, modal rekening, dropzone dan header — 1 Desember 2026

- Pengaturan Cabang dibagi menjadi empat tab: Informasi Cabang, Kontak Cabang, Rekening Pembayaran, dan QR Pembayaran Statis. Draf profil tetap berada di halaman ketika berpindah tab. Pada ponsel/tablet, empat tab ditampilkan dalam grid dua kolom agar tidak ada tab yang tersembunyi.
- Tab rekening hanya menampilkan kartu dan tombol Tambah/Ubah Rekening. Form nama bank, nomor rekening dan nama pemilik dipindahkan ke FormDialog Materialize. Batal tidak mengubah kartu; simpan memperbarui rekening persisten. Penyimpanan rekening tidak menyimpan atau menghapus draf profil di tab lain. Teks penjelasan di bawah rekening dihapus.
- Unggah QR menggunakan dropzone: drag-and-drop atau tombol Pilih Gambar, nama berkas dan pratinjau, lalu Simpan QR. Berkas tidak valid membatalkan pilihan tertunda agar pengguna tidak tanpa sengaja menyimpan berkas sebelumnya. Validasi server, ganti/hapus dan penyimpanan privat tetap dipakai.
- Header memakai container maksimal 1440px dan padding yang sama dengan konten. Navbar sejajar pada kedua tepi area konten; ruang layout atas mengikuti tinggi header 88px. Ketika scroll melewati 8px, navbar menampilkan bayangan, border tipis, blur dan transisi halus. Preferensi reduced-motion menonaktifkan transisi.
- API dan struktur data rekening/QR tidak berubah; tidak diperlukan migrasi. Bukti pengujian akhir dicatat di UI_QUALITY_REPORT.md, dengan screenshot tab, kartu, modal, dropzone dan header digulir pada dua tema serta empat ukuran layar.
- Verifikasi akhir: **109 lulus, 2 dilewati, 1.404 asersi**; TypeScript/build lulus. Browser Herd/MySQL lulus dengan 40 screenshot di `docs/screenshots/branch-settings-tabs`, termasuk penolakan berkas invalid, modal keyboard, perlindungan draf dan pengukuran alignment header.

## Pengaturan Cabang dan penghapusan Kelola Merchant — 1 Desember 2026

- Menu, halaman implementasi dan API Kelola Merchant dihapus dari sisi pengguna. URL lama `/merchants` mengarah ke `/merchant/settings`; GET/POST `/api/v1/tenant-merchants` tidak tersedia. Pengaturan merchant diganti label menjadi **Pengaturan cabang**. Header hanya menunjukkan cabang akun dan tidak menyediakan pemilih cabang.
- Akun biasa dipatok ke satu cabang pada server melalui `users.assigned_merchant_id`. Onboarding menetapkan cabangnya; undangan/penugasan admin lintas cabang ditolak untuk akun yang sudah terikat. Akun lama mempertahankan keanggotaan historis tanpa penghapusan data; penetapan pertama memakai cabang sesi yang masih merupakan keanggotaan sah, atau urutan nama/id cabang lama. Setelah ditetapkan, payload/sesi yang menunjuk cabang lain tidak memindahkan akses. Cabang yang diarsipkan tidak memindahkan akun otomatis. Super Admin tetap mempunyai akses platform terpisah.
- Pengaturan memuat nama cabang, zona waktu, alamat, provinsi, kota/kabupaten, kecamatan, kode pos, telepon, WhatsApp, email cabang dan situs web. Rekening menyediakan nama bank, nomor rekening serta nama pemilik, dengan kartu pratinjau yang mengikuti kedua tema. Angka nol awal dipertahankan. Ketiga kolom rekening harus lengkap atau dikosongkan bersama.
- QR statis dapat diunggah, dipratinjau, diganti dan dihapus dengan konfirmasi inline. PNG/JPG/WebP maksimal 3 MB dan 128–4096 piksel. Penyimpanan privat, URL hanya bagi pengelola cabang aktif, gambar lama dibersihkan setelah penggantian sukses. Unggah QR terpisah dari simpan profil dan tidak menimpa draf profil. QR merupakan gambar pembayaran yang disediakan pengguna; tidak mengaktifkan pemroses pembayaran otomatis.
- Dua migrasi aditif telah diterapkan melalui Herd. Data lama, stok, transaksi, akun dan password dipertahankan. Fixture pengujian lintas cabang kini menggunakan admin berbeda, sesuai kontrak baru; pembersihan fixture browser melepaskan FK akun/cabang hanya untuk akun sintetis yang telah diverifikasi.
- Gerbang server: **109 tes lulus, 2 dilewati, 1.404 asersi**; TypeScript, build produksi dan Pint lulus. Pengujian meliputi seluruh kolom profil/rekening, validasi Indonesia, rekening parsial, leading zero, URL tidak aman, batas dan jenis gambar, ganti/hapus QR, izin staf, isolasi cabang, tamu, pin akun serta arsip. Bukti browser akhir dicatat dalam `UI_QUALITY_REPORT.md`.
- Pekerjaan komersial/AI dari urutan sebelumnya ditunda mengikuti prioritas pengguna. Tidak ada deployment dalam perbaikan ini.

## Koreksi pembayaran langganan — 1 Desember 2026

- Riwayat dan audit menyediakan **Koreksi / refund** pada pembayaran terverifikasi yang belum dibalik. Pratinjau server menampilkan nominal penuh dan kondisi langganan yang dipulihkan. Pembalikan harus dimulai dari pembayaran terakhir; perubahan masa aktif di luar snapshot menolak koreksi. Data tenant/cabang tetap disimpan.
- Bukti refund manual, alasan, actor dan konfirmasi wajib. Satu event `payment_reversed` dan relasi unik menghubungkan pembayaran asal, pembalikan dan pengeluaran platform. Pengiriman ulang dengan kunci/payload sama mengembalikan hasil lama. Referensi pembayaran/refund unik; pengeluaran otomatis tidak bisa diubah melalui cashflow manual. Aktivasi gratis dapat dikoreksi tanpa membuat pengeluaran nol.
- Masa aktif dipulihkan dari snapshot sebelum pembayaran; aktivasi pertama tanpa langganan sebelumnya menjadi nonaktif. Komisi pending/zero ikut dibatalkan dengan audit. **Komisi yang sudah dibayar masih menahan refund** sampai pemulihan komisi tersedia. Pembayaran ulang setelah pembalikan belum menghasilkan komisi pengganti; aturan atribusi komisi pertama tetap dipertahankan pada milestone ini.
- Laporan mempertahankan pembayaran bruto pada hari verifikasi, mencatat refund pada hari pembalikan, serta menyediakan penerimaan bersih pada kartu, tabel, accordion dan CSV. Data demo dikecualikan secara default. Kas cabang tidak ditulis.
- Migrasi aditif diterapkan melalui Herd. Gerbang server: **106 lulus, 2 dilewati, 1.330 asersi**; TypeScript/build/Pint lulus. Pengujian mencakup izin, latest-first, snapshot berubah, retry, bukti unik, aktivasi gratis/awal, komisi pending/paid, pengecualian demo, batas hari dan CSV. Bukti browser dan status visual dicatat dalam `UI_QUALITY_REPORT.md`.
- Fase 10 tetap berjalan: pemulihan komisi terbayar, komisi pengganti setelah refund, dan Sandbox belum selesai. AI, terjemahan, concurrency MySQL dan staging tetap gerbang berikutnya; estimasi kesiapan sekitar 70%.

## Referral, komisi dan pencatatan pembayaran — 1 Desember 2026

- Menu **Referral** di `/platform/referrals` menyediakan kode dan komisi, pencarian, cakupan demo, nomor urut, pagination serta accordion mobile. Kode dikaitkan ke tenant mitra yang diverifikasi server; kode/pemilik tidak dapat diganti, nama/tarif dapat diubah dengan alasan, dan arsip/pulihkan mempertahankan histori.
- Kode opsional hanya diterima saat onboarding tenant baru. Kode dinormalisasi uppercase, harus aktif, tidak boleh merujuk pemilik akun yang sama, dan tidak boleh mencampur demo/produksi. Atribusi tenant unik dengan snapshot kode dan tarif; tidak tersedia endpoint pemasangan ulang atau atribusi retroaktif.
- Aturan rilis ini: komisi **sekali**, dihitung dari total pembayaran langganan pertama yang positif, bukan setiap perpanjangan. Tarif 0,01–100% dipilih Super Admin. Hitungan menggunakan integer basis point dan sen, dibulatkan ke bawah. Aktivasi gratis tidak membentuk komisi. Tarif diubah/arsip sesudah atribusi tidak mengganti syarat rujukan lama. Komisi yang terhitung nol ditandai tanpa komisi.
- Pembentukan komisi berada dalam transaksi verifikasi langganan. Keunikan atribusi dan event pembayaran mencegah komisi berulang. Pengiriman ulang aktivasi tidak menambah komisi, dan pembayaran berikutnya tidak memperoleh komisi baru.
- Pembayaran komisi dicatat setelah transfer diperiksa manual, memakai referensi unik dan kunci pengiriman. Catatan ini tidak mengirim uang melalui bank/API. Satu pengeluaran cashflow platform bersumber `referral` dibuat atomik, mewarisi cakupan demo dari komisi. Sumber ini tidak dapat dikoreksi/dibatalkan lewat CRUD cashflow manual agar status komisi dan ledger tidak terpisah. Komisi menunggu dapat dibatalkan dengan alasan; komisi yang sudah dibayar tidak dibatalkan lewat alur ini.
- Detail menampilkan tenant dirujuk dan audit dengan pagination. Perubahan kode, atribusi, pembentukan/pembayaran/pembatalan komisi merekam actor dan snapshot. Data demo dikecualikan secara default. Ringkasan komisi mengikuti cakupan data yang berhasil dimuat, bukan checkbox filter yang belum diterapkan.
- Migrasi sudah diterapkan melalui Herd; seeder platform sudah menambahkan **DEMOAJAK**, tarif awal 10%, hanya untuk cakupan demo. Reseed mempertahankan perubahan/arsip kode dan tidak menimpa data lain. Tidak ada pembayaran/komisi palsu yang disimpan ke ledger utama oleh seeder.
- Gerbang akhir: **100 tes lulus, 2 dilewati, 1.259 asersi**; TypeScript/build/Pint lulus. Browser nyata membuktikan kode → onboarding → tarif tersimpan → pembayaran → komisi → payout idempotent → satu ledger dilindungi. Ada 14 screenshot di `docs/screenshots/platform-referrals`, termasuk 390/768/1440px kedua tema, onboarding dan dialog payout. Tenant/plan/event/ledger QA dibersihkan dengan pemeriksaan kepemilikan dan relasi.
- Sisa Fase 10: Sandbox dan koreksi/refund sumber pembayaran langganan beserta dampaknya pada komisi yang sudah dibayar. Komisi berulang, payout batch, transfer bank otomatis, dan portal mitra bukan bagian implementasi referral ini.

## Pengelolaan cabang dan admin cabang — 1 Desember 2026

- Menu **Manajemen cabang** di `/platform/branches` menyediakan pencarian global, tambah cabang pada tenant terpilih, ubah nama/zona waktu, arsip/pulihkan, serta riwayat pengelolaan. Tenant tujuan dicari dari sumber server dan tidak dapat dipindahkan lewat perubahan profil. Pembuatan mengikuti entitlement dan kuota tenant, termasuk cabang arsip; pemilik otomatis mendapat membership/peran admin cabang baru.
- Arsip mempertahankan seluruh data, peran, dan keanggotaan; cabang dikeluarkan dari konteks operasional serta menu publik/QR. Shift aktif, pesanan belum selesai/belum dibayar, permintaan QR menunggu, dan cabang aktif terakhir menghalangi arsip. Undangan yang belum diterima dicabut saat arsip dan tidak hidup kembali saat pemulihan. QR yang tidak dicabut secara eksplisit kembali berlaku setelah cabang dipulihkan.
- Zona waktu tidak dapat diubah setelah ada pesanan, shift, atau cashflow, termasuk melalui profil cabang milik admin biasa. Aturan ini mencegah histori rekap bergeser. Nama/profil lain tetap dapat disesuaikan sesuai izin yang ada.
- Halaman child `/platform/branches/{id}/admins` menyediakan anggota cabang, penugasan/cabut hak admin, serta undangan admin bertoken tujuh hari. Pemilik dan akun Super Admin dilindungi; target penugasan harus anggota cabang yang sama. Pencabutan mempertahankan akun/membership dan peran lain; jika tidak ada peran lain pengguna menjadi staf. Hak admin cabang tidak memberikan akses Super Admin.
- Calon admin baru dapat login/mendaftar dengan email tujuan lalu menerima undangan melalui alur V2. Token hanya disimpan sebagai hash, penerima harus cocok, kuota/langganan diperiksa ulang, dan pengundang harus masih Super Admin. Link ditampilkan sekali untuk disalin/dibagikan; pengiriman email otomatis belum tersedia. Undangan biasa tidak dapat meminta jalur admin platform dengan payload tambahan.
- Event pengelolaan menyimpan actor, waktu, before/after, dan alasan. Raw token tidak masuk audit. Tabel desktop bernomor/pagination dan accordion mobile memakai aksi/izin yang sama; menu induk tetap aktif pada child admin. Data demo lama tetap tersedia untuk mencoba halaman ini.
- Migrasi tambahan sudah diterapkan melalui Herd. Gerbang server: **95 lulus, 2 dilewati, 1.207 asersi**; TypeScript/build/Pint lulus. Browser nyata lulus untuk tambah/ubah cabang → undangan diterima → cabut/beri admin → arsip/konteks ditolak → pemulihan/audit. Ada 13 screenshot kedua tema pada 390/768/1440px di `docs/screenshots/platform-branches`; fixture sintetis dibersihkan.
- Regresi browser POS/shift/QR juga lulus dengan API nyata, termasuk checkout, refund, cashflow, laporan, pesanan pelanggan, dan 72 tampilan responsif. Sisa Fase 10: referral, Sandbox, dan koreksi/refund sumber pembayaran langganan; akun pengguna global tidak dihapus lewat pengelolaan admin cabang.

## Cashflow platform Super Admin — 1 Desember 2026

- Menu **Cashflow platform** tersedia di `/platform/cashflow`, terpisah dari kas cabang. Ringkasan harian menampilkan pemasukan, pengeluaran, dan arus bersih menurut Asia/Jakarta. Angka ini bukan saldo rekening atau laba. Filter tanggal/cakupan dan pagination server 20 baris dipakai bersama oleh tabel bernomor dan accordion mobile. Pencarian menyaring daftar, bukan ringkasan harian.
- Pembayaran langganan dibaca langsung dari event `payment_verified`; tidak disalin menjadi ledger manual sehingga tidak ada proses sinkronisasi yang dapat mencatatnya dua kali. Data otomatis tidak mempunyai aksi koreksi/pembatalan cashflow. Verifikasi langganan dan kas platform tidak menulis kas cabang.
- Catatan manual mendukung pemasukan/pengeluaran, metode tunai/transfer, kategori operasional, waktu, dan catatan. Koreksi memvoid catatan lama dan membuat pengganti atomik; nominal lama dipertahankan. Pembatalan memerlukan alasan, petugas, dan waktu. Detail dapat menelusuri catatan sebelum/pengganti, termasuk yang berada pada tanggal berbeda. Tidak ada endpoint hapus fisik.
- Kunci pengiriman melindungi tambah/koreksi/pembatalan dari submit ulang. Retry tetap berhasil jika nama petugas berubah. Perubahan data pada kunci yang sama ditolak. Mutasi diserialkan bersama operasi billing yang sudah ada; uji stress MySQL lintas koneksi tetap menjadi gerbang rilis yang belum ditutup.
- Cakupan demo ditentukan server dari akun pembuat dan dipertahankan saat dikoreksi. Catatan demo serta pembayaran tenant demo dikecualikan secara default. Akun demo otomatis menampilkan cakupan demo sesudah menyimpan. Sandbox tetap pekerjaan terpisah yang belum tersedia.
- Migrasi ledger platform sudah diterapkan melalui Herd. Seeder platform lokal sudah diperbarui dan dijalankan: dua contoh modal Rp250.000 dan hosting Rp100.000, keduanya demo. Pengulangan seeder tidak menggandakan, mengubah password, atau menghidupkan kembali catatan yang dibatalkan/dikoreksi. Untuk melihatnya, aktifkan Sertakan data demo dan Terapkan filter.
- Gerbang akhir: **86 tes lulus, 2 dilewati, 1.143 asersi**; TypeScript/build/Pint lulus. Browser Herd/MySQL lulus untuk catat → koreksi → audit → batal, pemisahan demo, serta 12 screenshot 390/768/1440px × kedua tema di `docs/screenshots/platform-cashflow`. Fixture QA dibersihkan; contoh seeder dipertahankan.
- Sisa Fase 10: referral, CRUD cabang/admin platform, Sandbox, dan koreksi/refund sumber pembayaran langganan. Pembatalan catatan manual cashflow tidak membatalkan langganan atau mengubah laporan pembayaran. Estimasi kesiapan tetap sekitar 70%, dengan Fase 10 kini 6/10 poin pada penilaian berbobot.

## Navigasi child dan laporan langganan — 1 Desember 2026

- Menu induk aktif untuk path yang sama atau child dengan batas segmen `/`, termasuk `/products/new`, `/products/import`, dan `/products/{id}/edit`. Query/hash tidak mengubah induk aktif; menu yang namanya hanya mirip tidak ikut aktif. State aktif serta aria-current diterapkan pada sidebar cabang dan platform, juga pada drawer mobile.
- Menu **Laporan langganan** ditambahkan ke Super Admin menggunakan shell Materialize bersama. Halaman menyediakan filter maksimal 92 hari, zona waktu platform Asia/Jakarta, jumlah/nominal pembayaran terverifikasi, tenant pembayar, status langganan saat ini, tabel bernomor/accordion, pagination, dan CSV.
- Pembayaran direkap dari event `payment_verified` dengan waktu verifikasi dan snapshot nominal; perubahan paket tidak dihitung sebagai pemasukan. Status langganan ditampilkan sebagai kondisi saat ini, terpisah dari rentang pembayaran. Nilai laporan bukan MRR, laba, atau cashflow platform lengkap.
- Tenant milik akun demo dikecualikan secara default. Opsi Sertakan akun demo diberi label dan peringatan; CSV membawa cakupan yang sama. Sandbox belum diimplementasikan sehingga gerbang pengecualian Sandbox masih terbuka. Semua API/halaman hanya untuk Super Admin dan respons laporan memakai no-store.
- Indeks jenis/waktu event ditambahkan melalui migrasi Herd. Pengujian server membuktikan batas hari lokal, rentang tidak valid, izin, pengecualian demo, serta kesamaan CSV dan rekap. Regresi akhir: **81 lulus, 2 dilewati, 1.081 asersi**; TypeScript, build dan Pint lulus.
- Bukti navigasi serta laporan pada kedua tema dan desktop/mobile disimpan di `docs/screenshots/navigation-reports`. Tidak ada transaksi bisnis yang ditulis oleh browser milestone ini.

## Kontras tombol, nomor urut, dan pagination — 1 Desember 2026

- Tombol primer terisi pada tema terang memakai hijau #00880F dan teks putih tanpa mengubah ukuran. Tema gelap mempertahankan hijau terang dan teks charcoal. Hover tidak lagi mengubah Checkout nonaktif menjadi hijau gelap; kondisi nonaktif memakai warna netral yang terbaca. Token identitas #00AA13 dan tombol tonal tetap dipertahankan.
- Kolom No. ditambahkan pada daftar produk, kategori/subkategori, grup add-on, varian, anggota, merchant, master operasional, pesanan, permintaan QR, promosi, tautan menu, shift, cashflow, rekap harian, dan daftar Super Admin. Nomor berlanjut dari offset halaman dan muncul juga di accordion mobile; ID transaksi tetap terpisah. Pratinjau impor mempertahankan nomor baris sumber.
- ListPagination menyatukan navigasi, informasi halaman, loading, dan tampilan satu halaman. Angka halaman aktif memakai permukaan mint dan teks hijau yang kontras, termasuk saat hanya satu halaman. Ukuran navigasi ringkas agar pas pada ponsel.
- Daftar array yang sebelumnya belum dipaginasi memakai useArrayPagination: kategori/subkategori, add-on, varian, anggota, merchant, paket platform, serta pratinjau impor. Semua opsi relasi tetap tersedia bagi formulir; hanya baris tampilan yang dipotong. Halaman dikoreksi ketika array menyusut, dan pergantian kategori/subkategori mengembalikan halaman awal. Tidak ada perubahan API maupun data bisnis.
- Ukuran halaman mengikuti kontrak: produk 25; master/pesanan/shift/cashflow/promosi/QR 20; laporan dan tenant/audit platform 15. Daftar array memakai 10. POS dan menu publik juga memperlihatkan informasi pagination, termasuk satu halaman.
- Browser khusus memeriksa nomor kategori halaman 2/3 (11 dan 21), produk halaman kedua (26), keyboard, accordion, serta Checkout aktif/nonaktif pada kedua tema dan 390/1440px. Bukti 16 screenshot di `docs/screenshots/list-pagination`. Kontras teks tombol aktif diperiksa minimal 4,5:1. Regresi alur operasional nyata juga lulus untuk checkout, shift, refund, cashflow, promosi, laporan, dan pesanan QR, termasuk 72 tampilan responsif.
- Gerbang akhir: **79 tes lulus, 2 dilewati, 1.059 asersi**. TypeScript/build, pengujian pagination/kontras (16 screenshot), serta regresi operasional nyata lulus. Penanda halaman aktif diperiksa minimal 4,5:1 dan tidak memudar pada satu halaman. Fixture browser sintetis dibersihkan dan data demo dipertahankan.

## Paket dan aktivasi langganan Super Admin — 1 Desember 2026

- Placeholder `/platform` diganti ruang administrasi dengan shell Materialize yang sama. Sidebar menyediakan Langganan tenant, Paket langganan, serta Riwayat dan audit. Tabel desktop dan accordion mobile memakai sumber/aksi sama; pencarian tenant dan paginasi disediakan.
- Paket mendukung tambah/ubah/arsip, harga IDR, durasi periode, kuota cabang/pengguna/produk, uji coba, undangan staf, dan pemilihan default. Default tidak dapat diarsipkan; kuota paket yang digunakan dikunci agar hak pelanggan tidak berubah diam-diam. Pengarsipan mempertahankan langganan berjalan dan riwayat.
- Super Admin dapat mengaktifkan atau memperpanjang langganan setelah pemeriksaan manual bukti pembayaran. Harga/nominal dihitung server dan harga berubah ditolak. Paket aktif yang sama menambah tanggal berakhir; pergantian paket atau trial dimulai sekarang, dengan penjelasan di dialog. Pemakaian melebihi kuota tujuan ditolak. Langganan tanpa batas waktu tidak diperpanjang.
- Perubahan paket dan pembayaran disimpan sebagai event dengan petugas, waktu, snapshot sebelum/sesudah, referensi, serta nominal. Tidak tersedia endpoint hapus/ubah event. Kunci pengiriman mencegah aktivasi ganda; referensi pembayaran yang sama juga ditolak. Pembayaran platform tidak masuk cashflow cabang.
- Semua endpoint dan halaman dilindungi autentikasi serta flag Super Admin yang sudah menjadi kontrak V2. Admin cabang/staf tidak memperoleh akses. Migrasi tambahan diterapkan melalui Herd tanpa mengganti data lama.
- Seeder lokal `KasirAjaPlatformDemoSeeder` sudah dijalankan. Akun `demo.platform@kasiraja.test` / password awal `DemoPlatform2026!`, masuk melalui `/login`. Password akun lama dipertahankan; seeder tidak menaikkan hak akun lain. Seeder ini terpisah agar tidak mengubah fixture operasional.
- Gerbang browser Herd/Vite: tambah paket → pembayaran manual → langganan aktif lulus pada tenant sintetis. Matriks 390/768/1440px pada kedua tema menghasilkan 24 screenshot di `docs/screenshots/platform`. Fixture QA beserta event pembayaran dibersihkan setelah verifikasi. Tidak ada transaksi produksi yang dibuat.
- Gerbang akhir: **79 tes lulus, 2 dilewati, 1.059 asersi**. TypeScript, build dan Pint lulus. Perlindungan seeder serta penolakan perubahan harga/durasi paket sudah diverifikasi. Hasil visual tercatat di laporan kualitas.
- Tahap ini belum mencakup referral, koreksi/refund pembayaran platform, laporan agregat langganan, cashflow platform, CRUD cabang/admin platform, serta Sandbox. Riwayat audit pembayaran sudah tersedia, tetapi belum menjadi laporan keuangan lengkap. AI Waiter/cache terjemahan belum dihubungkan ke API; rekomendasi pay-as-you-go dan rancangan kuota tenant ada di [AI_MODEL_RECOMMENDATION.md](AI_MODEL_RECOMMENDATION.md).

## Konsistensi tombol dan pemolesan sidebar — 1 Desember 2026

- Tema terang memakai ukuran tombol Materialize yang sama dengan tema gelap. Override terang 44px/19px/bold dihapus; ukuran default bersama 38px/15px/500. Warna teks charcoal pada hijau primer mempertahankan keterbacaan teks normal.
- Logo sidebar diperkecil menjadi 120 × 72px, terpusat dalam area 100px. Scrollbar memakai jalur transparan, thumb membulat yang berubah saat hover/drag, dan bayangan batas gulir; reduced motion dihormati.
- TypeScript `npm run check` dan produksi `npm run build` lulus. Browser Herd/Vite memeriksa 390/768/1440px pada kedua tema, perpindahan cabang, logo, bendera, persistensi tema, reduced motion, serta kesamaan geometri/typografi tombol masuk. Bukti pada `docs/screenshots/header-preferences`.
- Perbandingan harga API resmi dan rancangan penghematan terjemahan/AI Waiter disimpan di [AI_MODEL_RECOMMENDATION.md](AI_MODEL_RECOMMENDATION.md). Kandidat awal GPT-6 Luna; belum diuji kualitas atau dihubungkan ke aplikasi.
- Milestone ini menyelesaikan pemolesan antarmuka. Manajemen paket/langganan Super Admin yang disebut sebagai tahap berikutnya belum diimplementasikan; AI Waiter, cache terjemahan database, dan Sandbox juga tetap terbuka. Tidak ada perubahan schema atau data merchant dalam milestone ini.

## Pemesanan QR, pelacakan status, dan seeder operasional — 1 Desember 2026

- Halaman pelanggan kini menyediakan pilihan varian/add-on, jumlah, keranjang, nama pemesan, catatan, dan pengiriman permintaan ke kasir. Server menghitung ulang harga, membatasi 20 baris/20 porsi per pilihan, menolak atribut harga palsu, dan memakai kunci idempotensi agar retry tidak membuat permintaan ganda. Perubahan harga meminta konfirmasi kembali sebelum pengiriman.
- `/customer-orders` menampilkan antrean cabang dalam tabel desktop atau accordion mobile, dengan filter status, paginasi, detail, penerimaan, serta penolakan beralasan. Penerimaan memerlukan shift aktif milik kasir, memvalidasi ulang harga/katalog/meja/stok, membuat satu pesanan belum dibayar, dan memotong stok dalam transaksi yang sama. Permintaan menunggu/ditolak tidak memotong stok atau mencatat uang. Pembayaran dan proses dapur memakai layar Pesanan yang sudah ada.
- Pelanggan mendapat tautan `/order-status/{token}` untuk permintaannya sendiri. Token diturunkan menggunakan HMAC server dan hanya hash yang dicari di database. Status memperlihatkan konfirmasi kasir, antrean/dapur, pembayaran, alasan penolakan, dan perubahan total. Pembaruan otomatis berjalan tiap 15 detik ketika halaman terlihat, dengan tombol Perbarui. Tautan status tetap bekerja setelah QR menu dicabut; data kasir/internal tidak dibuka.
- Batas kunjungan menu, foto, pengiriman pesanan, dan pelacakan diberi prefix terpisah. Uji browser menemukan penghitung bersama dapat menghabiskan batas pengiriman sebelum pesanan pertama; regresi khusus memastikan 12 kunjungan menu tidak menolak pengiriman pertama.
- `KasirAjaOperationalSeeder` ditambahkan dan **sudah dijalankan** di database lokal. Seeder default memanggilnya pada local/testing. Dua cabang demo berisi sembilan produk, tiga kategori, varian/add-on, masing-masing enam meja/tiga pelanggan, resep, bahan/kemasan, stok/mutasi, promosi, tujuh pembayaran historis, shift riwayat/aktif, pengeluaran operasional, QR, serta permintaan pelanggan contoh. Seeder mempertahankan data lama, password yang sudah ada, saldo terpakai, dan status transaksi; tes menjalankannya berulang kali tanpa duplikasi.
- Akun untuk mencoba: `demo.operasional@kasiraja.test`, password awal `DemoKasirAja2026!`. Login akun ini dan 16 screenshot dataset telah diverifikasi. Panduan dan perintah ulang ada di [DEMO.md](DEMO.md).
- Gerbang browser lulus untuk alur permintaan QR → penerimaan kasir → pembayaran → status pelanggan, serta 72 kombinasi halaman/viewport/tema. Fixture QA dibersihkan dan data demo dipertahankan. Hasil akhir Laravel, TypeScript, build, dan screenshot dicatat pada [UI_QUALITY_REPORT.md](UI_QUALITY_REPORT.md).
- Gerbang akhir: **74 tes lulus, 2 dilewati, 1.011 asersi**. TypeScript dan build lulus tanpa peringatan ukuran chunk. Terdapat 81 screenshot alur operasional/pelanggan serta 16 screenshot dataset demo. Seeder operasional maupun default berhasil diuji berulang, termasuk login demo nyata. Tidak ada blocker pada pemesanan QR dan data demo ini.
- Diskon/voucher pada alur QR belum tersedia; pelanggan yang ingin promosi memesan langsung melalui POS kasir. Pembayaran daring, refund parsial, AI Waiter, terjemahan AI/database, dan Super Admin/Sandbox tetap di luar milestone ini. Keputusan kredensial AI yang sudah ditanyakan belum diterima.

## Publikasi menu pelanggan dan QR cabang/meja — 1 Desember 2026

- Menu **Menu pelanggan** ditambahkan pada kelompok Pelanggan & Promosi. Pengelola dengan izin `merchant.settings.manage` dapat mempublikasikan katalog cabang, memberi nama tautan, memilih meja aktif, menampilkan/menyalin tautan, mengunduh QR SVG, dan mencabut tautan. Maksimal 100 tautan aktif per cabang. Daftar desktop memakai tabel; mobile memakai accordion dan aksi yang sama.
- `/menu/{token}` dapat dibuka tanpa login. Halaman menampilkan cabang/meja, kategori, kartu produk, pencarian, anggaran per item, paginasi, serta pilihan varian/add-on untuk perkiraan harga. Palet, logo proporsional, bendera, dan pertukaran tema langsung memakai komponen aplikasi yang sama. Filter anggaran memakai harga dasar; perbedaan varian/add-on dijelaskan di halaman.
- Publikasi berlaku untuk seluruh produk aktif, kategori aktif, dan ketersediaan cabang saat ini. SKU, harga pokok, staf, pelanggan, dan identitas tenant tidak dikirim ke API publik. Foto dibaca melalui endpoint token khusus yang memeriksa ulang publikasi dan ketersediaan produk. File katalog privat tidak dibuka secara umum.
- Token acak 256 bit disimpan sebagai hash untuk pencarian dan ciphertext terenkripsi untuk pengelola yang perlu mencetak ulang QR. QR dibuat di server menggunakan library yang sudah terpasang, tanpa mengirim tautan ke layanan QR eksternal. Pencabutan, arsip meja, atau langganan berakhir membuat akses publik tidak tersedia. Respons menu/foto memakai no-store; halaman memakai no-referrer dan noindex.
- Migrasi `public_menu_links` diterapkan melalui Herd pada MySQL. Tes memeriksa akses tamu, token, pencabutan, filter nominal presisi, jadwal langganan, arsip meja, izin pengelola, pilihan meja lintas cabang, dan foto publik. Regresi Laravel: **69 lulus, 2 dilewati, 921 asersi**. TypeScript dan build lulus.
- Browser nyata memeriksa publikasi QR, gambar QR berhasil dimuat, halaman tamu terpisah tanpa sesi kasir, filter anggaran, pilihan produk, serta pencabutan. Matriks diperluas menjadi 60 tampilan halaman dalam kedua tema. Bukti ada di `docs/screenshots/cash-desk`; rincian akhir pada [UI_QUALITY_REPORT.md](UI_QUALITY_REPORT.md).
- Gerbang akhir lulus: 60 tampilan halaman, enam dialog, dan dua posisi sidebar menghasilkan 68 screenshot. Pembersihan seluruh fixture sintetis berhasil pada pengulangan akhir. Tidak ada kesalahan JavaScript atau overflow horizontal. Vite pengujian sudah dihentikan; build produksi tersedia di Herd. Tidak ada blocker pada cakupan katalog publik/QR ini.
- **Cakupan tahap ini adalah katalog publik dan QR.** Pemesanan langsung dari halaman pelanggan, token status pesanan pelanggan, serta AI Waiter belum diimplementasikan. Pelanggan diarahkan untuk memesan dan membayar melalui kasir; tidak ada tombol checkout semu. Terjemahan AI/database tetap menunggu keputusan kredensial yang sudah ditanyakan sebelumnya. Modul Super Admin/Sandbox juga masih terbuka.

## Header proporsional, bendera, dan tema langsung — 1 Desember 2026

- Logo sidebar diperkecil dari 180 × 108 menjadi area 136 × 82 piksel, tetap utuh serta di tengah header setinggi 112 piksel. Logo autentikasi tidak diubah.
- Pemilih cabang di navbar diganti dengan tombol ringkas: ikon toko, keterangan Cabang aktif, nama cabang, dan chevron. Menu menampilkan cabang yang disediakan konteks server, zona waktu, serta tanda cabang terpilih. Pergantian tetap menggunakan endpoint konteks terverifikasi; kesalahan pemuatan ditampilkan sebagai alert.
- Pilihan bahasa memakai SVG bendera Indonesia/Inggris pada desktop dan ponsel. Nama bahasa tetap ditampilkan dalam menu. Terjemahan header serta kelompok sidebar mengikuti pasangan teks yang sudah ada; nama cabang pengguna tidak diubah.
- Tema Sistem dihapus dari navbar, formulir preferensi, store, dan bootstrap halaman. Tombol matahari/bulan langsung menukar terang/gelap. Pilihan disimpan di localStorage. View Transition memberi crossfade singkat dan pergeseran tiga piksel; browser tanpa dukungan atau preferensi reduced motion memakai pertukaran langsung. Pilihan lama `system` dimigrasikan ke terang.
- `header-preferences.mjs` memakai fixture sintetis untuk memeriksa pindah cabang, bendera dan label, locale Indonesia/Inggris, kedua tema, persistensi setelah reload, reduced motion, proporsi logo, dan overflow pada 390/768/1440 piksel. Dua belas screenshot ada di `docs/screenshots/header-preferences`.
- Gerbang penyesuaian header lulus: TypeScript, build, 65 tes Laravel (2 dilewati, 870 asersi), pengujian interaksi formulir/navigasi, serta 16 tampilan login/registrasi dalam kedua tema. Bundle utama 467,43 kB tanpa peringatan ukuran chunk. Screenshot header dan autentikasi diperbarui dengan logo serta kontrol terbaru.
- **Terjemahan AI dan cache database belum diimplementasikan.** Tidak ditemukan API key OpenAI yang tersedia di lingkungan/proyek. Pertanyaan penyiapan kredensial secara aman sudah diajukan dan menunggu jawaban pengguna. Skill `openai-platform-api-key` mewajibkan keputusan kredensial sebelum implementasi API. Tidak ada secret yang dibuat, tidak ada panggilan AI, dan tidak ada data merchant yang dikirim keluar. Tahap ini belum memenuhi permintaan terjemahan otomatis seluruh aplikasi.

## Navbar, sidebar, dasbor, dan laporan nyata — 1 Desember 2026

- Pencarian fitur desktop/mobile dihapus. Pemilih **Cabang aktif** dipindahkan ke navbar dengan konteks server yang sama. Pada ponsel, tombol bahasa disembunyikan dari navbar agar nama cabang mendapat ruang; pengaturan bahasa tetap tersedia melalui pengaturan tampilan akun.
- Dua logo terbaru disalin kembali dari sumber pengguna. URL aset diberi versi untuk menghindari cache logo lama. Logo sidebar dibesarkan menjadi area 180 × 108 piksel, utuh dan terpusat secara horizontal/vertikal dalam area merek. Sidebar dibagi menjadi Ringkasan, Transaksi, Katalog & Stok, Pelanggan & Promosi, dan Administrasi. Grup kosong tidak ditampilkan sesuai izin. Padding bawah menu 72 piksel memberi ruang setelah item terakhir ketika sidebar digulir.
- Permukaan putih/abu terang tetap dominan, dengan aksen hijau terbatas pada aksi dan status. Menu aktif memakai mint tonal. Tombol utama hijau pada tema terang memakai teks putih 19 piksel/700 agar memenuhi kriteria teks besar; teks kecil tonal memakai hijau gelap. Tema gelap tetap memakai teks gelap pada aksen hijau terangnya.
- Dasbor contoh dan grafik fixture dihapus. `/dashboard` kini menampilkan pembayaran diterima, refund, penjualan bersih, jumlah pembayaran, pesanan belum dibayar hari ini, shift aktif, persediaan habis, grafik tujuh hari, cashflow hari ini, serta pesanan terbaru dari data cabang.
- `/reports` menyediakan rentang tanggal maksimal 92 hari, ringkasan, grafik, rekap harian, rincian metode pembayaran, paginasi, dan ekspor CSV. Tabel harian berubah menjadi accordion mobile. Laporan serta CSV memerlukan izin `merchant.settings.manage`; dasbor memakai izin operasional POS. Semua kueri dibatasi cabang aktif yang diverifikasi server.
- Penjualan dilaporkan menurut `paid_at`, refund menurut `reversed_at`, dan cashflow menurut `occurred_at`, memakai batas hari zona waktu cabang yang dikonversi ke UTC. Potongan memakai snapshot pesanan. Cashflow membaca ledger satu kali dan mengabaikan catatan dibatalkan; saldo awal shift tidak dihitung sebagai pemasukan. Penjualan bersih bukan laporan laba. Refund hari berikutnya tidak menulis ulang penjualan hari sebelumnya.
- Indeks cabang/tanggal pembayaran dan refund diterapkan di MySQL melalui Herd. Tes Laravel: **65 lulus, 2 dilewati, 870 asersi**. TypeScript dan build lulus. Pengujian interaksi lulus setelah mengganti pencarian fitur dengan navigasi dan cabang navbar. Rincian bukti browser terbaru ada di [UI_QUALITY_REPORT.md](UI_QUALITY_REPORT.md).
- Gerbang akhir browser lulus untuk 48 tampilan, lima dialog, serta awal/akhir sidebar mobile: 55 screenshot. Angka dasbor/laporan/cashflow/CSV cocok, tidak ada overflow horizontal atau kesalahan JavaScript, dan fixture pengujian dibersihkan. Tidak ada blocker pada milestone ini.
- Cakupan berikutnya tetap halaman pelanggan/QR dan AI Waiter serta Super Admin/Sandbox. Laporan produk terperinci, laba/HPP, dan ekspor Excel laporan belum termasuk rekap harian ini.

## Logo, palet KasirAja, dan promosi POS — 1 Desember 2026

- Dua PNG yang diberikan pengguna menggantikan aset logo terang/gelap. Logo ditampilkan utuh dengan `object-fit: contain`, tanpa pembesaran dan pemotongan lama. Tinggi area merek disesuaikan; breakpoint logo formulir autentikasi disamakan dengan kolom cover agar tidak muncul dua logo pada tablet.
- Palet pengguna menggantikan ungu default Materialize. Tema terang memakai primer `#00AA13`, hover `#00880F`, mint `#E5F7E7`, halaman putih, kartu `#F7F7F7`, teks `#1C1D1D`/`#686868`, dan semantik merah/oranye/biru sesuai panduan. Tema gelap mengadaptasinya ke latar hitam/navy dan aksen hijau terang. Struktur, radius, jarak, field, dan dialog Materialize dipertahankan. Detail token ada di [BRAND_THEME.md](BRAND_THEME.md).
- `/discounts` dan `/vouchers` menyediakan daftar/pencarian/paginasi, tambah, ubah, arsip/pulihkan, status aktif, nominal/persentase, minimum pembelian, maksimum potongan, jadwal zona waktu cabang, serta kuota. Desktop menggunakan tabel dan mobile menggunakan accordion dengan aksi yang sama. Akses pengelolaan memerlukan `merchant.settings.manage`.
- POS menyediakan pilihan diskon atau kode voucher dan pratinjau total dari server sebelum checkout. Potongan dihitung dalam sen, persentase dibulatkan ke bawah, dan potongan dibatasi subtotal serta batas nominal. Pesanan menyimpan subtotal/potongan/snapshot nama promosi; cashflow, refund, dan shift memakai nilai bersih yang dibayar. Pesanan lama tanpa promosi tetap dapat dibaca.
- Satu promosi berlaku untuk seluruh subtotal, tanpa penumpukan diskon/voucher. Kuota terpakai saat pesanan dibuat, termasuk pesanan belum dibayar, dan tidak dikembalikan oleh pembatalan/refund. Aturan ini tampil di formulir pengelola. Promosi per produk, poin loyalitas, dan kuota per pelanggan belum termasuk milestone ini.
- Migrasi diterapkan melalui Herd pada MySQL lokal. Pengujian server: **62 lulus, 2 dilewati, 827 asersi**. TypeScript dan build lulus. Browser nyata memverifikasi CRUD promosi, checkout voucher, refund, dan dua permintaan checkout voucher berkuota satu: tepat satu berhasil dan satu ditolak. Fixture sintetis dibersihkan setelah pengujian.
- Pemeriksaan visual operasional mencakup enam halaman × tiga viewport × dua tema, yaitu 36 tampilan dan lima screenshot dialog. Bukti di `docs/screenshots/cash-desk`; perbandingan komponen sumber tetap tersedia di `docs/screenshots/materialize`. Hasil autentikasi dan pemeriksaan akhir dicatat di [UI_QUALITY_REPORT.md](UI_QUALITY_REPORT.md).
- Login/registrasi juga lulus pada 390/768/1024/1440 piksel dalam kedua tema. Enam belas screenshot memeriksa varian logo, proporsi, token warna, dan overflow; tersedia di `docs/screenshots/brand-theme`. Total bukti baru 57 screenshot. Tidak ada blocker pada milestone logo, tema, dan promosi ini.
- Berikutnya: dasbor/laporan dari transaksi nyata, halaman pelanggan dan AI Waiter, serta modul Super Admin/Sandbox. Impor food-pos dan QR dinamis tetap di luar paket rilis ini.

## POS, pesanan, shift, dan cashflow persisten — 1 Desember 2026

- `/pos` menggantikan pratinjau dengan katalog cabang aktif, pencarian nama/SKU/barcode, filter kategori, foto privat, varian, add-on, keranjang, dan checkout. Harga efektif cabang dihitung ulang server, disimpan sebagai snapshot, dan perubahan harga meminta konfirmasi kembali. Kunci checkout mencegah pesanan ganda pada pengiriman ulang.
- Pembayaran tunai menghitung kembalian; transfer dan QRIS statis memakai konfirmasi penerimaan manual. Pesanan dapat disimpan belum dibayar dan dilunasi pada shift berikutnya. Metode dan status pembayaran disimpan terpisah. `/orders` menyediakan detail, urutan status, pembatalan, dan pengembalian penuh sesuai izin. Pengembalian sebagian belum tersedia.
- Checkout mengurangi bahan/kemasan berdasarkan resep cabang dan menyimpan mutasi stok. Pembatalan atau refund memulihkan jumlah dari snapshot resep asli, termasuk ketika resep kemudian berubah. Produk bertipe resep/bundle tanpa resep aktif ditolak. Produk retail tanpa resep tidak mempunyai pelacakan stok produk mandiri.
- `/shifts` mendukung buka, tutup, dan ganti shift atomik; satu shift aktif per kasir per cabang. Saldo awal, mutasi per metode, kas fisik, selisih, dan ringkasan penutupan disimpan. Pembayaran pesanan lama masuk ke shift penerima pembayaran, sehingga ringkasan shift yang sudah ditutup tetap utuh.
- `/cashflow` mendukung pemasukan/pengeluaran, koreksi sebagai pengganti catatan, dan pembatalan beralasan. Catatan shift tertutup tidak dapat diubah. Penjualan dan refund dicatat otomatis satu kali serta dilindungi dari perubahan manual. Batas hari mengikuti zona waktu merchant. Uang dihitung dalam satuan sen, stok dalam satuan 1/10.000.
- API memverifikasi konteks merchant dan izin Spatie untuk katalog POS, pencarian relasi, daftar/detail pesanan, pembayaran, refund, shift, dan cashflow. Foto produk dapat dibaca kasir terverifikasi; harga pokok tetap tidak diberikan oleh API POS. Refund pembayaran memerlukan izin pengelola.
- Migrasi kas dan pesanan diterapkan pada MySQL lokal melalui Herd. Checkout, uang kurang, stok kurang, harga berubah, varian nol, add-on, idempotensi, pembayaran lintas shift, snapshot refund, isolasi merchant, dan penolakan refund tanpa izin mempunyai tes regresi. Bukti browser dan visual dijelaskan di [UI_QUALITY_REPORT.md](UI_QUALITY_REPORT.md).
- Gerbang milestone lulus: `herd php artisan test --compact` mencatat 60 tes, 58 lulus, 2 dilewati, dan 759 asersi; `npm run check` dan `npm run build` lulus. Dua tes autentikasi dua faktor mengikuti fitur Fortify yang belum diaktifkan. Modul POS, pesanan, dan kas dimuat per halaman; bundle utama 468,44 kB dan build tidak lagi memberi peringatan ambang 500 kB.
- Browser nyata lulus untuk seluruh alur kas/POS di atas serta 24 kombinasi halaman, viewport, dan tema. Sebanyak 28 screenshot tersimpan di `docs/screenshots/cash-desk`. Pembersihan tenant sintetis berhasil. Tidak ada blocker pada cakupan milestone ini; uji konkurensi MySQL lintas koneksi dan pemeriksaan aksesibilitas menyeluruh belum dijalankan.
- Cakupan lanjutan masih terbuka: diskon/voucher, dasbor dan laporan transaksi nyata, QR pelanggan/AI Waiter, serta modul Super Admin dan Sandbox. Impor food-pos dan QR dinamis tetap di luar paket rilis ini. Dasbor saat ini masih menandai data contoh dengan jelas.

## Sinkronisasi ukuran dan halaman pelengkap, 1 Desember 2026

- Ukuran tampilan disamakan dengan SCSS Vue full version. Kartu dan dialog memakai radius 10 piksel, field 8 piksel, padding formulir 20 piksel, baris tabel 50 piksel, dan header tabel 64 piksel. Warna header, bayangan, dan penekanan teks mengikuti variabel tema Materialize.
- Login serta registrasi memakai delapan aset ilustrasi dan mask yang dirujuk source Vue full version. Pembagian halaman cover mengikuti kolom 8/4 mulai breakpoint md.
- Grafik dasbor mengikuti tema aktif dengan latar transparan. Merchant serta akun menampilkan status pemuatan. Pesan hasil simpan akun memakai status sukses atau kesalahan. Accordion direset ketika halaman operasional atau tingkat kategori berubah.
- Pemeriksaan visual diperluas menjadi 21 halaman pada 390, 768, dan 1440 piksel dalam kedua tema. Matriks lengkap lulus untuk 126 tampilan, ditambah pemeriksaan dialog dan editor produk. Screenshot ada di docs/screenshots/materialize dan memakai fixture sintetis.
- TypeScript dan build lulus. Pemeriksaan interaksi mencakup pesan validasi, simpan, arsip, pembatalan, fokus dialog, pencarian fitur mobile, dan payload login. Penangkapan screenshot akun diulang setelah transisi tab selesai agar gambar menampilkan keadaan stabil.

## Penyesuaian desain 1 Desember 2026

- Halaman meja, bahan baku, kemasan, resep, pelanggan, kategori, subkategori, add-on, produk, staf, peran, dan pengaturan memakai Vuetify dengan tema default Materialize full version. Editor produk, varian, harga cabang, foto, serta impor menggunakan komponen yang sama.
- Dialog tambah, ubah, arsip, mutasi stok, varian, peran, dan akses staf memakai satu pola formulir dengan kontrol penutupan dan fokus keyboard. Sidebar menutup pada ponsel setelah menu dipilih. Pencarian fitur dapat digunakan di navbar dan dialog mobile.
- Gaya Bootstrap dan pengubah warna lama dilepas dari entry aplikasi. Login, registrasi, onboarding, undangan, serta pengaturan akun ikut diselaraskan agar halaman aktif memakai satu sistem komponen.
- Chrome melalui Herd dan Vite memeriksa 12 halaman pada 390, 768, dan 1440 piksel dalam kedua tema. Screenshot daftar, dialog, editor produk, serta komponen sumber tersimpan di docs/screenshots/materialize. Respons API pada pengujian visual bersifat sintetis.
- Pengujian interaksi lulus untuk validasi server, penyimpanan, arsip, pembatalan, batas fokus dialog, pencarian mobile, dan payload formulir login. Pest melalui Herd mencatat 46 lulus, 2 dilewati, dan 592 asersi. TypeScript dan build lulus. Registrasi komponen Vuetify dibatasi pada komponen yang digunakan sehingga bundle utama berada di bawah ambang peringatan 500 kB.
- Referensi gambar merender demo formulir vertikal, tabel dasar, dan dialog formulir dari source Vue full version dalam renderer uji terisolasi. Susunan field serta aksi disesuaikan dengan data KasirAja. Pengujian ini belum mencakup pemeriksaan aksesibilitas menyeluruh atau alur bisnis yang masih berupa pratinjau.

## Penyelarasan desain Materialize Vue

- Shell Bootstrap pada AdminLayout diganti dengan navigasi, app bar, menu tema dan akun berbasis Vuetify. Tema dan defaults diambil dari Materialize full version. Halaman merchant memakai VCard, VForm, VTextField, VSelect, VTable, dan accordion VExpansionPanels.
- Screenshot merchant tersimpan di docs/screenshots untuk tema terang dan gelap pada 1440 dan 390 piksel. Pengambilan memakai respons API sintetis. Sidebar desktop yang sempat tertutup saat navigasi sudah diperbaiki.
- Pemeriksaan TypeScript dan build berhasil. Build memberi peringatan ukuran bundle setelah komponen Vuetify ditambahkan.
- Migrasi tampilan halaman lainnya dan perbandingan screenshot dengan template full version masih terbuka.

## Mutasi stok bahan baku dan kemasan

- Bahan baku dan kemasan menampilkan saldo serta riwayat stok masuk dan keluar. Setiap mutasi menyimpan pengguna, waktu, alasan, satuan, dan saldo akhir. Saldo baru dimulai dari nol dan dapat diisi dengan mutasi saldo awal.
- Server menyimpan jumlah hingga empat desimal, menolak saldo negatif, dan menangani pengiriman ulang dengan kunci permintaan yang sama. Barang yang sudah dipakai dalam resep atau mutasi mempertahankan satuannya. Barang yang diarsipkan tetap memiliki riwayat.
- Migrasi diterapkan melalui Herd. Pest mencatat 46 lulus, 2 dilewati, dan 592 asersi. TypeScript dan build Vite lulus. Chrome menguji pencatatan dan tampilan saldo melalui accordion ponsel tema gelap serta tabel desktop tema terang dengan respons API sintetis.
- Pengurangan stok saat checkout dan pengembalian stok saat refund menunggu integrasi POS dan pesanan.

## CRUD operasional cabang

- Meja, pelanggan, bahan baku, kemasan, dan komponen resep memiliki migrasi, API, pencarian, paginasi, serta arsip dan pemulihan. API memeriksa cabang aktif dan izin. Komponen resep memvalidasi produk dalam tenant dan persediaan dalam cabang.
- Lima halaman memakai tabel di desktop dan accordion pada lebar di bawah breakpoint md. Tombol utama dan menu aktif memakai kuning neon pada tema terang, dengan permukaan navy pada tema gelap.
- Migrasi diterapkan ke database pengembangan melalui Herd. Pest melalui Herd mencatat 45 lulus, 2 dilewati, dan 569 asersi pada SQLite in-memory. Pemeriksaan TypeScript dan build Vite lulus.
- Chrome melalui Herd dan Vite menguji halaman meja pada 390, 768, dan 1440 piksel dalam tema terang dan gelap. Keenam kombinasi lulus untuk tampilan daftar dan pembukaan serta penutupan dialog dengan keyboard. Pengujian browser memakai respons API sintetis.
- Adopsi shell Materialize Vue, mutasi stok, POS, shift, pesanan, promosi, pelanggan QR dan AI Waiter, laporan, cashflow, serta modul Super Admin dan Sandbox masih terbuka.

**Catatan historis awal: saat bagian ini ditulis proyek berada pada Fase 4.** Status ini sudah digantikan ringkasan terkini di awal dokumen serta DEPLOY_READINESS.md; bukan status implementasi sekarang.

- Fase 0–2 mencapai gerbang visual untuk delapan halaman perwakilan. Layar tambah produk mengikuti pembagian informasi, harga, dan pengelompokan pada demo. Halaman peran menampilkan kartu, tabel pengguna, dan dialog izin contoh. Pengujian 64 kombinasi layar dan tema lulus, termasuk pemeriksaan fokus keyboard dan pilihan bahasa.
- Fase 3 dimulai. Registrasi dan login dapat melanjutkan onboarding. Onboarding menyimpan tenant, merchant perdana, dan membership dalam satu transaksi. Akun pemilik yang masih memiliki tenant dilindungi dari penghapusan.
- Pest lulus pada SQLite dan MySQL 8.4 terisolasi. Alur registrasi sampai dasbor lulus di Chrome dengan MySQL. MySQL Laragon pada port 3306 tetap perlu dijalankan untuk pengembangan lokal reguler.
- Dasbor, katalog, role, merchant settings, dan POS masih menggunakan fixture visual. Tugas berikutnya adalah pemilihan merchant berbasis membership, undangan pengguna, RBAC Spatie per merchant, entitlement, dan otorisasi Super Admin. Fase 4–12 masih tertunda.
- Git masih terdeteksi pada repository induk D:/project. Checkpoint V2 belum dibuat. File scaffolding lama masih ada setelah penghapusan fisiknya ditolak pada milestone sebelumnya.

## Pembaruan Fase 3

- MySQL lokal dapat diakses. Database kasiraja yang ditetapkan di konfigurasi dibuat dan seluruh migrasi diterapkan.
- Tenant baru menerima role admin pada merchant pertama. Spatie memisahkan role berdasarkan merchant_id. Pemilihan merchant disimpan di sesi dan dibatasi membership pada server. Super Admin memakai akses platform terpisah.
- Seeder lokal membuat tiga akun demo dan dua merchant. Seeder ulang mempertahankan akun serta kata sandinya. Chrome berhasil masuk dan keluar sebagai ketiga akun, menyimpan pilihan merchant Admin, serta membatasi akses Staff.
- Berikutnya ialah undangan pengguna, pengelolaan role dan permission dinamis, entitlement, serta penggantian fixture halaman merchant dengan data bisnis.

## Pengelolaan peran merchant

- Halaman /roles menggunakan data Spatie pada merchant aktif. Admin dengan izin roles.manage dapat membuat, mengubah, dan menghapus peran kustom melalui dialog Materialize.
- Server membatasi pemberian izin pada izin yang dimiliki pengelola. Role bawaan admin dan staff dilindungi. Role yang masih ditugaskan tidak dapat dihapus.
- Undangan, penugasan role ke pengguna dari UI, dan entitlement masih terbuka.


## Undangan dan penugasan awal

- Admin dapat memilih role Staff atau role kustom yang boleh didelegasikan, lalu membuat tautan untuk satu email di merchant aktif.
- Penerima masuk atau mendaftar dengan email tersebut dan menerima undangan. Membership dan role dibuat dalam satu transaksi. Token berlaku tujuh hari, hanya dapat digunakan sekali, dan undangan baru membatalkan tautan sebelumnya.
- Admin menyalin dan membagikan tautan. Pengiriman undangan otomatis lewat email belum tersedia.
- Sisa Fase 3 meliputi pengelolaan keanggotaan setelah undangan, perubahan peran anggota dari UI, subscription entitlement, dan pengujian penyelesaian fase.

## Pengelolaan anggota

- Halaman /staff menampilkan anggota dan peran merchant aktif. Admin dapat mengganti peran anggota atau mencabut akses setelah konfirmasi.
- Server mengunci perubahan pada merchant aktif, memeriksa kewenangan pengelola, dan melindungi pemilik tenant, peran Admin bawaan, akun platform, serta akun pengelola sendiri.
- Mencabut akses menghapus membership dan penugasan izin pada merchant tersebut. Akun pengguna tetap tersedia.
- Fase 3 masih berjalan. Entitlement paket dan penegakan batas langganan adalah bagian berikutnya.

## Entitlement paket

- Tenant baru mendapat trial dari paket default. Migrasi memberi tenant yang sudah ada langganan aktif tanpa tanggal kedaluwarsa.
- Halaman /staff menampilkan pemakaian dan batas pengguna unik per tenant. Server melindungi pembuatan dan penerimaan undangan dengan entitlement dan kuota, termasuk undangan yang dibuat sebelum kuota penuh.
- Undangan belum mengambil slot hingga diterima. Anggota yang sama di beberapa merchant tetap memakai satu slot. Langganan tidak aktif memblokir undangan tetapi akses daftar anggota dan data yang sudah ada tetap tersedia.
- Fase 3 masih berjalan. Penambahan merchant mandiri dan kuota merchant masih perlu diselesaikan. Pengelolaan komersial paket, invoice, dan pembayaran tetap mengikuti Fase 10.

## Pembuatan merchant mandiri

- Pemilik tenant dapat membuka /merchants untuk melihat cabang, kuota paket, dan membuat merchant. Sumber tenant berasal dari konteks merchant aktif dan kepemilikannya diperiksa di server.
- Pembuatan merchant, membership pemilik, dan role Admin dilakukan dalam satu transaksi. Merchant baru langsung aktif. Lock tenant memastikan pembuatan serentak memakai kuota yang sama.
- Migrasi kuota merchant diterapkan ke MySQL lokal. Batas awal paket adalah tiga merchant. Tenant di atas kuota atau dengan langganan tidak aktif tetap dapat melihat cabang yang sudah ada.
- Fase 3 masih berjalan. Pengaturan merchant berbasis database dan pengujian isolasi akhir masih terbuka sebelum katalog Fase 4.


## Profil merchant dan penutupan SaaS Core

- Profil merchant aktif terhubung ke MySQL. Pengguna berizin dapat menyimpan nama, zona waktu, alamat, dan kontak.
- Update menolak ID merchant dari tenant lain dan ID cabang yang sudah tidak aktif. Pengujian mencakup dua tenant independen.
- Fase 3 ditutup untuk autentikasi, onboarding, pengelolaan merchant, membership, RBAC, dan kuota merchant serta pengguna. Aturan pembayaran, inventori, QR, struk, dan AI masuk fase domain masing-masing.
- Langkah berikutnya adalah Fase 4 — Katalog. Mulai dari kategori dan subkategori yang terisolasi per merchant, kemudian produk, varian, dan add-on.


## Katalog kategori dan subkategori

- /categories dan /subcategories kini memuat data MySQL. Kategori dimiliki tenant dan tersedia pada merchant aktif yang berizin. Perubahan membutuhkan izin products.categories.manage.
- Klasifikasi dibatasi dua tingkat, memiliki kode stabil, nama Inggris opsional, dan urutan. Duplikasi nama pada induk yang sama serta relasi lintas tenant ditolak.
- Arsip menyembunyikan kategori beserta turunannya dari daftar aktif. Halaman pengelolaan tetap menampilkan arsip dan memungkinkan pemulihan.
- Fase 4 masih berjalan. Pekerjaan berikutnya adalah produk persisten, pemilih klasifikasi pada produk, varian, dan add-on. Filter POS, QR, cache offline, impor, dan snapshot laporan menunggu fase modul terkait.

## Produk dasar

- Daftar dan formulir produk memakai MySQL. Produk dasar mencakup nama, SKU, barcode, deskripsi, jenis, harga jual, harga pokok, klasifikasi, dan status aktif.
- Produk berbagi katalog dasar dalam tenant. Akses tulis memerlukan izin catalog.manage pada merchant aktif. Daftar mendukung pencarian, pagination, dan filter kategori induk atau subkategori.
- Produk menyimpan satu referensi klasifikasi. Formulir mengosongkan subkategori ketika kategori utama berubah. Produk yang terhubung ke arsip tetap muncul di daftar pengelolaan dan dapat direklasifikasi.
- Paket awal membatasi total produk per tenant. Kuota diperiksa dalam transaksi. Fase 4 masih berjalan. Varian, add-on, dan harga atau ketersediaan per cabang belum terhubung.

## Varian produk

- Halaman ubah produk menampilkan daftar varian dari MySQL dan dialog tambah atau ubah. Varian menyimpan nama, SKU, barcode, harga opsional, dan status.
- Harga jual dan harga pokok kosong mengikuti produk induk. Nilai 0 tetap dianggap harga yang eksplisit. Produk nonaktif membuat variannya efektif nonaktif.
- SKU dan barcode diperiksa terhadap produk dasar serta varian pada tenant yang sama. Perubahan memerlukan akses katalog pada merchant aktif dan langganan aktif.
- Fase 4 masih berjalan. Grup add-on, penugasan add-on, harga dan ketersediaan per cabang masih terbuka. POS tetap menggunakan pratinjau.

## Grup add-on dan penugasan

- Halaman /add-ons mengelola grup yang dapat dipakai ulang, batas minimum dan maksimum pilihan, opsi, dan harga tambahan dua desimal.
- Halaman Ubah Produk dapat menugaskan satu atau lebih grup tenant untuk produk. Grup atau opsi yang nonaktif dipertahankan. Grup nonaktif tidak dapat ditambahkan ke produk lain.
- Fase 4 masih berjalan. Harga dan ketersediaan per cabang masih terbuka. Pemilihan add-on pada transaksi POS dan menu QR belum terhubung.

## Harga dan ketersediaan per cabang

- Ubah Produk menyimpan harga jual opsional dan ketersediaan untuk merchant aktif. Daftar Produk menampilkan harga dan ketersediaan efektif cabang tersebut.
- Harga varian eksplisit tetap berlaku. Varian tanpa harga mengikuti harga jual produk di cabang, yang menggunakan harga dasar jika cabang tidak memasang override.
- Produk, klasifikasi, atau cabang yang nonaktif tetap dapat dikelola. Nilai efektif tersedia hanya jika seluruh kondisi aktif.
- Fase 4 masih berjalan. Unggah foto produk, thumbnail daftar, dan pemolesan layout katalog akan dikerjakan sebelum fase ini ditutup. POS dan menu QR belum membaca katalog efektif ini.

## Foto produk dan tampilan katalog

- Ubah Produk mendukung satu foto utama per produk dengan pratinjau, penggantian, dan penghapusan. File JPG, PNG, atau WebP sampai 5 MB dan 3200 × 3200 piksel dikonversi menjadi WebP.
- Daftar produk menampilkan thumbnail 240 piksel. Di layar kecil, SKU, kategori, dan status ditampilkan bersama nama produk agar harga serta tindakan tetap terlihat. Panel edit menggunakan gambar hingga 1280 piksel.
- File disimpan privat dengan akses katalog pada merchant aktif. Foto lama dihapus setelah penggantian berhasil.
- Fase 4 masih berjalan. Galeri beberapa foto, impor dan ekspor massal, serta penggunaan foto pada POS dan menu QR belum tersedia.

## Impor/ekspor CSV dan Laravel Herd

- Laravel Herd adalah URL development utama dengan PHP 8.4. Vite melayani aset saat development. Build Vite juga dapat disajikan oleh Herd tanpa server Vite.
- Daftar Produk menyediakan ekspor CSV dan halaman impor. Impor membuat hingga 100 produk baru per berkas, memakai kode klasifikasi tenant dan pratinjau per baris. Tahap simpan memvalidasi ulang data serta kuota dan memasukkan batch dalam satu transaksi.
- CSV mencakup data dasar produk serta kode dan nama klasifikasi. Format XLSX, perubahan massal produk yang sudah ada, antrean batch besar, dan galeri foto belum tersedia.

## Impor dan ekspor Excel

- Daftar Produk mendukung unduhan katalog dan template dalam CSV serta XLSX. Halaman /products/import mempertahankan alur pratinjau dan impor atomik hingga 100 produk.
- XLSX menerima satu sheet dengan header template. Barcode, SKU, dan kode klasifikasi diekspor sebagai teks agar nol awal barcode terjaga. Harga diekspor sebagai angka. Sel formula dan sel error ditolak saat impor.
- Ekspor XLSX dibatasi 5.000 produk. Gunakan CSV untuk ekspor yang lebih besar. Fase 4 masih berjalan. Pembaruan produk massal, antrean batch besar, dan galeri beberapa foto masih terbuka.

## Pembaruan harga massal

- Di Impor Produk, mode Perbarui Harga menerima CSV atau XLSX dengan header ekspor dan hingga 100 SKU. Pratinjau menampilkan harga jual dan harga pokok sebelum serta sesudah.
- Mode ini hanya memperbarui harga dasar produk. Harga cabang, varian, foto, dan klasifikasi tetap mengikuti data masing-masing. Harga pokok kosong mempertahankan harga pokok yang tercatat.
- Seluruh batch disimpan dalam satu transaksi setelah konfirmasi. Jika harga dalam batch berubah sejak pratinjau, server mengembalikan perbandingan terbaru dan meminta konfirmasi ulang.
- Fase 4 masih berjalan. Galeri beberapa foto dan pemrosesan batch besar di antrean masih terbuka sebelum Fase 5.

## Galeri foto produk

- Produk dapat menyimpan hingga delapan foto. Foto lama dimasukkan ke galeri dan tetap menjadi foto utama. Pemilihan foto utama langsung mengubah thumbnail katalog.
- Foto galeri dapat ditambahkan, diganti, atau dihapus tanpa mengubah data produk lain. Menghapus foto utama mempromosikan foto tersisa paling awal.
- Migrasi diterapkan di MySQL lokal. Alur lengkap diverifikasi melalui Herd dengan tenant sintetis yang dibersihkan setelah pengujian.
- Fase 4 masih berjalan. Pemrosesan batch besar melalui antrean masih terbuka sebelum Fase 5. POS dan QR belum menggunakan galeri.


## 3 Desember 2026 — Riwayat pelanggan dan pelayan AI Qwen

- Riwayat tamu menampilkan pesanan aktif saja; selesai/dibatalkan dibuang dari penyimpanan perangkat ketika status dibaca. Transaksi server tetap disimpan.
- Tombol riwayat luar disembunyikan bagi pelanggan login. Kartu Pesanan saya dapat ditekan untuk wizard. Endpoint sesi baru memeriksa cabang dan pelanggan pada setiap permintaan, termasuk bill dan pesanan kasir lama.
- Pelayan AI memakai katalog cabang aktif, menyaring ID rekomendasi, tidak membuat transaksi, dan menyediakan pencarian menu dari rekomendasi. Avatar robot hijau transparan tersedia di `public/ai-waiter.png`.
- Integrasi server Qwen Chat Completions dengan default `qwen4-max`, timeout, sanitasi kegagalan, pencatatan penggunaan tanpa prompt/data pelanggan/key, dan batas harian atomik per cabang. Pengaturan AI memerlukan `merchant.settings.manage`.
- Terjemahan nama/deskripsi menu pelanggan ke Inggris menggunakan cache terisolasi cabang/hash teks dan mempertahankan sumber ketika layanan gagal. Pengaturan server di `.env.example`, panduan `docs/AI-SETUP.md`.
- Migrasi `2026_12_03_012950_create_ai_services_tables` diterapkan melalui Herd. Tidak ada perubahan pada key provider atau data pembayaran cabang.

### Pengujian backend dan build

- `herd php artisan test --compact`: **184 tes, 182 berhasil, 2 skipped, 2870 assertions**.
- `npm run check`: lulus.
- `npm run build`: lulus; bundle utama 498.83 kB.
- PHP Pint dijalankan pada file yang berubah.
- Kasus baru mencakup penyaringan rekomendasi palsu, kegagalan provider tanpa bocoran, cache terjemahan, pembatasan kuota, wizard pelanggan sendiri/pelanggan lain, serta pesanan POS tanpa bearer publik.

### Gerbang visual

- Chrome melalui Herd/Vite: dua tema pada 390/768/1440 px lulus, tanpa overflow horizontal. Avatar dan state key belum tersedia diperiksa secara visual.
- Browser memverifikasi penghapusan riwayat tamu selesai dari storage dan penyembunyian tombol riwayat setelah login. Pemeriksaan interaksi tambahan lulus dengan respons sintetis: kirim pertanyaan → jawaban AI → tekan rekomendasi → pencarian menu; kartu Pesanan saya → wizard pesanan POS. Tidak ada page error.
- Bukti: `docs/screenshots/ai-history/waiter-{light,dark}-{390,768,1440}.png`.

### Batas verifikasi

API key sengaja belum dipasang sesuai permintaan. Respons provider diverifikasi dengan HTTP fake; percakapan langsung Qwen belum dijalankan. Pemilik perlu mengisi key/workspace Singapore, membersihkan cache konfigurasi, dan mengaktifkan Free Quota Only pada konsol provider bila ingin mencegah penggunaan berbayar setelah kuota gratis berakhir. Kuota gratis memiliki syarat akun/model dan masa berlaku; lihat sumber resmi di AI-SETUP.


## 3 Desember 2026 — Aktivasi API key AI

- Key pengguna ditemukan pada `.env.example`, dipindahkan ke `.env` aktif tanpa dicetak; nilai rahasia pada berkas contoh dikosongkan. Konfigurasi Laravel dimuat ulang melalui `herd php artisan config:clear`.
- AI global, pelayan, dan terjemahan aktif; model `qwen4-max`. Pengaturan cabang yang diperiksa mengaktifkan kedua fitur, batas 200 panggilan/hari.
- Verifikasi langsung provider: HTTP 200 dengan keluaran JSON valid.
- Verifikasi integrasi waiter pada fixture sintetis Ruang Rasa: HTTP 200, jawaban tersedia, satu rekomendasi katalog valid. Tidak mengirim data pelanggan.
- Tidak ada perubahan source bisnis; pengujian langsung menggantikan blocker key belum tersedia pada milestone sebelumnya.


## 3 Desember 2026 — Live chat AI dan bahasa otomatis

- Dialog pelayan diganti panel live chat di sisi kanan desktop dan panel responsif pada HP: header avatar/status, percakapan dua sisi, waktu pesan, indikator mengetik, rekomendasi produk yang dapat ditekan, dan composer tetap di bawah. Enter mengirim, Shift+Enter membuat baris baru; input IME tidak terkirim sebelum selesai. Pesan gagal dapat dikirim ulang, input dipertahankan. Pesan baru otomatis terlihat; percakapan tetap ada saat panel ditutup dan dibuka selama halaman yang sama.
- Jawaban mengikuti bahasa pesan terakhir, bukan locale UI. Riwayat pesan dikirim terbatas delapan pesan dan setiap pesan dipotong sesuai batas server. Pergantian cabang membersihkan percakapan dan mengabaikan respons lama.
- Terjemahan katalog publik sekarang diminta untuk kedua locale `id` dan `en`, menggunakan cache cabang yang ada. Sumber katalog tetap dipertahankan saat provider gagal. Pengaturan layanan terjemahan sudah aktif.

### Pengujian

- `herd php artisan test --compact --filter=SelfServiceTest`: 17 tes lulus, 282 assertions.
- `npm run check` dan `npm run build`: lulus; bundle utama 498.85 kB.
- PHP Pint: diterapkan pada Waiter dan tes terkait.
- Live provider pada fixture sintetis Ruang Rasa: pertanyaan Indonesia dengan locale UI Inggris menghasilkan jawaban Indonesia (HTTP 200); pertanyaan Inggris dengan locale UI Indonesia menghasilkan jawaban Inggris (HTTP 200). Terjemahan target `id` dan `en`: HTTP 200, masing-masing satu bidang valid. Tidak ada key atau data pelanggan dicetak/dikirim dalam probe.
- `tests/browser/ai-live-chat.mjs`: lulus pada tema light/dark, 390/768/1440 px, tanpa overflow dan page error. Memverifikasi kirim Enter, gelembung jawaban dua bahasa, percakapan setelah buka ulang, dan rekomendasi menuju pencarian produk. Respons percakapan browser sintetis; koneksi provider diverifikasi terpisah di atas.
- Bukti visual: `docs/screenshots/ai-live-chat/chat-{light,dark}-{390,768,1440}.png`; desktop light dan mobile dark telah diperiksa langsung.
- Blocker: tidak ada. Tidak menerapkan token streaming; indikator mengetik tampil sampai jawaban lengkap tersedia.


## 3 Desember 2026 — Deskripsi produk sebagai acuan AI waiter

- Melengkapi 50 produk katalog kafe dan 5 produk Ruang Rasa; verifikasi database: 55 produk aktif, 0 deskripsi kosong. Deskripsi mengikuti nama serta resep fixture yang tersedia; jenis bahan yang belum tercatat tidak ditebak. Empat teks fixture internal diganti dengan deskripsi untuk pelanggan.
- Sumber deskripsi disimpan pada data seeder kafe dan `loyalty-product-descriptions.json`. Seeder Cafe dan LoyaltyCheckout menggunakan deskripsi tersebut untuk data baru.
- `KasirAjaProductDescriptionsSeeder` hanya mengisi fixture milik akun demo yang dikenal, memeriksa SKU/nama/tenant, mempertahankan deskripsi pemilik yang sudah ada, dan memakai transaksi DB. Eksekusi pertama: 55 pembaruan; ulang: 0 pembaruan. Harga, stok, dan transaksi tidak berubah.
- AI memakai hingga 1600 karakter deskripsi sebagai acuan utama. Boleh memparafrasekan dan menyarankan pasangan menu tercatat; tidak boleh mengarang bahan, topping, teknik, ukuran, asal, gizi, kesehatan, atau sertifikasi. Pertanyaan di luar data diarahkan ke staf. Penjelasan produk berfokus pada deskripsi; harga disampaikan bila diperlukan dari angka katalog.
- Daftar yang dapat ditinjau: `docs/PRODUCT-DESCRIPTIONS.md`.

### Pengujian

- `herd php artisan test --compact --filter=SelfServiceTest`: 18 tes lulus, 287 assertions, mencakup pengiriman deskripsi di atas batas lama 400 karakter serta aturan pembatasan fakta.
- PHP Pint: lulus pada file berubah.
- Uji Qwen langsung pada fixture: HTTP 200, penjelasan Americano merujuk karakter kopi/deskripsi dan memberi pasangan Croissant; pertanyaan susu oat/sapi pada Kopi Susu dijawab belum tercantum dan diarahkan ke staf. Tidak mengirim data pelanggan.
- Perubahan hanya pada data/deskripsi, seeder, dan prompt server; komponen UI tidak berubah. Cache terjemahan memakai hash teks sehingga deskripsi baru diterjemahkan saat dibutuhkan.
- Blocker: tidak ada.


## 4 Desember 2026 — Akun staf, peran, izin tindakan, dan istilah Toko

- Mengganti alur Undang staf dengan pembuatan akun langsung (nama, email, kata sandi/konfirmasi, peran). Akun dan peran berada dalam satu menu dengan dua tab. `/roles` diarahkan ke `/staff?tab=roles`; undangan lama tetap kompatibel tanpa ditampilkan pada alur baru.
- Tersedia 85 izin dalam 22 kelompok fitur, termasuk tindakan CRUD yang ada, impor/ekspor, pembayaran, refund, split bill, verifikasi QRIS, shift, dan loyalitas. Editor menyediakan pencarian fitur serta pilih semua per kelompok; memilih tindakan juga menyertakan baca modul.
- Server menentukan izin dari controller/action dan konteks toko terverifikasi. Hak tindakan diperiksa kembali di transaksi/lock yang sudah ada. Otorisasi formulir produk dijalankan sebelum validasi dan diulang pada penyimpanan. Delegasi tidak boleh melebihi izin aktor; admin/pemilik/diri sendiri/super admin tetap dilindungi.
- Akun staf dapat diubah nama, email, kata sandi opsional, serta peran. Cabut akses menghapus keanggotaan/peran toko tanpa menghapus akun atau sejarah transaksi. Kata sandi di-hash; kuota paket dicek dalam transaksi dan tidak meninggalkan akun parsial saat gagal.
- Izin lama dijabarkan secara kompatibel. Editor mengembalikan tindakan eksplisit, sehingga perubahan tidak meninggalkan izin kelompok tersembunyi. `pos.use` tidak dijadikan dasar delegasi hak tambahan pada peran baru. Tidak ada migrasi yang menyebarkan hak pelanggan/penukaran hadiah kepada seluruh staf lama; pemilik memilih peran yang sesuai.
- Tombol tindakan katalog/pengaturan mengikuti izin di UI, termasuk atribut aksesibilitas pada tautan nonaktif. Penolakan API tetap berlaku meskipun URL/request dibuat langsung.
- Istilah antarmuka Cabang diganti Toko, menu menjadi Pengaturan toko, dan teks tab diringkas (Identitas toko, Kontak, Rekening, Pajak dan struk). Nama bisnis tersimpan dan identifier API/database tetap kompatibel.
- Dokumentasi fitur dan matriks: `docs/STORE-ACCESS.md`.

### Gerbang visual

- `tests/browser/staff-access.mjs`: lulus. Membuat peran melalui UI, membuat akun staf, login sungguhan memakai akun tersebut, melihat produk, tombol tambah/hapus nonaktif, serta DELETE langsung ditolak HTTP 403. Fixture akun dicabut aksesnya dan peran uji dihapus setelah pemeriksaan.
- Dua tema pada 390/768/1440 px lulus tanpa overflow horizontal atau page error. Screenshot akun dan editor peran tersimpan di `docs/screenshots/staff-access/`. Pemeriksaan langsung dilakukan pada accounts-dark-390 dan permissions-light-1440.
- Halaman Pengaturan toko diperiksa; bukti `docs/screenshots/staff-access/store-settings.png`.

### Peninjauan otomatis

Peninjauan awal meminta bukti jalur izin formulir produk. Bukti CatalogAccess → ActionPermissions dan pemeriksaan ulang Products::save/lockTenant diperiksa sebelum penerapan ulang disetujui. Usulan migrasi tambahan untuk hak pelanggan/penukaran seluruh staf lama ditolak; usulan tersebut tidak diterapkan, dan pemilik memilih akses melalui editor peran. Tidak ada blocker tersisa dari penolakan tersebut.


### Hasil gerbang akhir

- `herd php artisan test --compact`: **192 tes, 190 berhasil, 2 skipped, 2925 assertions**. Tambahan mencakup akun langsung, hash kata sandi, delegasi terbatas, isolasi toko, baca produk tanpa hak menulis, ubah identitas/kata sandi, perlindungan pemilik, kuota, pencabutan akses, dan konsistensi izin refund pada pengiriman ulang.
- `npm run check`: lulus.
- `npm run build`: lulus tanpa peringatan ukuran; editor izin dimuat terpisah, bundle utama **495.53 kB**.
- PHP Pint diterapkan pada kontrol akses, migrasi, dan tes yang berubah.
- Migrasi `2026_12_04_000001_expand_store_action_permissions` diterapkan pada lingkungan lokal. Tidak ada migrasi tambahan pemberian hak pelanggan/penukaran staf yang diterapkan.
- Blocker akhir: tidak ada.


## 4 Desember 2026 — Penyempurnaan wizard, dasbor, laporan, FAQ, dan tur

- Wizard pelanggan memakai panel perjalanan pesanan dengan judul kontekstual, ikon tiap tahap, konektor progres, warna tahap aktif, indikator lunas, dan animasi ikon/cincin yang halus. Tahap tetap ditentukan status server. Status batal, bukti ditolak, serta refund dibedakan; animasi menghormati `prefers-reduced-motion`.
- Tombol Riwayat pesanan dan kontrol header disejajarkan vertikal; header HP disusun dalam grid dengan akses bantuan. Pemeriksaan desktop membandingkan titik tengah riwayat dengan fullscreen (selisih di bawah 3 px).
- Dasbor dan laporan menampilkan empat metrik utama. Aktivitas toko, pesanan terbaru, stok, grafik, arus kas, metode pembayaran, dan rekap harian disusun ulang. Laporan memiliki pilihan cepat periode 7/30 hari dan filter tanggal yang lebih seimbang. Rumus/nilai laporan, API, dan izin tidak diubah.
- Catatan penjelasan statis pada laporan/pengaturan/pelanggan dipindahkan ke Pusat bantuan. Catatan pesanan yang diketik pelanggan, alasan penolakan, serta instruksi pembayaran yang diperlukan tetap dipertahankan.
- Pusat bantuan tersedia dari ikon tanda tanya pada header toko, menu pelanggan, dan pelacakan. Tersedia FAQ dengan pencarian dan kategori (pesanan, poin/voucher, kasir/toko, laporan, AI).
- Tur kontekstual menyorot bagian nyata pada halaman yang sedang dibuka: dasbor, laporan, pelacakan, katalog kasir/menu, produk, staf, meja, dan pengaturan. Tidak menjalankan transaksi atau membuka menu tanpa izin. Dapat dilanjutkan, kembali, selesai, atau ditutup dengan Escape; fokus keyboard dikembalikan ke tombol bantuan.
- Komponen bantuan dimuat secara terpisah. Tidak menambahkan dependensi eksternal, migrasi, atau perubahan data bisnis.

### Pengujian dan bukti

- `tests/browser/final-experience.mjs`: lulus pada tema light/dark dan viewport 390/768/1440. Memeriksa empat kartu metrik, header sejajar, seluruh tahap pelacakan, pembatalan/bukti ditolak, pengurangan animasi, pencarian/buka FAQ, tur sampai selesai, fokus kembali, serta Escape di HP. Tidak ada overflow horizontal atau page error.
- Wizard memakai respons sintetis; dasbor/laporan membaca fixture Ruang Rasa. Tidak membuat pembayaran atau mengubah pesanan toko.
- Bukti: `docs/screenshots/final-experience/` (wizard, dashboard, reports untuk enam kombinasi; faq.png, tour.png, tour-mobile.png). Screenshot mobile wizard/dashboard serta desktop report/FAQ/tur diperiksa langsung. Avatar bantuan, lebar filter tanggal, dan ketepatan sorotan tur diperbaiki setelah peninjauan visual.
- `herd php artisan test --compact`: **192 tes, 190 berhasil, 2 skipped, 2925 assertions**.
- `npm run check`: lulus.
- `npm run build`: lulus; bundle utama **495.95 kB**, bantuan dan wizard dimuat terpisah.
- Blocker: tidak ada.


## Promosi produk, struk digital, notifikasi dan panduan lengkap — 4 Desember 2026

### Milestone 1 — Gerbang visual dan interaksi
- Menu kasir/pelanggan memakai kartu bersama: gambar konsisten, kategori, badge promosi, deskripsi ringkas, harga/CTA sejajar, status stok dan jumlah keranjang. Tema terang/gelap, HP/tablet/desktop, serta reduced motion dipertahankan.
- Ikon Siap pada hero dan wizard diganti SVG tudung saji. Dialog bersama/chat persisten; backdrop dan Escape tidak menutup. Tur ditutup dengan X/Selesai. SweetAlert mengantre hasil aksi dan konfirmasi, dengan penutupan eksplisit.
- Pengujian visual sintetis: `tests/browser/store-experience.mjs`, 390/768/1440 pada kedua tema, tanpa overflow/page error. Bukti `docs/screenshots/store-experience/`; menu HP, kasir desktop dan wizard tablet ditinjau langsung. Ikon tambah kasir dan transisi FAQ → panduan diperbaiki setelah inspeksi.
- Status: selesai. Blocker: tidak ada.

### Milestone 2 — Promosi dan kompatibilitas
- Migrasi menandai template lama `rules_version=1`; pembuatan/perubahan template memakai versi 2 dan wajib tepat satu produk. Versi lama tidak otomatis diterapkan, tanpa mengubah expiry atau ketentuan voucher yang sudah terbit.
- Diskon versi 2 otomatis di kasir dan checkout mandiri/guest. Pilih penghematan terbesar per produk (ID terkecil jika seri); beberapa produk dapat memperoleh diskon berbeda. Satu voucher menggantikan semua diskon, tidak dapat ditumpuk.
- Komponen harga produk saja menjadi dasar. Nominal per unit, semua kuantitas target, maksimum per promosi/transaksi, minimum dari subtotal produk sasaran. Gratis produk satu unit; add-on/kemasan terpisah tetap dibayar.
- Snapshot/alokasi beberapa promosi disimpan di `sales_order_promotions`; kuota dipakai sekali per order, retry idempoten. Pembagian tagihan per item mengikuti alokasi produk; pajak dan poin mengikuti nilai setelah potongan.
- Pemilih voucher pelanggan disatukan; wallet mengelompokkan voucher milik pelanggan dan katalog tukar poin. Pengelolaan template voucher tetap satu halaman dengan sumber kode/tukar poin. Checkout menampilkan perbandingan voucher dengan diskon otomatis.
- `KasirAjaProductPromotionsSeeder` membuat empat contoh per toko hanya untuk owner `is_demo_account=true`, lokal/testing, idempoten. Sudah dijalankan pada fixture lokal; tidak mengaktifkan promosi pada akun nyata.
- Status: selesai. Blocker: tidak ada.

### Milestone 3 — Struk, notifikasi, shift dan panduan
- Endpoint struk lama mendukung `format=png|pdf` dan `download=1` dengan otorisasi toko/token/akun yang sama, hanya setelah lunas, cache private/no-store. PDF Dompdf, PNG GD dengan font Unicode; logo/identitas snapshot, rincian produk, pajak/potongan dan aturan poin tetap diterapkan. Cetak termal owner tetap tersedia.
- Pelanggan membuka pratinjau, unduh PNG/PDF, atau bagikan berkas melalui Web Share. Perangkat tanpa dukungan berbagi berkas mendapat unduhan PDF; pembatalan share bukan error.
- Lonceng menampilkan event pesanan mandiri/bukti pembayaran yang telah commit. Polling lima detik saat tab terlihat, pemulihan saat fokus, tanpa banjir popup historis, deduplikasi lintas tab, suara opt-in. Status dibaca tersimpan per pengguna/toko. Klik membuka detail Pesanan.
- Menu Pesanan pelanggan dihapus; URL SPA lama diarahkan ke Pesanan. Permintaan lama yang pending tetap dapat ditinjau melalui Pesanan; penerimaan/penolakan mengikuti izin pesanan server.
- Shift menampilkan penerimaan penjualan selama shift per Tunai/QRIS/Transfer, refund dan bersih; transaksi manual/saldo awal tidak masuk penjualan. Rekonsiliasi laci kas tetap terpisah. Aksi kosong cashflow menjadi `-`.
- FAQ pelanggan dan owner/staf dipisahkan. Tur per halaman dipertahankan. Checklist owner dari pendaftaran/toko, katalog, opsi meja/staf/promosi, buka shift, transaksi/verifikasi, selesai/struk, hingga tutup shift/laporan memakai data nyata. Progres/skipped tersimpan per owner/toko, dapat dilanjutkan; tidak membuat transaksi. Owner baru otomatis membuka panduan setelah onboarding. Pelanggan mendapat panduan lengkap alur pemesanan sendiri.
- Status: selesai. Blocker: tidak ada.

### Bukti pengujian akhir
- Regresi utama awal: 197 tes, 195 berhasil, 2 skipped, 3000 assertions.
- Tambahan pengujian guest otomatis, split per produk, keamanan dan idempotensi seed: cakupan StoreExperience + Loyalty 23/23 berhasil, 350 assertions.
- Pemeriksaan TypeScript/build dan regresi lengkap final dicatat setelah selesai di bawah.

- Regresi lengkap final: `herd php artisan test --compact` **199 tes, 197 berhasil, 2 skipped, 3025 assertions**.
- `npm run check`: lulus. `npm run build`: lulus; peringatan ukuran bundle utama 500,58 kB (157,82 kB gzip), bukan kegagalan build. Panduan dan notifikasi dimuat terpisah.
- Contoh struk sintetis PNG diperiksa langsung; PNG/PDF tersedia di `docs/screenshots/store-experience/struk-fixture.*`. Tidak memakai data pelanggan nyata.
- Gerbang visual final: 30 screenshot, seluruh enam kombinasi ukuran/tema lulus; backdrop/Escape tetap terbuka, ikon tambah dan tudung saji tampil, FAQ pelanggan tidak membocorkan panduan staf.
- Migrasi tambahan telah dijalankan; Composer Dompdf terpasang melalui Herd, audit dependency tidak menemukan advisory. Vite development tersedia melalui `npm run dev`.
- Blocker akhir: tidak ada. Web Share bergantung dukungan perangkat; fallback unduh PDF tersedia. Pengujian browser memakai respons sintetis untuk menghindari perubahan transaksi toko.


## Promosi transparan, keranjang mengambang, tur praktik dan galeri varian — 4 Desember 2026

### Milestone 1 — Harga dan belanja
- Katalog kasir/pelanggan sekarang menerima preview server dari mesin promosi yang sama dengan checkout: harga normal, harga otomatis, penghematan, syarat dan waktu berakhir. Harga dicoret hanya jika satu unit memenuhi syarat. Varian menggunakan pilihan aktif dengan harga akhir terendah; kemasan wajib diperhitungkan, biaya kemasan terpisah tidak dipotong.
- Aturan eksklusif tetap: diskon otomatis terbaik per produk, satu voucher menggantikan seluruh diskon, tanpa stacking. Harga transaksi tetap divalidasi ulang server. Produk/promosi lama tidak dimigrasikan diam-diam.
- Pesanan Anda dipindahkan dari bawah katalog ke FAB keranjang. Desktop panel kanan, HP bottom sheet, dismiss eksplisit. Isi/jumlah/harga quote/potongan dan ringkasan checkout berada pada panel; pending quote diberi status menghitung.
- Tambah + menggantikan Pilih menu. Foto kartu juga membuka detail agar produk sederhana kasir tetap bisa diperiksa tanpa langsung ditambahkan.
- Launcher AI memakai avatar bulat dan balon teks, terpisah dari keranjang dan disembunyikan saat detail/checkout/panel keranjang aktif.
- Status: selesai; blocker: tidak ada.

### Milestone 2 — Tur praktik lintas halaman
- Checklist lama diganti coach interaktif 19 langkah dari identitas toko, kategori, produk/varian/foto, bahan/kemasan/add-on/resep, QR meja, staf, pelanggan/promosi, shift, transaksi/verifikasi/struk hingga laporan.
- Pengguna dapat mengisi form nyata sambil membaca coach; tidak ada data/transaksi otomatis. Tersedia Kembali/Lanjut, lewati langkah/tur, ringkas panel, sorotan target nyata dan penantian elemen ketika halaman dimuat.
- Onboarding toko pertama memperoleh coach awal; sesudah toko dibuat tur penggunaan berlanjut. Skip tidak memaksa tampil ulang. Step/skipped/finished/dismissed tersimpan per owner/toko; versi panduan 2.
- Pengendali tunggal berada di App, bukan anak dialog FAQ. Pembukaan dari FAQ menunggu dialog menutup, sehingga tidak langsung hilang. Tombol berulang di setiap halaman dihapus. Tur per halaman tetap tersedia dan bantuan dapat menjeda tur lengkap.
- Status: selesai; blocker: tidak ada.

### Milestone 3 — Notifikasi dan foto
- Detail pesanan yang berhasil dibuka menandai event terkait sampai cursor saat detail dimuat sebagai dibaca. Event pesanan lain dan event baru berikutnya tetap belum dibaca. Receipt per pengguna/event; watermark lama tetap dihormati. Tombol bulk tandai dibaca dihapus.
- Galeri produk maksimal delapan foto yang sudah ada ditampilkan pada detail kasir/pelanggan, dengan thumbnail, navigasi, swipe dan pembesaran. Foto item pesanan membuka galeri dalam konteks order/token/akun yang terotorisasi.
- Satu foto varian opsional dapat diunggah/dihapus di editor. Saat memilih varian, foto khusus tampil; jika kosong, fallback foto utama produk. File mengikuti re-encode WebP dan batas upload produk. Payload konfigurasi mengecualikan metadata foto read-only.
- Endpoint media autentikasi memakai sesi web, sehingga tag gambar tanpa header Origin tetap aman dan berfungsi. Menu publik/token order hanya dapat membaca foto produk dalam konteksnya; key acak/produk toko lain ditolak.
- Migrasi foto varian, receipt notifikasi, serta posisi tur telah dijalankan. Tidak mengubah transaksi atau kredensial toko.
- Status: selesai; blocker: tidak ada.

### Pengujian dan bukti
- Regresi lengkap: **203 tes, 201 berhasil, 2 skipped, 3084 assertions**.
- Setelah penajaman harga kemasan, tes terarah StoreExperience/PosSales/PublicMenus: **30/30 berhasil, 571 assertions**. Mencakup harga coret bersyarat, harga kemasan, harga varian nol, roundtrip konfigurasi, foto opsional/validasi/key/toko, baca per order, serta resume/skip tur tanpa transaksi palsu.
- `tests/browser/store-experience.mjs`: kedua tema, 390/768/1440, keranjang mengambang, backdrop/Escape, galeri, foto varian/fallback, avatar dan pembukaan tur melalui FAQ. Bukti `docs/screenshots/shopping-tour/`; menu/keranjang HP, coach desktop dan galeri ditinjau langsung.
- Browser menggunakan respons sintetis; tidak mengisi transaksi toko nyata. TypeScript/build final dicatat setelah selesai.

- Gerbang onboarding tambahan `tests/browser/onboarding-practice.mjs`: lulus untuk coach form toko pertama, tur otomatis setelah pembuatan, skip yang mencegah auto-start, dan tidak adanya tindakan bisnis buatan. Fixture memakai router SPA yang terpasang; tidak mengubah autentikasi/server gate. Screenshot `onboarding-form-mobile.png` ditinjau langsung.
- `npm run check`: lulus. `npm run build`: lulus; coach dimuat terpisah, bundle utama 502,06 kB / 158,36 kB gzip dengan peringatan ukuran nonfatal.
- Tidak ada blocker akhir. Foto pada pesanan mengikuti galeri produk saat ini; produk/foto yang dihapus menampilkan placeholder. Transaksi historis dan snapshot harga tidak diubah.


## Checkout otomatis, struk digital dan rekomendasi bergambar — 4 Desember 2026

### Milestone 1 — Checkout pelanggan
- Pilihan jenis promosi dihapus. Diskon aktif dan nominal penghematan tampil langsung; total sementara mengikuti quote server.
- Kode voucher hanya diterapkan lewat tombol Terapkan. SweetAlert meminta persetujuan bahwa voucher menggantikan seluruh diskon otomatis. Pembatalan mempertahankan diskon; Hapus voucher mengembalikan perhitungan otomatis. Voucher milik pelanggan tetap tersedia.
- Tombol Ubah pesanan dan Lanjut pembayaran berada dalam satu baris pada HP, tanpa melewati lebar dialog.
- FAQ dan tur di menu/pelacakan pelanggan dihapus. Bantuan serta tur owner tetap dipertahankan; coach owner dihentikan ketika berpindah ke rute pelanggan.
- Status: selesai; blocker: tidak ada.

### Milestone 2 — Notifikasi dan tampilan
- Popup pesanan menampilkan judul, nomor, pelanggan, nominal dan aksi langsung ke detail, menggunakan permukaan solid, garis hijau dan durasi 12 detik. Preferensi suara tetap dihormati; chime lima nada dengan envelope menggantikan bunyi tunggal pendek. Aktifkan suara juga memutar contoh; pemutaran memerlukan interaksi pengguna sesuai kebijakan browser.
- Label produk unggulan/diskon menggunakan latar hijau gelap dan teks putih. Harga, kategori dan tombol pada kartu tema putih menggunakan warna lebih kontras.
- Struk digital memiliki status pembayaran, total besar, identitas toko, rincian item dan ringkasan pembayaran dua kolom. PNG resolusi 800 piksel dan PDF menggunakan visual yang sama, dengan unduh/bagikan serta kontrol akses lama tetap berlaku. PDF berisi gambar struk, bukan teks yang dapat dipilih.
- Bukti struk sintetis: `docs/screenshots/store-experience/struk-fixture.png` dan `.pdf`; PNG ditinjau langsung. Struk printer kasir tetap mengikuti format sebelumnya.
- Status: selesai; blocker: tidak ada. Volume aktual masih mengikuti perangkat dan browser pengguna.

### Milestone 3 — Pelayan AI
- Rekomendasi menampilkan foto dari URL katalog toko yang diverifikasi server, nama, harga dasar dan tombol Tambah. Foto kosong/gagal memakai placeholder.
- Tambah mengambil kembali konfigurasi produk melalui lookup ID dalam katalog toko/token aktif. Produk sederhana masuk keranjang; varian, kemasan dan tambahan tetap dipilih melalui detail produk. Tersedia Lihat keranjang dari chat.
- ID rekaan AI tetap difilter dan harga/foto tidak diambil dari teks model. Checkout selalu menggunakan validasi dan harga server.
- Status: selesai; blocker: tidak ada.

### Pengujian
- Regresi Laravel: **205 tes, 203 berhasil, 2 skipped, 3108 assertions**. Setelah penyempurnaan layout nominal struk: StoreExperience **12/12 berhasil, 169 assertions**.
- TypeScript dan build lulus; peringatan bundle utama sekitar 502 kB tetap nonfatal.
- Gerbang browser final `tests/browser/store-experience.mjs` lulus pada 390/768/1440 dan kedua tema: kontras label/harga, keranjang, galeri, rekomendasi bergambar/tambah ke keranjang, FAQ pelanggan tidak muncul, tur owner tetap stabil. Pada 390 kedua tema juga memeriksa persetujuan/pembatalan voucher, menghapus voucher, tombol review sejajar, dan popup nomor pesanan. Setelah penyempurnaan tombol chat, pemeriksaan 390 tema putih diulang dan lulus.
- Bukti visual `docs/screenshots/shopping-tour/`: `checkout-mobile-*`, `voucher-applied-*`, `notification-*`, `ai-recommendation-*`. Struk final, checkout HP, popup dan chat tema putih ditinjau langsung. Semua fixture sintetis; tidak membuat transaksi nyata dan tidak memanggil model AI berbayar.
- TypeScript/build terakhir sesudah sentuhan akhir chat tetap lulus. Tidak ada blocker akhir.


## Tombol tambah dan susunan harga menu — 4 Desember 2026
- Tombol menu pelanggan memakai tombol ikon + bulat yang sama dengan kasir, tetap dengan label aksesibilitas Tambah + nama produk.
- Label Mulai dari, harga coret, harga aktif dan penghematan disusun vertikal dengan jarak 4 px agar tidak berdempetan. Berlaku konsisten pada kartu pelanggan dan kasir.
- TypeScript dan build lulus. Screenshot sintetis menu HP diperiksa langsung; label dan harga coret terpisah, tombol tetap bulat. Tidak ada perubahan perhitungan harga atau alur penambahan produk.
- Status: selesai; blocker: tidak ada.


## Kemasan otomatis pelanggan — 4 Desember 2026
- Pemilih kemasan di detail menu pelanggan dihapus. Kemasan otomatis berasal dari konfigurasi varian aktif, atau konfigurasi produk jika diwariskan. Saat varian berubah, kemasan dan quote ikut berubah tanpa tindakan pelanggan.
- Bila beberapa kemasan terhubung, pilihan pertama mengikuti urutan katalog (nama, kemudian ID). Katalog pelanggan hanya menampilkan kemasan otomatis tersebut dalam data harga agar harga kartu konsisten. Tidak menebak ukuran dari nama varian; pemetaan mengikuti konfigurasi toko.
- Server quote dan checkout mandiri menentukan ulang kemasan, mengabaikan pilihan kemasan klien yang usang/dimanipulasi. Validasi ketersediaan, biaya, stok dan snapshot transaksi tetap melalui SalePricing. Kemasan yang seluruhnya diarsipkan tetap ditolak, bukan dilewati.
- Tambah dari rekomendasi AI dapat langsung memasukkan produk tanpa varian/tambahan dengan kemasan otomatis. Kasir tetap dapat memilih kemasan seperti sebelumnya.
- Pengujian awal SelfService: 21/21 lulus, 322 assertions; termasuk produk dasar, varian S yang mewarisi produk, varian M dengan konfigurasi sendiri, input kemasan palsu, snapshot checkout, dan kasir tetap memerlukan pilihan.
- TypeScript/build lulus. Browser fixture mobile 390 tema putih lulus: tidak ada combobox kemasan, varian khusus mengirim Cup M, varian warisan kembali ke Cup S. Screenshot detail menu diperiksa langsung.
- Regresi terarah final SelfService/PublicMenus/PosSales/StoreExperience: **51/51 lulus, 900 assertions**.
- Status: selesai; blocker: tidak ada.


## Kontras hijau pada tema putih — 4 Desember 2026
- Token on-primary dan on-success tema putih menjadi putih, menggantikan hitam. Berlaku pada tombol, chip solid, balon pesan pengguna AI dan komponen lain yang mengikuti token tema.
- Primary/success hijau solid menggunakan #00880F dengan teks #FFFFFF; hover #00770D. Latar hijau pucat tetap menggunakan tinta hijau agar terbaca. Token tema gelap tidak berubah.
- Acuan: WCAG 2.2 SC 1.4.3 (https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html), minimum 4,5:1 untuk teks normal. Ini pemeriksaan pasangan warna terkait, bukan audit aksesibilitas seluruh aplikasi.
- TypeScript/build lulus. Browser fixture 390 tema putih mengukur computed color putih serta rasio >=4,5:1 pada tombol keranjang, tombol lanjut pembayaran dan balon chat pengguna. Alur menu/varian/keranjang/voucher/tur owner/notifikasi juga lulus pada gerbang mobile tersebut. Screenshot chat ditinjau langsung.
- Status: selesai; blocker: tidak ada.

## Super admin SaaS — 4 Desember 2026

### Milestone 1 — Fondasi, layout dan navigasi
- Pusat platform: ringkasan angka tersimpan, tenant/toko, paket dan keuangan, AI/SEO, trial, pengumuman, maintenance, audit, sandbox. Modul merchant, referral, cashflow, laporan dan reversal lama dipertahankan.
- Judul/subjudul kartu disejajarkan; jarak judul halaman dari navbar diperbaiki. Navigasi dikelompokkan, tabel responsif, dialog eksplisit X/Batal, loading/error/empty state tersedia. Daftar pembayaran memakai filter status/pencarian/pagination; penggunaan AI memakai pencarian dan pagination.
- Gerbang visual: `tests/browser/platform-saas.mjs` lulus pada 390/768/1440, tema putih/gelap, empat halaman utama, tanpa overflow horizontal atau error runtime. Screenshot ditinjau langsung untuk ringkasan mobile putih dan AI desktop gelap. Bukti: `docs/screenshots/platform-saas/`.

### Milestone 2 — Paket, trial dan entitlement
- Tiga paket publik berversi sesuai spesifikasi: Starter 99rb (1/3/100), Growth 249rb (2/10/500, AI50), Pro 299rb (5/25/2000, AI200), Pro ditandai Rekomendasi. Tidak memindahkan pelanggan lama; batas dan hak fitur paket legacy yang digunakan tidak dapat diubah.
- Trial sekali per tenant, default Pro14 hari; administrator dapat mengatur paket, aktif/tidak, 0–90 hari. Penghitungan batas berada di server. Expired mempertahankan baca, memblokir penambahan/perubahan bisnis, tetap mengizinkan penyelesaian pesanan.
- Upgrade menggunakan selisih prorata integer rupiah setelah pembayaran terverifikasi; downgrade untuk periode berikutnya. Data yang melampaui batas tidak dihapus.

### Milestone 3 — Xendit dan rekonsiliasi
- Adapter server XenPlatform/Payment Session: akun platform untuk langganan, subakun tenant untuk QRIS pesanan. Owner menghubungkan pembayaran; parameter teknis/kredensial hanya server. QRIS manual tetap tersedia.
- Callback token + status server memverifikasi akun, referensi, currency dan nominal; aktivasi idempotent, redirect bukan bukti. Timeout menyimpan invoice agar retry memakai referensi sama, bukan membuat tagihan ganda. Rekonsiliasi pending dijadwalkan tiap menit.
- Gateway pesanan tidak memerlukan bukti unggahan. Kasir tetap mengonfirmasi operasional, baru stok/ledger shift dicatat. Shift untuk menerima gateway yang sudah dibayar dapat dibuka walau expired/maintenance; transaksi baru tetap diblokir.
- Refund provider diverifikasi melalui GET resmi, status dicatat idempotent dan terlihat pada detail. Refund/payout tetap dilakukan di Xendit; pembukuan/reversal memerlukan peninjauan administrator. Refund sebagian tidak boleh diteruskan sebagai konfirmasi atau refund penuh lokal.
- **Blocker eksternal:** belum menguji akun Xendit test sungguhan atau produksi. Memerlukan kredensial, persetujuan XenPlatform, KYC merchant, kanal aktif dan webhook HTTPS publik. Pengujian aplikasi menggunakan HTTP fake; tidak ada pembayaran/payout nyata yang dibuat.

### Milestone 4 — AI, SEO dan operasional
- Pengaturan AI dipindah ke platform; owner/staf tidak dapat mengubah endpoint lama. Batas platform/tenant/toko, feature entitlement, override tenant dan pengaturan toko lama diterapkan sebagai batas paling ketat. Sandbox memakai jawaban simulasi tanpa provider.
- Landing dan harga dirender server dengan metadata, canonical, Open Graph, organisasi JSON-LD. Robots/sitemap dinamis; robots statis yang menimpa route dihapus. SPA privat termasuk token menu/pesanan dan pembayaran memakai noindex.
- Pengumuman berjadwal/audiens; maintenance berjadwal, pesan dan estimasi selesai. HTTP503 PLATFORM_MAINTENANCE untuk write baru, Retry-After konsisten, sedangkan webhook, billing, laporan dan fulfillment berjalan tetap tersedia. Perubahan penting tercatat audit.
- Gerbang publik nyata lewat Herd: `tests/browser/platform-public.mjs` lulus 390/768/1440, metadata HTML, robots, sitemap dan noindex; screenshot tersimpan.

### Milestone 5 — Sandbox, migrasi dan verifikasi
- Migrasi lokal dijalankan; `KasirAjaSaasSeeder` konfigurasi produksi idempotent terpisah dari `KasirAjaSandboxSeeder`. Seeder sandbox lokal telah dijalankan, menghasilkan fixture sintetis katalog/varian/foto, kemasan, bahan/resep, pelanggan, promosi, staf, shift dan transaksi.
- Sandbox diverifikasi pemilik dan penanda tenant, banner permanen, simulasi berhasil/gagal/expired, paket dan maintenance. Reset memakai konfirmasi dan mengarsipkan generasi lama, bukan menghapus tenant nyata. Pendapatan/referral nyata mengecualikan simulasi; tidak ada panggilan AI atau gateway berbayar.
- Regresi penuh Herd: **220 pengujian, 218 lulus, 2 skipped, 3.228 assertions** (`.cache/saas-final-regression.json`). Pengujian platform terarah **14/14, 101 assertions**, termasuk signature/token palsu, amount/account salah, duplikat, timeout, trial, prorata/downgrade, tenant quota AI, maintenance checkout dan sandbox. Pemeriksaan kompatibilitas akhir shift/langganan legacy **19/19, 211 assertions**.
- TypeScript dan build lulus. Vite menyampaikan peringatan ukuran chunk utama >500kB; build tetap berhasil. Bukan blocker fungsi, optimasi bundel lanjutan masih memungkinkan.
- Regresi browser pelanggan/kasir `store-experience.mjs` lulus pada 390/768/1440 kedua tema: harga coret, galeri, floating cart, avatar AI/rekomendasi tambah, checkout, tur owner, notifikasi, cloche dan kontras.
- Panduan konfigurasi dan batas operasional: `docs/SAAS_PLATFORM.md`. Integrasi lokal dan uji sintetis selesai; kesiapan produksi pembayaran masih menunggu persyaratan eksternal pada Milestone3.

## Pemulihan layar putih Herd — 5 Desember 2026
- Penyebab terverifikasi lewat browser: public/hot menunjuk http://[::1]:5173, sementara server Vite tidak berjalan; app.ts dan @vite/client gagal ERR_CONNECTION_REFUSED.
- Penanda hot yang usang dihapus sehingga Laravel memakai public/build/manifest.json yang sudah tersedia. Tidak ada perubahan data merchant.
- Verifikasi browser pada /dashboard/: navigasi dan dasbor dirender, tanpa error JavaScript. Untuk pengembangan dengan hot reload jalankan npm run dev; untuk akses tanpa Vite gunakan build dan pastikan public/hot tidak tertinggal dari proses yang mati.
- Status: selesai; blocker: tidak ada.

## Operasional toko, dapur dan laba kotor — 5 Desember 2026

### Milestone 1 — Aturan data dan kemasan
- Migrasi menambah fulfillment_packaging per toko/produk/varian/mode, kesiapan porsi dan versi konflik, snapshot biaya/alokasi diskon, saldo kondisi aset serta audit aset. Kemasan lama tidak ditebak atau disalin; produk belum dipetakan ditandai dan ditolak saat quote/checkout.
- Editor menyediakan Dine-in/Takeaway atau Tanpa kemasan, pewarisan varian, harga kemasan termasuk/terpisah. Kasir/pelanggan memilih jenis pesanan lebih awal; server mengabaikan pilihan kemasan klien. Pergantian mode memperbarui harga/kemasan keranjang sebelum konfirmasi.
- Jarak formulir diperbaiki: field, seksi varian, unggahan foto, dan kartu mode tidak berdempetan. Pemetaan tidak mengubah snapshot transaksi lama. Status siap/selesai lama mengisi porsi siap sesuai jumlah melalui migrasi tambahan.

### Milestone 2 — Notifikasi realtime dan dapur
- Laravel Reverb 1.14, Echo dan pusher-js terpasang. Event setelah commit hanya berisi ID toko/pesanan/event; kanal privat memeriksa anggota dan izin, termasuk role dapur. Reconnect menyegarkan data, polling5 detik tetap fallback.
- Notifikasi yang dibaca tidak lagi muncul, status baca per pengguna dan audit tetap ada. Bunyi memakai Web Audio setelah aktivasi pengguna. Deduplikasi antartab memakai Web Locks atau klaim localStorage; tab yang tidak memiliki audio aktif tidak mengambil hak bunyi.
- Dapur menampilkan antrean lunas, rincian non-keuangan, waktu tunggu, progres per porsi, konflik versi, undo berkonfirmasi serta audit. Semua porsi siap mengubah status otomatis; selesai tidak dapat diubah.
- Tiket dapur80mm tanpa harga/pajak/HPP, label cetak ulang, izin kitchen.view/update/print terpisah. Akses laporan/pesanan keuangan tetap ditolak untuk staf yang hanya memiliki izin dapur.
- Reverb dan queue worker lokal dijalankan. Proses perlu dijalankan kembali setelah berhenti/restart; produksi memerlukan service manager dan WSS/origin sesuai domain. Bunyi saat browser ditutup tidak dijanjikan.

### Milestone 3 — Promosi, PIN dan aset
- Promosi semua/beberapa produk, diskon terbaik per item tanpa tumpukan, satu voucher menggantikan diskon dengan konfirmasi. Nominal v3 berlaku sekali pada subtotal eligible; versi lama tetap kompatibel. Rincian syarat, minimum, batas dan potongan tampil; transaksi menyimpan alokasi per baris, termasuk hadiah produk agar laba produk lain tidak salah terpotong.
- PIN awal ter-hash123456 untuk pelanggan buatan kasir bernomor valid, aktivasi pelanggan lama hanya jika nomor ternormalisasi unik dan PIN belum ada. PIN lama tidak ditimpa. Pelanggan dapat mengganti PIN lama/baru/konfirmasi secara opsional, dengan rate limit dan pencabutan sesi lama. Kasir tetap memilih pelanggan tanpa PIN.
- Aset toko menggunakan inventaris aset yang sama, bukan duplikasi wadah: kategori/lokasi, saldo baik/rusak/hilang, nilai perolehan per unit, alasan dan riwayat. Tidak habis saat penjualan, tanpa penyusutan. Izin CRUD terpisah.

### Milestone 4 — HPP, laporan dan fixture
- Bahan baku memiliki biaya per satuan stok. HPP resep menjumlah bahan, komponen tambahan dan kemasan habis pakai; aset tidak dibebankan per sajian. Biaya kosong/komponen tidak lengkap menolak penjualan resep, nol harus eksplisit. Snapshot tidak berubah saat harga bahan diperbarui.
- Laporan produk: porsi/transaksi lunas bruto, penjualan setelah diskon sebelum pajak, HPP, laba kotor terverifikasi, margin, rincian varian, pencarian/urutan, tanggal dan CSV sesuai izin/paket. Refund pada tanggal reversal. Histori tanpa snapshot biaya ditandai dan dikeluarkan dari laba terverifikasi.
- Seeder konfigurasi izin/PIN terpisah dari fixture sandbox; fixture kafe/loyalitas diperbarui untuk kontrak kemasan baru. Sandbox baru mencakup pesanan3 porsi dengan1 siap. Seeder sandbox idempotent dan terisolasi, tidak mereset merchant nyata.
- Regresi penuh Herd: **230 pengujian, 228 lulus, 2 skipped, 3.249 assertions**. Pengujian tambahan setelah koreksi alokasi diskon hadiah: **26/26 lulus, 365 assertions**. Sepuluh skenario baru meliputi pemetaan/mode, HPP/snapshot, progres/CAS/undo, notifikasi dibaca, PIN, aset, promosi multi-produk, kanal privat, akses dapur tanpa keuangan dan refund laporan.
- TypeScript/build lulus; peringatan chunk Vite >500kB tetap non-blocking.
- Browser nyata pada toko QA sintetis: Reverb mengirim event, notifikasi muncul dan hilang setelah dibaca, progres1/3, tiket tanpa harga. Layout dapur/aset/laporan/editor varian lulus390/768/1440 pada tema putih/gelap, tanpa overflow/error runtime. Bunyi antartab diuji dengan penghitung oscillator: satu rangkaian5 nada, bukan ganda. Screenshot pada docs/screenshots/store-operations; sampel mobile putih dan varian desktop gelap ditinjau langsung.
- Beberapa tes lama diperbarui karena kontraknya berubah dari pilihan kemasan manual/harga pokok resep manual ke pemetaan otomatis/HPP bahan; cakupan stok, refund, isolasi dan idempotensi tetap dipertahankan.
- Panduan: docs/STORE_OPERATIONS.md. Gerbang ulang bunyi antartab, TypeScript dan build final lulus. Seeder juga menjaga biaya/saldo yang diedit saat dijalankan ulang. Alokasi diskon histori direkonstruksi hanya untuk laporan tanpa mengubah transaksi, dan nominal besar memakai perhitungan integer anti-overflow. Tidak ada blocker integrasi lokal.

- Penerimaan akhir seluruh perubahan: **234 pengujian, 232 lulus, 2 skipped, 3.269 assertions**, Herd112 detik (`.cache/ops-acceptance.json`). Termasuk histori diskon tanpa menulis ulang transaksi, alokasi nominal besar dan idempotensi seeder setelah biaya diedit. TypeScript/build final lulus.

## Ukuran cetak bersama bill dan dapur — 5 Desember 2026
- Tiket dapur mengikuti receipt_width58/80mm dari pengaturan toko, tidak lagi tetap80mm. Lebar konten dan padding mengikuti bill. Default cetak bill juga memakai konfigurasi terbaru saat cetak ulang; identitas/nominal snapshot tidak berubah.
- Pengaturan toko → Pajak dan struk menampilkan Bill & tiket dapur, Lebar kertas cetak, serta keterangan pemakaian bersama. Tidak menambah pengaturan duplikat atau migrasi.
- Verifikasi Herd: 26 tes lulus, 362 assertions, termasuk perubahan58/80mm pada pesanan yang sudah dibuat dan tiket tanpa harga. TypeScript/build lulus; peringatan chunk Vite tetap non-blocking. Status: selesai.


## Penyempurnaan dapur, aset, produk, laporan, dan seeder — 5 Desember 2026

- Dapur berubah menjadi penyelesaian seluruh pesanan secara atomik dengan pemeriksaan versi. Satu tiket menggabungkan semua item pesanan tanpa harga; lebar tetap mengikuti bill 58/80 mm. Tab Antrean tidak menampilkan pesanan selesai dapur; Riwayat memuat hasilnya termasuk pesanan lama berstatus Siap/Selesai. Status penjualan menjadi Siap, bukan otomatis disajikan.
- Polling dapur berjalan senyap setiap 15 detik dan realtime tetap aktif. Permintaan tidak tumpang tindih, respons lintas toko/tab diabaikan, data sama tidak mengganti kartu, loading hanya untuk tindakan pengguna/pemuatan awal.
- Pembuatan aset hanya kondisi baik; lokasi dihapus dari input. Audit mencatat rusak, hilang (mengurangi saldo), selesai diperbaiki, dan penambahan. Saldo dibatasi server dengan lock dan alasan wajib. Pengeditan metadata tidak dapat menulis ulang saldo.
- Retail memakai tiga kolom desktop; tag bebas tervalidasi/disimpan dan ditampilkan pada katalog. Peringatan produk tidak tersedia yang sebelumnya ganda sudah disatukan.
- Laporan selalu memisahkan varian; checkbox dan subjudul panjang dihapus. Donat mengagregasi seluruh hasil terfilter (lima produk dan Lainnya), bukan hanya halaman pertama. Kartu berurutan Penjualan total/Modal/Pengembalian/Penjualan bersih; modal dari snapshot HPP dengan penanda histori tidak lengkap. Pembatalan pengeluaran tetap tersimpan untuk audit, dikecualikan dari agregat; cache laporan dinonaktifkan dan fokus jendela memuat angka terbaru.
- Seeder baru `KasirAjaCompleteDemoSeeder` menyatukan fixture SaaS, katalog kafe, operasional, loyalitas/self-service dan sandbox lengkap. Pengisian biaya kosong hanya tenant sintetis yang diverifikasi, satu kali dengan marker; transaksi dan snapshot historis tidak ditimpa. Sudah dijalankan pada Herd lokal. Panduan ada di docs/STORE_OPERATIONS.md.
- Pengujian terarah awal 20/20 lulus, 232 assertions. Pengujian seeder lengkap pada database bersih lulus dan menjaga perubahan biaya/stok/snapshot saat dijalankan ulang. TypeScript dan build lulus, Pint diterapkan. Peringatan ukuran chunk Vite >500 kB tidak memblokir.
- Browser nyata lulus Reverb, deduplikasi bunyi, notifikasi dibaca hilang, selesai per pesanan dan riwayat. Dapur/aset/laporan/editor varian serta donat diperiksa pada 390/768/1440 di kedua tema tanpa overflow/error komponen. Bukti di docs/screenshots/store-operations; donat mobile putih dan riwayat desktop gelap ditinjau langsung.
- Regresi Laravel penuh final: **241 pengujian, 239 lulus, 2 skipped, 3.358 assertions**, Herd196 detik (`.cache/revision-full-final.txt`). Seluruh feature gate dan regresi lama tetap lulus. Pemeriksaan data lokal memastikan catatan pengeluaran void Rp15.000 tidak masuk agregat aktif; catatan audit dipertahankan.

- Gerbang interaksi tambahan lulus (`tests/browser/store-operations-ui.mjs`): formulir aset hanya baik tanpa lokasi/rusak, audit rusak → diperbaiki → hilang menghasilkan saldo benar, tag bebas menjadi chip, retail benar-benar tiga kolom sejajar pada desktop. Kedua tema dan tiga ukuran layar tanpa overflow. Bukti `retail-tags-*.png`; hasil `.cache/revision-ui-browser.txt`. Status milestone selesai, tidak ada blocker lokal. Catatan: 2 tes bawaan tetap skipped; peringatan chunk build tetap non-blocking.


## Konversi bahan, reservasi, terjemahan otomatis, dan UI — 5 Desember 2026

- Satuan standar dan kemasan khusus bertingkat memakai Brick Math desimal; biaya rata-rata tertimbang, nilai mutasi, faktor/input resep serta penerimaan disimpan. HPP difinalkan saat konsumsi dan total biaya porsi dibulatkan sekali; refund memakai nilai mutasi asli. Saldo tanpa biaya tidak dikarang. Snapshot lama tidak ditulis ulang.
- Reservasi staf/pelanggan memakai autentikasi PIN, jadwal timezone toko, slot 30 menit, durasi 90 menit, toleransi 15 menit, satu meja dan konflik atomik. Ada antrean/kalender/riwayat/detail, izin terpisah, audit, notifikasi kanal privat, serta pengalihan pelanggan/meja ke kasir tanpa transaksi otomatis. Maintenance tidak dapat dilewati dengan status palsu pada endpoint pengaturan.
- Terjemahan katalog berjalan di antrean setelah commit, deduplikasi tenant/hash/bahasa, cache database tetap terbaca saat provider mati. Anggaran panggilan platform terpisah dari waiter, retry terbatas dan eksplisit; data pribadi tidak masuk sumber. UI memakai kamus. Cache legacy cocok digunakan kembali. Fixture Inggris disediakan tanpa panggilan provider berbayar.
- Donat ringkas dengan 10 makanan +10 minuman per tab, foto/urutan/porsi/penjualan; kelompok kategori eksplisit dan diwarisi. Ringkasan pembayaran bersama dan tombol cetak sejajar mengikuti izin, filter pelanggan diberi jarak, tombol peran duplikat dihapus. Aset tanpa kategori/arsip dengan saldo maintenance dan label singkat, nomor urut serta tombol konsisten.
- Reset lokal berhasil untuk tenant demo lama 1 dan sandbox 94 yang sudah diverifikasi melalui pratinjau. Kini tenant demo 107 memiliki tepat 50 produk yang tidak dihapus; sandbox baru 108. Akun/password dipertahankan, fixture lama diarsipkan, merchant nyata tidak direset. Semua penjualan contoh mempunyai snapshot biaya, termasuk voucher dan refund. Pengisian nilai saldo awal massal hanya dijalankan pada tenant demo 107 (14 saldo), bukan merchant nyata.
- Peninjauan otomatis menolak perintah awal pengisian nilai stok global karena cakupan merchant nyata tidak disetujui jelas. Ditangani dengan menghapus cakupan global dan mewajibkan tenant demo/sandbox terverifikasi. Tidak meminta atau mengambil persetujuan untuk mengubah saldo merchant nyata. Untuk merchant lain, nilai awal terbentuk dari biaya tercatat saat transaksi stok berizin.
- Gerbang Laravel penuh sebelumnya: 248 pengujian, 246 lulus, 2 skipped, 3.438 assertions. Uji tambahan konversi bertingkat, siklus, budget terjemahan dan maintenance palsu: 26/26 lulus, 291 assertions. Uji reset membuktikan merchant nyata/password tetap utuh; akun demo diikat kembali secara eksplisit ke toko fixture baru. Aturan akses umum tetap menolak pemindahan otomatis akun toko arsip. Regresi penerimaan final lulus: **252 pengujian, 250 lulus, 2 skipped, 3.468 assertions**, Herd 244 detik (`.cache/phase2-acceptance-final.txt`).
- Browser nyata: penerimaan 1 liter susu Rp31.000, 10+10 kartu dan donat ringkas, reservasi pelanggan/konfirmasi/kedatangan staf, serta tampilan 390/768/1440 kedua tema lulus. Temuan browser berupa sesi pelanggan yang belum siap dan kebijakan referrer halaman token sudah diperbaiki dengan helper customerApi serta pemeriksaan sesi server. Bukti: docs/screenshots/advanced-operations dan .cache/advanced-browser-final.txt. Vite dijalankan melalui npm run dev dan worker dimulai kembali setelah queue:restart.
- Panduan setup, konversi, migrasi saldo aman, reservasi, retry terjemahan, dan reset demo: docs/ADVANCED_OPERATIONS.md. Produksi provider belum diuji berbayar; pengujian memakai HTTP fake. Peringatan ukuran chunk Vite tetap non-blocking.

- Pemeriksaan akhir TypeScript (`npm run check`) dan build lulus; Pint diterapkan. Browser operasional dan UI aset/tag/retail juga lulus kembali. Regresi khusus akses cabang/reset: 13/13 lulus, 93 assertions. Seeder demo dijalankan ulang idempotent untuk pengikatan akun demo tanpa reset ulang. Status milestone: selesai lokal; produksi provider tetap memerlukan kredensial/worker dan verifikasi integrasi lingkungan produksi.


## Penyederhanaan operasional dan perapian UI — 6 Desember 2026

- Selesai: kartu donat dan area 10 kartu setinggi pada desktop, legenda vertikal 10 produk + Lainnya, grafik ringkas dan palet sesuai tema. Ranking terpisah makanan/minuman tetap dihitung sebelum pagination. Mobile mengikuti tinggi konten.
- Perhitungan laporan/dashboard/CSV kini sebelum pajak, dikurangi modal dan refund. Rincian pajak terpisah, arus kas tidak diubah. Pembalikan modal memerlukan bukti stok dikembalikan; nilai biaya asli dan histori tidak lengkap dipertahankan.
- Pembelian bahan disederhanakan menjadi jumlah × isi kemasan dan total harga; pratinjau server, kemasan tersimpan dengan izin, pembelian awal atomik, dan tindakan khusus nilai stok awal. Resep menampilkan HPP bahan per porsi dan biaya baris. Konversi lanjutan disembunyikan dari alur utama. Tanggal input mengikuti zona toko.
- Reservasi memakai pilihan jam tersedia, toolbar pelanggan ringkas, login kembali ke reservasi, jadwal responsif dan sakelar positif Buka. Tab Tampilan profil dihapus dengan redirect URL lama. Tidak mereset demo/merchant; browser menggunakan akun sintetis terpisah.
- Helper HTTP bersama memperbarui token setelah 419 hanya sekali, sinkronisasi antartab dan otorisasi Reverb terhubung. Pemeriksaan browser menemukan pemetaan nama parameter otorisasi Pusher yang perlu socket_id/channel_name; sudah diperbaiki dan Reverb nyata lulus. Tidak menonaktifkan CSRF.
- Audio refresh/klik awal senyap; satu event baru memainkan satu chime di dua tab. Baseline, baca notifikasi, riwayat dapur, dan tiket tetap lulus.
- Riwayat aset memakai jenis audit, pelaku, waktu lokal, alasan serta kondisi/saldo sebelum → sesudah. JSON tidak ditampilkan. Kamus UI Inggris diperluas dan diterapkan pada teks statis, label, pilihan, kondisi, dialog/notifikasi dan pesan umum; nama pribadi tidak diterjemahkan.
- Verifikasi terarah akhir: 34/34 tes lulus, 403 assertions (`.cache/ux-target-final.txt`). Regresi penuh sebelum rapian akhir: 256 tes, 254 lulus, 2 skipped, 3.522 assertions (`.cache/ux-full.txt`). Regresi penuh final: **256 tes, 254 lulus, 2 skipped, 3.522 assertions**, Herd 294 detik (`.cache/ux-full-final.txt`). TypeScript dan build final lulus; ukuran chunk Vite >500 kB tetap peringatan non-blocking. Pint diterapkan.
- Browser `.cache/ux-browser-final.txt`: pembelian sederhana/preview biaya, ranking 10+10 dan tinggi kartu, reservasi pelanggan dengan tombol jam, penerimaan staf, CSRF sengaja usang (satu 419 + satu penyimpanan), redirect profil, riwayat aset tanpa JSON, Inggris dan 390/768/1440 kedua tema lulus. `.cache/ux-notifications.txt`: refresh dan klik awal tanpa suara, deduplikasi dua tab, Reverb nyata, baca notifikasi, dapur/tiket dan regresi layout lulus. `.cache/ux-layout-final.txt`: sakelar jadwal Buka, dialog jadwal dan riwayat aset Inggris lulus pada kedua tema/tiga ukuran.
- Bukti visual `docs/screenshots/advanced-operations`: ranking, pembelian, riwayat aset, dan `settings-final-*`. Panduan diperbarui di `docs/ADVANCED_OPERATIONS.md`. Tidak ada panggilan provider AI berbayar dalam verifikasi ini.

- Pemeriksaan CSRF lintas tab tambahan (`.cache/ux-csrf-cross-tab.txt`) lulus: register/login/logout pelanggan memperbarui token tab lain, draft aset tetap utuh, token sengaja usang menghasilkan satu penolakan 419 dan satu penyimpanan aset, serta kegagalan jaringan/HTTP 500 tidak diulang. Tidak ada pelemahan CSRF atau reset data merchant. Status milestone: selesai dan terverifikasi lokal.


## Drawer pelanggan, reservasi universal, dan usulan jadwal — 6 Desember 2026

- Tombol pelanggan/utility pindah ke drawer pada mobile/tablet <960 px; desktop tetap toolbar. Keranjang dan AI tidak menutupi drawer. Tombol reservasi disembunyikan pada QR meja dan server menolak seluruh endpoint reservasi untuk token meja terikat. Tidak mengubah pemesanan menu QR meja.
- Jarak tombol Ajukan reservasi → divider → Reservasi saya dipulihkan menjadi margin 24 px per sisi. Browser memeriksa jarak aktual, bukan hanya kelas CSS.
- Konfirmasi staf menggunakan tanggal awal pelanggan dan daftar meja yang tersedia pada interval itu. Tidak ada input tanggal tambahan. Bila penuh, tersedia usulan waktu pengganti atau pembatalan beralasan.
- Usulan jadwal memerlukan persetujuan pelanggan; jadwal awal tetap tersimpan dan meja usulan tidak ditahan. Persetujuan memeriksa versi, kepemilikan, kapasitas, benturan, dan status langganan/maintenance. Usulan aktif dan metadata audit ditambahkan melalui migrasi nullable, sudah dijalankan di Herd tanpa reset data.
- Uji terarah: 32/32 lulus, 383 assertions (`.cache/reservation-revision-tests.txt`), termasuk blok QR meja, larangan perubahan tanggal langsung, persetujuan akun lain ditolak, versi usang, meja menjadi penuh setelah usulan, persetujuan dan audit. Regresi penuh final: **258 tes, 256 lulus, 2 skipped, 3.560 assertions**, Herd 152 detik (`.cache/reservation-revision-full.txt`).
- Browser (`.cache/reservation-revision-browser-final.txt`) lulus alur staf mengusulkan/pelanggan menyetujui, konfirmasi tanpa input tanggal, universal vs QR meja, gap divider, drawer dan 390/768/1440 kedua tema. Bukti `docs/screenshots/reservation-revision` ditinjau, termasuk drawer dan konfirmasi jadwal awal. TypeScript/build lulus; peringatan chunk Vite tetap non-blocking.

- Status milestone drawer/reservasi: selesai, tanpa reset data merchant. Migrasi, Pint, TypeScript, build, pengujian Laravel dan browser selesai.


## Satuan bahan, voucher hadiah otomatis, Langganan, dan pajak — 15 Desember 2026

### Implementasi

- Katalog satuan bersama PHP/TypeScript berisi 26 satuan, dengan deduplikasi alias gram/g, liter/l, dan alias lainnya. Semua satuan tersedia pada pembuatan bahan; kode stok/mutasi lama tidak diganti. Konversi standar memakai desimal; kemasan khusus, sendok, dan massa↔volume tidak menebak faktor. Seeder satuan idempotent ikut seeder biasa.
- Form pembelian menyediakan Jumlah langsung dan Per kemasan, pilihan kemasan tersimpan, pratinjau jumlah/biaya/rata-rata server, serta pengaturan konversi lanjutan. Pembelian awal tetap atomik dan resep tetap memakai HPP per porsi.
- Voucher umum dan poin mendukung hadiah otomatis versi 4: pool produk/varian, kategori beserta anak, atau semua produk; rentang harga normal; jumlah tetap/kelipatan minimum; batas 1–100 unit; prioritas dan batas kandidat. Pilihan varian/tambahan wajib ditetapkan eksplisit; tambahan opsional tidak ditambahkan. Semua produk, pilihan wajib, dan kemasan standar hadiah gratis, dengan stok/HPP tetap tercatat.
- Minimum belanja dihitung dari barang berbayar, hadiah tidak memenuhi syaratnya sendiri. Pemilihan memperhitungkan gabungan stok berbayar/hadiah dan hold pelanggan lain. Kekurangan menolak voucher seluruhnya tanpa hadiah parsial/biaya pengganti. Tinjauan hadiah memiliki signature server; perubahan hadiah perlu quote baru, sedangkan perubahan biaya rata-rata/counter penggunaan tidak memaksa tinjauan ulang. Idempotensi checkout dan snapshot voucher poin lama dipertahankan.
- POS dan quote pelanggan memakai resolver hadiah yang sama. Tinjauan POS menampilkan hadiah baca saja dan total tetap benar; serializer pelanggan tidak menyertakan HPP. Bill/struk dan detail pesanan mengenali baris hadiah.
- Halaman/sidebar menjadi Langganan. Kartu paket memakai harga, kuota, dan fitur konfigurasi aktual, rekomendasi, paket saat ini/trial, CTA setinggi, tanggal lokal, serta riwayat tagihan. Blok koneksi pembayaran toko dihapus dari UI tanpa menghapus akun gateway atau alur pembayaran.
- Satu ringkasan Pajak penjualan memakai pajak pembayaran terverifikasi dikurangi pajak refund pada tanggal refund. Rincian per pesanan memuat waktu toko, status lunas/refund, dasar pengenaan setelah diskon, tarif historis, dan pajak bertanda. Total dihitung sebelum pagination; data merchant lain dan staf tanpa izin ditolak. CSV juga memakai satu kolom pajak. Rumus penjualan bersih/arus kas tidak diubah.
- Migrasi `2026_12_15_010000_add_automatic_voucher_gifts` sudah diterapkan melalui Herd: kolom aturan hadiah nullable dan penanda baris default false. Tidak mereset demo/merchant atau menghitung ulang snapshot penjualan. Seluruh browser fixture memakai akun/tenant sintetis baru, tanpa panggilan AI berbayar.

### Pengujian Laravel

- Terarah satuan/pembelian/voucher poin/hadiah: **54/54 lulus, 717 asersi** (`.cache/gifts-final-focused.txt`). Aturan pajak dan promosi normal lulus pada pengujian awal **16/16, 253 asersi**.
- Regresi penuh: **267 tes, 265 lulus, 2 skipped, 3.687 asersi**, sekitar 330 detik (`.cache/gifts-full-final.txt`, `.cache/gifts-full.xml`). Dua skipped mengikuti fitur Fortify dua faktor yang tidak diaktifkan. Pengujian tambahan terakhir: **19/19 lulus, 244 asersi** (`.cache/gifts-last-tests.txt`), termasuk tes tambahan stabilitas signature ketika biaya/counter berubah dan render struk.
- Cakupan: beberapa hadiah otomatis, cap/kelipatan tanpa rekursi, pool kategori/semua dan harga, prioritas, stok/hold gabungan, tambahan wajib, kemasan gratis, refund nilai asli, terms poin immutable, manipulasi baris hadiah, unit legacy, satuan tidak kompatibel, dan pajak refund lintas tanggal/otorisasi.
- Kendala lingkungan diselesaikan: Herd Desktop sempat berhenti, sudah dinyalakan kembali. Regresi penuh awal kehabisan memori pada Dompdf di batas 128 MB; tes penuh lulus dengan `herd php artisan test --compact -d memory_limit=512M`. Batas ini hanya pada proses pengujian, tanpa perubahan konfigurasi PHP produksi.

### TypeScript dan build

- `npm run check` lulus; Pint diterapkan pada PHP yang berubah. `npm run build` lulus; peringatan chunk >500 kB tetap non-blocking seperti baseline. Vite berjalan dengan `npm run dev` pada situs Herd.

### Regresi browser dan gerbang visual

- Browser Chrome nyata memakai fixture sintetis: pembelian langsung/per kemasan dan preview Rp31/ml; editor voucher umum hadiah; quote pelanggan tanpa bocoran biaya; tinjauan POS 1 produk berbayar + 2 hadiah dengan total/pajak benar; kartu Langganan/rekomendasi; rincian pajak Inggris. Tidak ada error JavaScript atau komponen tidak terdaftar pada hasil lulus.
- Layar 390/768/1440, tema terang/gelap, tanpa overflow; editor mobile dibuka melalui panel daftar. Bukti `docs/screenshots/voucher-units` ditinjau, termasuk `pos-gifts-review.png`, `subscription-*-*.png`, `gifts-*-*.png`, dan `taxes-en.png`.
- Temuan visual/fungsional diperbaiki: registrasi VBtnToggle; cloning data reaktif editor voucher; mode daftar mobile; pemotretan sesudah data selesai dimuat; tinggi CTA paket yang semula ikut meregang dalam flex column.
- Panduan penggunaan dan penerapan: `docs/ADVANCED_OPERATIONS.md`. Integrasi pembayaran provider berbayar tidak dijalankan; halaman ini tetap menampilkan status gateway dari konfigurasi aktual. Tidak ada blocker implementasi lokal yang tersisa.

- Pemeriksaan akhir normalisasi ID kategori numerik lulus bersama seluruh 7 tes hadiah otomatis (`.cache/gifts-validation-final.txt`); TypeScript dan build akhir tetap lulus. Hasil browser final `.cache/voucher-browser-final.txt` juga memeriksa CTA paket sama tinggi pada desktop. Status milestone: selesai lokal.

## 2026-12-16 — Perapian operasional dan progres dapur per porsi

Status implementasi: selesai lokal; data merchant dan snapshot lama tidak direset atau dihitung ulang. Tidak ada migrasi baru untuk progres karena kolom ready_quantity dan versi sudah tersedia.

### Perubahan

- Dapur mendukung sebagian porsi, centang seluruh baris, konflik versi 409 dengan data terbaru, serta penyelesaian eksplisit setelah semua porsi siap. Validasi server mencakup izin, toko, kepemilikan baris, pembayaran lunas, status aktif, dan rentang jumlah. Progres tercatat dengan pelaku/waktu dan disiarkan setelah commit; stok, HPP dan pembayaran tetap terpisah.
- Detail staf/pelanggan menyertakan kesiapan tiap item dan ringkasan. Pelanggan memakai polling lima detik/resume. Perubahan progres tidak membunyikan notifikasi pesanan baru.
- Empty state bersama, posisi persediaan sehat di tengah kartu, pesan laporan sesuai periode, foto detail di dalam kartu, nama membungkus, serta ringkasan pembayaran terpisah.
- Aset baru tanpa input alasan; server mengisi Saldo awal aset. Perubahan/audit tetap meminta alasan. Tabel dan riwayat ringkas, rincian saldo dilipat, label Maintenance ke hasil diperbaiki tanpa mengubah audit asli.
- Bahan memakai pembelian awal opsional tertutup; dialog bertab Pembelian/Satuan pembelian/Riwayat, detail tanggal/catatan dilipat, satuan pembelian kompatibel, dan pratinjau konversi server tanpa mutasi stok. Aksi penerimaan kini juga tersedia pada daftar mobile.
- Checkout dua kolom/ditumpuk, promo diterapkan sekali dekat total, promo lain dilipat. Katalog memakai ikon Promo bersyarat dengan hover/fokus/ketukan dan minimum bercakupan jelas. Label Produk gratis tetap mempertahankan mekanisme hadiah otomatis. Kamus Indonesia/Inggris ditambah.

### Bukti pengujian

- Laravel melalui Herd: suite penuh 271 tes, 269 lulus, 2 dilewati, 3.746 assertion (.cache/portion-full.txt). Fokus operasi dan checkout 48/48 tes, 674 assertion (.cache/portion-focused.txt). Pengujian operasional terakhir setelah perubahan akhir 36/36 tes, 458 assertion (.cache/portion-final-tests.txt).
- Kasus mencakup 0/2 ke 1/2 ke 2/2, pengurangan, versi usang, baris lintas pesanan/toko, belum lunas, izin, larangan selesai sebelum lengkap, audit pelaku, snapshot/stok/pembayaran tidak berubah; aset tanpa alasan awal dan alasan wajib saat edit; preview kemasan bertingkat tanpa mutasi serta satuan tidak kompatibel.
- TypeScript npm run check dan npm run build akhir lulus (.cache/portion-check-final.txt, .cache/portion-build-final.txt); peringatan ukuran chunk tetap non-blocking. Pint diterapkan pada PHP yang berubah.
- Chrome nyata pada Herd: tests/browser/portion-ui.mjs lulus (.cache/portion-browser-final.txt), 390/768/1440, bahasa Indonesia/Inggris, tema terang/gelap. Uji Reverb nyata, polling pelanggan, tidak ada oscillator suara saat progres, centang/selesai/riwayat, formulir aset, tab bahan, popup promo via mouse/keyboard/sentuh, serta batas foto dan overflow.
- Bukti visual docs/screenshots/portion-ui ditinjau, termasuk kitchen-id-dark-390.png, units-id-light-390.png, asset-history.png, order-detail.png, report-empty.png. Temuan label berisi terpotong diperbaiki dan dipotret ulang. Fixture sintetis terpisah; tidak menjalankan reset atau provider AI berbayar.
- Herd sempat tidak dapat diakses pada pemeriksaan ulang. Runtime dipulihkan dan pemeriksaan Herd/browser akhir kembali lulus; tidak menjadi blocker tersisa.

Panduan penggunaan: docs/ADVANCED_OPERATIONS.md, bagian Progres dapur per porsi dan formulir ringkas.
- Pemeriksaan checkout tambahan lulus: tests/browser/portion-checkout.mjs (.cache/portion-checkout.txt), promo diterapkan satu kartu, minimum cakupan jelas, subtotal Rp60.000 → potongan Rp6.000 → pajak Rp5.940 → total Rp59.940. Tampilan 390/768/1440 tanpa overflow, bukti checkout-*.png ditinjau. Tidak mengirim pembayaran pada uji tinjauan ini.

### 2026-12-16 — Jarak tombol pembelian dan label satuan

- Pilihan Jumlah langsung/Per kemasan diberi gap 12 px dengan sudut/border masing-masing.
- Label satuan hanya nama dan kode (Gram (g), Mililiter (ml)); awalan kelompok Berat/Volume/Hitungan/Kemasan-khusus dihapus. Data satuan dan aturan konversi tetap sama.
- npm run check dan build lulus (.cache/unit-label-check.txt, .cache/unit-label-build.txt). Chrome lokal lulus pemeriksaan jarak aktual 12 px dan label tanpa awalan; bukti 390/1440 docs/screenshots/portion-ui/unit-labels-*.png (.cache/unit-label-browser.txt). Tidak ada perubahan data merchant.

### Identitas rejify

Kedua SVG di public/branding/rejify identik secara biner dengan berkas sumber. Nama file mengikuti tema latar. Chrome lokal memverifikasi currentSrc pada pemasaran, login dan registrasi di 390/1440 px pada kedua tema serta sidebar desktop. Bukti di docs/screenshots/rejify. TypeScript dan build lulus. StoreExperienceTest melalui Herd lulus 12 tes dan 167 assertion termasuk struk digital. Batas pengujian dan pekerjaan lanjutan tercantum di BETA_READINESS.md.

### Super Admin rejify dan keamanan

Navigasi logo sesuai peran, simbol sidebar sesuai tema, login tanpa pemilih tema/bahasa. Dashboard menampilkan pendapatan bulanan bruto, paket, jumlah toko, status layanan dan insiden. Tiga tabel keamanan ditambahkan di Herd lokal. Log login, penolakan akses dan pembatasan permintaan, GPS opsional, IP terenkripsi, tinjauan, blokir login dan pencabutan sesi database tersedia. Retensi dijadwalkan 30 hari untuk GPS dan 90 hari untuk kejadian.

Herd --filter=Platform lulus 50 tes dengan 458 assertion. TypeScript dan build lulus. Chrome desktop 1440 px memverifikasi login, navigasi Pusat keamanan ke ringkasan, tautan dan warna simbol ringkas pada kedua tema. Bukti di screenshots/rejify/platform-light.png, platform-dark.png dan new-login.png.

Belum terverifikasi langsung untuk GeoIP lokal, GPS perangkat, Reverb keamanan, heartbeat antrean dan scheduler. Peta, grafik pertumbuhan, penyesuaian akses satu toko, dan pengelolaan akun lintas toko belum selesai. Gateway lokal belum dikonfigurasi.

### 16 Desember 2026 · Super Admin rejify

- Judul menu yang tidak terlihat sebelumnya membungkus per huruf dan menentukan tinggi tombol. Mode ringkas menghilangkan judul dari layout serta memakai area 44 × 44 px, ikon 22 px dan jarak 8 px. Tooltip menerima fokus keyboard.
- Dashboard memakai tanggal WIB untuk tren merchant baru dan penerimaan bruto. MRR memakai harga periode tersimpan × 30 / hari per periode. Pembayaran tanpa rincian tersebut ditandai dan dikecualikan. Jumlah konversi menghitung tenant unik dengan status trial sebelum pembayaran terverifikasi dalam periode, di luar pembalikan tercatat.
- Profil tenant, penangguhan transaksi baru, pemilihan toko utama, pengawasan sesi, rekonsiliasi dan kesehatan tersedia. Penugasan memerlukan kata sandi, alasan, kecocokan nilai sebelumnya dan admin pengganti. Riwayat keanggotaan lama dipertahankan. Akun non-demo tanpa penugasan dengan beberapa toko aktif perlu tinjauan. Tidak ada pemindahan massal.
- Migrasi tambahan 2026_12_16_235959 selesai di MySQL Herd lokal. Tidak ada reset demo atau penulisan ulang snapshot. Penyiapan 2FA ada di Pusat keamanan. PLATFORM_REQUIRE_2FA masih false pada lingkungan ini. Uji Fortify meliputi konfirmasi kode dan pemulihan. Pencarian IP dan email dikirim melalui POST. Peta dibuka atas tindakan pengguna melalui tautan OpenStreetMap dengan koordinat dibulatkan.
- Uji platform awal melalui Herd lulus 52 tes, 494 asersi. Kelompok autentikasi dan akses toko lulus 16 tes, 123 asersi. PlatformOperationsTest setelah penambahan skenario penugasan dan antrean lulus 4 tes, 51 asersi. Penghitungan ini saling tumpang tindih.
- npm run check dan npm run build lulus. Vite memberi peringatan impor dinamis dan statis pada modul yang sama. node tests/browser/platform-operations.mjs lulus di Chrome untuk 22 halaman dengan respons sintetis, 390/768/1024/1280/1440 px, Indonesia/Inggris dan dua tema. Pemeriksaan meliputi tinggi, lebar, jarak sidebar, tooltip keyboard, overflow halaman dan galat runtime. Bukti [sidebar](screenshots/rejify/platform-rail-light.png), [desktop](screenshots/rejify/platform-overview-1440-light.png), [mobile](screenshots/rejify/platform-overview-390-dark.png).
- Reverb localhost memberi HTTP 200 di /up. node tests/browser/reverb-probe.mjs membuktikan penerimaan security.alert pada kanal acak lokal dari origin Herd. Kanal privat pengguna nyata tidak dipakai. Scheduler dan worker berjalan dalam uji database sintetis dan penanda aktif kedaluwarsa sesudah 180 detik. Cache lokal belum menunjukkan kedua layanan aktif terus-menerus.
- Regresi penuh pertama terhenti di Dompdf (StoreExperienceTest) akibat batas memori PHP 128 MB. Pengulangan memakai 512 MB hanya untuk proses uji.

### Verifikasi akhir Super Admin — 16 Desember 2026

- Herd dengan `herd php -d memory_limit=512M vendor/bin/pest --compact` lulus 277/277 tes, 3.833 asersi dalam 296 detik. Batas awal 128 MB tidak cukup untuk Dompdf. Dua tes keamanan lama disesuaikan dengan Vue Router dan pemeriksaan izin API 2FA. Pengujian langganan terpisah lulus 13 tes dengan 145 asersi.
- Probe Reverb lokal menerima security.alert pada kanal sintetis. Kanal privat admin serta worker dan penjadwal aktif masih perlu diverifikasi sebelum beta publik.

### 17 Desember 2026 — Super Admin, verifikasi beta lokal

- Kesehatan sistem menampilkan kewajiban 2FA, ekstensi GeoIP, paket multitoko dan simulasi email. Pemeriksaan agregat lokal menunjukkan nol konflik tanpa penetapan, tiga paket multitoko, nol job gagal, email log, GeoIP tidak terpasang dan 2FA opsional.
- Herd PHP dengan batas memori 512 MB menjalankan Pest penuh, 280 tes lulus dengan 3.857 asersi. Setelah itu pengujian terarah IpLocationTest, PlatformSecurityTest dan PlatformSaasTest lulus 17 tes dengan 126 asersi, termasuk fixture GeoIP baru. Hasil tidak dijumlahkan karena bertumpang tindih.
- npm run check dan npm run build lulus dengan peringatan ukuran bundle dan impor campuran. Chrome platform-operations.mjs lulus 22 halaman pada 390, 768, 1024, 1280 dan 1440 piksel serta --scaled pada 1152 dan 1536 piksel CSS, tema terang/gelap, ID/EN.
- login-location.mjs memakai izin Chrome simulasi pada origin HTTP yang diperlakukan aman khusus proses pengujian. reverb-probe.mjs menerima security.alert privat sintetis. mysql-restore.php lulus checksum. local-readiness.php --heartbeat lulus setelah schedule:test --name=platform-heartbeat dan worker sekali jalan dengan DB_QUEUE serta CACHE_PREFIX unik. Pemeriksaan awal tanpa isolasi tidak menemukan sinyal layanan berkelanjutan.
- Batas bukti dan syarat beta eksternal tercatat di BETA_READINESS.md. Tidak ada pemindahan akun merchant, perubahan snapshot lama atau deployment.
Revisi 17 Desember. Dashboard dibatasi lima langganan segera berakhir dengan akses daftar lengkap dan filter server expiring. Perubahan model akun, marketing, referral, bulan kalender dan perapian seluruh view masih dalam pengerjaan.
Implementasi lanjutan 17 Desember. Pagination akun memakai ListPagination dan PageSize server. Ringkasan sidebar dirapatkan ke bawah logo. Layanan SubscriptionPeriod ditambahkan dengan anchor tanggal bulan dan kompatibilitas hari historis. Tujuh tes terarah lulus, 69 asersi. Layanan periode belum dihubungkan ke seluruh jalur billing. Model tunggal toko, marketing, referral otomatis, penghapusan dan perapian seluruh view belum selesai.


### Penyelesaian model rejify — 17 Desember 2026

Bagian ini menggantikan catatan pengerjaan parsial sebelumnya. Implementasi lokal mengikuti keputusan: satu admin pemilik untuk satu toko nyata, histori dipertahankan, paket baru satu bulan kalender, logo tetap dan Ringkasan tepat di bawahnya.

- **Toko & pengguna:** navigasi akun/cabang digabung; URL lama diarahkan ke daftar gabungan. Tabel, pencarian, status dan ListPagination memakai 10/25/50/100 baris. Pembuatan toko mengunci akun dalam transaksi; akun pemilik/anggota tidak memperoleh toko nyata kedua. Endpoint undangan/promosi admin lama ditutup dengan 410. Anggota tetap berada di bawah tokonya dan dapat diedit Super Admin. Detail berisi Ringkasan, Anggota, Langganan, Pembayaran dan Aktivitas.
- **Siklus akun:** edit, tangguhkan, pulihkan, arsipkan dan hapus logis memerlukan otorisasi, kata sandi dan alasan. Penghapusan pemilik mencabut sesi/token pengingat dan menonaktifkan toko, tanpa promosi anggota otomatis. Transaksi, pembayaran dan audit tidak dibuang. Paket, pengumuman dan referral memiliki aksi Hapus logis; transaksi keuangan menggunakan koreksi/refund.
- **Langganan:** SubscriptionPeriod digunakan pembayaran manual, checkout dan penerapan webhook. Tanggal awal dipilih melalui date picker, akhir/total dihitung server. Satu periode paket baru = satu bulan kalender, anchor tanggal dipertahankan pada akhir bulan. Snapshot paket/invoice lama tetap memakai durasi hari tersimpan. Daftar segera berakhir dibatasi lima dan menyediakan daftar lengkap terfilter. Modal paket, aktivasi, trial, laporan dan cashflow dirapikan; ekspor cashflow mencakup semua hasil filter, melindungi formula CSV.
- **Referral dan marketing:** kode unik otomatis untuk akun baru; backfill idempoten mempertahankan kode lama. Profil dan dashboard marketing menyediakan tautan, salin, jumlah referral dan komisi per status. Pendaftaran marketing tidak membuat toko nyata. Tarif baru mengikuti default program 10%; tarif atribusi lama tetap terkunci. Komisi pertama dan webhook berulang diuji. Marketing masuk demo pribadi berisi fixture, dengan pembayaran/AI simulasi dan pemisahan statistik bisnis nyata.
- **Operasional:** keamanan menggunakan tabel dan risiko semantik; informasi kejadian dipisah dari tindakan. AI menampilkan konfigurasi, pemakaian dan sisa kuota toko, tanpa memanggil provider saat halaman dibuka. Maintenance/pengumuman memakai kelompok formulir, pratinjau dan validasi tanggal. Editor/menu SEO dihapus; metadata, canonical, sitemap dan robots berasal dari konfigurasi server; origin lokal tidak menjadi canonical publik.
- **Data lokal:** kedua migrasi tambahan 17 Desember telah diterapkan. Seeder membuat admin berbeda per toko dan paket versi bulanan. `rejify:prepare-local` melaporkan konflik; `--apply` hanya lokal/testing dan hanya mengarsipkan fixture bertanda demo yang bentrok. Penerapan lokal mengarsipkan merchant fixture #111 dan mengisi 63 kode referral, tanpa menghapus histori. Pemeriksaan ulang: nol konflik admin multitoko aktif dan nol akun tanpa referral. Akun nyata yang bentrok dilaporkan, tidak dipindahkan dan tidak dibuatkan kredensial.

Bukti pengujian akhir:

- `herd php -d memory_limit=512M vendor/bin/pest --compact`: **284 tes lulus, 3.853 asersi**. Hasil tersimpan di `storage/logs/rejify-final.json`. Ini menggantikan hitungan regresi lama; pengujian terarah tidak dijumlahkan.
- `tests/browser/store-race.php`: dua proses PHP bersamaan pada skema MySQL sementara membuktikan tepat satu pembuatan toko berhasil dan permintaan kedua 409. Skema sementara dibuang setelah pengujian.
- Pengujian kalender meliputi tanggal akhir bulan, tahun kabisat, beberapa periode dan legacy hari. Pengujian gateway membuktikan 31 Januari → 29 Februari → 31 Maret serta replay tidak memperpanjang dua kali. Provider tetap simulasi.
- `npm run check` dan `npm run build` lulus. Peringatan ukuran bundle dan modul realtime impor statis/dinamis masih ada; tidak ada galat build.
- `node tests/browser/platform-operations.mjs`: 23 tujuan halaman, 390/768/1024/1280/1440 px, ID/EN dan tema terang/gelap; uji overflow, sidebar, tooltip keyboard, batas lima data, profil anggota dan input kata sandi lulus.
- `node tests/browser/platform-operations.mjs --scaled`: lulus pada 1152/1536 CSS px dengan deviceScaleFactor 1,25. Ini simulasi skala layar, bukan pengaturan zoom native Chrome.
- `node tests/browser/marketing-ui.mjs`: lulus pada 390/768/1440, ID/EN dan dua tema; kode, komisi, overflow serta urutan pembuatan/masuk sandbox pribadi diperiksa.
- `node tests/browser/subscription-ui.mjs`: modal paket bulanan dan aktivasi, date picker, pratinjau server serta akses footer diperiksa pada 390/768/1440 dan dua tema.
- Bukti visual: [daftar toko](screenshots/rejify/platform-stores-light.png), [profil anggota mobile](screenshots/rejify/platform-profile-390-light.png), [marketing mobile](screenshots/rejify/marketing-390-dark.png), [modal aktivasi](screenshots/rejify/payment-390-light.png), [footer aktivasi](screenshots/rejify/payment-footer-390-light.png).

Batas verifikasi: browser memakai respons API sintetis; integrasi server diperiksa Pest dan race MySQL. Tidak ada deployment publik. Uji zoom native 125%, GPS fisik, email masuk, gateway sandbox milik penyedia dan operasi worker/scheduler terus-menerus tetap menjadi gerbang beta eksternal, bukan klaim yang dibuktikan oleh simulasi lokal ini.

Koreksi akhir: perpanjangan aktif selalu dimulai pada akhir periode yang masih berlaku, meskipun tanggal pilihan lebih jauh; aktivasi setelah kedaluwarsa memakai anchor baru. Regresi penuh diulang: 284/284 tes, 3.853 asersi. Kompilasi semua template Blade (`herd php artisan view:cache`) juga lulus. Pengulangan browser yang bertepatan dengan build sempat gagal memuat chunk yang sudah diganti; pengulangan dilakukan setelah build selesai.

Pengulangan browser setelah build final: platform-operations.mjs lulus seluruh 23 tujuan, lima ukuran, dua bahasa dan dua tema. Tidak ada galat runtime atau overflow halaman yang terdeteksi.

### UI per fitur — tahap 1, 17 Desember 2026
Tombol pemuatan ulang Perbarui dihapus dari Super Admin dan admin toko, termasuk antrean, dapur, reservasi dan ringkasan. Penanganan retry ketika gagal, penyimpanan dan rekonsiliasi dipertahankan. TypeScript/build lulus. Browser empat halaman terkait pada lima ukuran, ID/EN dan dua tema lulus tanpa tombol Perbarui. Pemeriksaan visual halaman ringkasan dilakukan di Chrome; verifikasi lanjutan menggunakan build terbaru setelah reload.

Tahap 2: aksi Toko & pengguna dan pelanggan memakai ikon, tooltip, label aksesibel dan area klik 44 px. Modal akses mendapat header lembut, sudut 20 px dan spasi terkelompok. TypeScript/build serta regresi halaman toko ID/EN dua tema dan lima ukuran lulus. Modal akses diperiksa langsung pada Chrome dengan zoom asli 125% (bukti chrome-native-125.png dan access-native-125.png). Ikon dirapatkan ke satu deret setelah tinjauan visual. Pengujian pelanggan dilanjutkan dalam inventaris dialog admin toko.

Tahap 2 selesai: tab profil sempat saling menutupi pada layar kecil; tab diganti strip bergulir dengan navigasi panah keyboard. Pengulangan browser lima ukuran ID/EN dua tema lulus. customer-dialog-ui.mjs lulus modal pelanggan 390/768/1440 dua tema.

Tahap 3: switch trial dipindahkan ke sisi kanan header; durasi dan paket satu baris mulai breakpoint sm, ditumpuk pada ponsel. Uji browser lima ukuran, dua bahasa dan tema lulus; pratinjau serta aturan pendaftaran berikutnya tetap dipertahankan.

Tahap 4: ikon profil/aktivasi, modal profil dengan tinggi minimum stabil, tanggal zona toko, status chip, kuota dan keadaan kosong diperbarui. Browser toko/langganan pada 390/1440 kedua tema lulus; pengujian modal aktivasi juga dijalankan. Histori dan aturan pembayaran tidak diubah.

Tahap 5: katalog paket memilih versi bulanan terkini untuk satu toko; versi lama dipisahkan pada Riwayat paket. Form kuota anggota menghitung di luar satu admin. Default legacy mendapat pengganti tanpa perubahan referensi historis. 33 tes langganan/SaaS/akun lulus; browser paket dan aktivasi 390/768/1440 dua tema lulus.

Tahap 6: laporan memakai empat kartu sejajar desktop, dua tablet dan satu ponsel; jumlah toko ada pada rincian. Kontrol demo dihapus dan parameter lama diabaikan server termasuk CSV. 14 tes langganan/laporan lulus. Uji browser laporan 390/1440 dua tema dan pemeriksaan visual screenshot lulus.

Tahap 7: ekspor dan catat cashflow dikelompokkan dengan gap 12 px; pilihan demo dihapus, server selalu mengecualikan demo untuk daftar/ringkasan/CSV. Modal cashflow mengikuti pola modern. 20 tes cashflow/langganan lulus; browser 390/1440 dua tema dan tinjauan visual header lulus.


## Penyempurnaan UI — penutupan verifikasi lokal per fitur

Cakupan Super Admin dan admin toko dikerjakan berurutan. Refresh manual dihapus tanpa menghapus retry saat gagal, simpan, rekonsiliasi atau pemuatan otomatis. Aksi toko/pelanggan/langganan memakai ikon 44 px, label aksesibel dan tooltip. Pola dialog Materialize modern diterapkan ke dialog aktif bersama, dengan judul panjang membungkus, tombol tutup mendapat ruang, konten bergulir dan footer dapat dijangkau.

Trial menempatkan switch di header kanan dan durasi/paket satu baris pada layar besar. Profil memakai lima tab stabil, kartu identitas terpisah, chip status, tanggal zona toko dan kuota. Perbaikan hasil visual: tab profil ponsel tidak lagi bertumpuk, kolom tabel tidak memecah huruf angka, pratinjau pengumuman tidak masuk baris tombol, kesalahan formulir pelanggan/AI/pengumuman tampil inline, dan respons preview pembayaran kedaluwarsa diabaikan.

Katalog paket menyaring versi terkini yang published, bulanan dan satu toko. Pengganti default lama dibuat dengan transaksi tanpa menulis ulang snapshot/hak lama. Kuota ditampilkan 1 admin + N anggota, user_limit tetap total akun. Laporan mempunyai empat kartu yang disepakati. Cashflow menempatkan ekspor dekat Catat cashflow. Kedua API dan CSV menolak pengaktifan demo melalui include_demo lama, termasuk sandbox dengan pemilik non-demo.

Validasi final: Herd Pest **286 lulus, 3.870 asersi**, bukti storage/logs/ui-final-tests.json; npm run check dan npm run build lulus, log ui-final-build.log. Peringatan bundler ukuran chunk dan campuran impor realtime tetap ada tanpa kegagalan build. Regresi browser platform 23 tujuan pada 1440/1280/1024/768/390, Indonesia/Inggris, terang/gelap lulus; pengulangan scaled terpisah juga lulus. subscription-ui, marketing-ui, customer-dialog-ui dan materialize-interactions lulus pada build final. Tidak ada provider nyata dipanggil untuk pengujian ini.

Inventaris dialog, hasil per aksi dan bukti screenshot ada di [UI_MODAL_AUDIT.md](UI_MODAL_AUDIT.md), JSON inventaris dan 16 lembar review. Admin toko memakai sandbox privat marketing melalui server lokal; konsol platform memakai respons API sintetis. Screenshot ditinjau langsung selain pemeriksaan overflow/runtime. Zoom asli 125% diatur lewat menu Chrome, indikator direkam; Ringkasan/Langganan/Anggota/Pembayaran/Aktivitas dibuka memakai UI native. Bukti profile-*-native-125.png serta chrome-audit-native-125.png; zoom awal 100% dipulihkan pada kedua jendela. Ini terpisah dari simulasi deviceScaleFactor.

Sesudah pemulihan Herd yang sempat berhenti, pemeriksaan rejify:prepare-local melaporkan **0 konflik aktif, 0 akun tanpa kode referral**. Tujuh akun audit awal ditandai demo tanpa menghapus histori. Tidak ada deployment, migrasi publik atau penghapusan transaksi. Layanan eksternal yang belum diverifikasi tetap tercatat pada BETA_READINESS.md.

Pemeriksaan tambahan menemukan jalur pesan kesalahan modal AI/pengumuman masih memakai notifikasi bersama: diperbaiki menjadi inline dan direset ketika dialog dibuka kembali; kegagalan simpan pengaturan halaman tetap memakai notifikasi yang terlihat. TypeScript/build diulang setelah perbaikan ini. Kegagalan awal skrip galeri berasal dari locator dialog yang berpindah ke induk setelah anak ditutup, diperbaiki dengan pemeriksaan jumlah dialog.

Penutupan tambahan: galeri foto bersarang lulus menggunakan foto sintetis tanpa mengubah katalog. Total inventaris akhir **94 skenario**: 60 admin toko, 27 platform, 7 bersarang; nol temuan overflow/runtime pada audit tersimpan. Akun audit total delapan ditandai demo. TypeScript/build terakhir kembali lulus sesudah perbaikan pesan error.

Uji validasi eksplisit AI dan pengumuman (--validation) lulus: respons 422 terlihat pada alert di dalam dialog, input/dialog tetap terbuka; empat dialog terkait kembali lulus, nol error runtime. Bukti ai-0-validation.png dan announcements-0-validation.png.


## Dashboard ringkas, laporan tanpa batas 92 hari, dan showcase 20 akun

- [x] Aktivitas terbaru dibatasi lima pada API dashboard dan tampilan. Selengkapnya menuju `/platform/audit`, yang tetap berpagination dan menyimpan seluruh aktivitas.
- [x] Teks maksimal 92 hari dihapus. API JSON/CSV menerima rentang lebih panjang dengan validasi urutan tanggal. Agregasi pembayaran/refund menggunakan cursor dan konversi zona waktu, tanpa membangun satu cabang CASE SQL per hari. Tes satu tahun penuh (365 baris) dan validasi tanggal lulus.
- [x] Command lokal `rejify:clean-qa` menyediakan preview dan `--apply`, memakai pasangan identitas QA teridentifikasi, mengecualikan Super Admin. Penghapusan logis, pencabutan sesi/menu/referral dan arsip toko tidak membuang order, pembayaran atau audit. Hasil lokal: **72 akun**, **62 toko**, **317 order sebelum dan sesudah**. Laporan detail di storage/app/private/rejify/qa-cleanup-apply.json. Laporan testing terpisah agar tidak menimpa bukti lokal.
- [x] `RejifyShowcaseSeeder` menyediakan **20 akun login** bernama tetap: 12 pemilik toko, 6 anggota, 2 marketing. Dua kasir teknis tambahan hanya untuk sandbox marketing, di domain demo.rejify.test. Akun demo lama yang sudah jelas dan Super Admin dipertahankan.
- [x] Data lokal: 12 toko, 72 produk, 36 order/36 baris penjualan, 108 item stok/aset, 12 reservasi, 12 audit aset, 60 baris cashflow, 12 akun poin. Kategori/subkategori, varian/foto, resep, konversi/penerimaan bahan, kemasan, promosi/voucher/poin, meja/QR, shift/dapur, rekening, status langganan, referral/komisi, keamanan, pengumuman dan sandbox terisi. AI/gateway simulasi hanya pada sandbox; seeder tidak memanggil provider, mengaktifkan layanan atau mengganti konfigurasi maintenance.
- [x] Seeder dijalankan ulang di lokal tanpa menggandakan histori. Tes mempertahankan snapshot baris penjualan dan saldo yang diedit. Akun/toko yang dihapus tidak lagi mengisi daftar operasional dan status langganan aktif. Tidak ada konflik admin multitoko dan tidak ada akun tanpa referral.
- [x] Verifikasi: **289 tes / 3.900 asersi lulus** melalui Herd (storage/logs/showcase-tests.log); TypeScript lulus; build lulus (showcase-build.log), peringatan chunk/realtime sebelumnya tetap nonfatal. Pint pada file baru/laporan dan diff-check lulus.
- [x] Chrome build akhir: dashboard/laporan pada 1440/1280/1024/768/390, Indonesia/Inggris dan terang/gelap lulus; assertion lima aktivitas, tautan audit dan tidak adanya teks 92 hari lulus. Login nyata akun Budi dan Dian serta 11 halaman data contoh lulus, tanpa error runtime; screenshot 1440/390 ada di docs/screenshots/rejify/showcase. Pembaruan skrip audit menggunakan akun marketing bernama tetap, sehingga tidak membuat akun QA acak lagi.

Panduan login, daftar 20 akun, lokasi contoh per fitur, status khusus toko, serta perintah seeder/pembersihan ada di [DEMO_GUIDE.md](DEMO_GUIDE.md). Password hanya untuk akun contoh baru; password lama dipertahankan. Laporan bisnis dan CSV tetap mengecualikan demo; angka kosong pada laporan platform tidak diisi pemasukan palsu. Konfigurasi maintenance lokal sedang aktif saat verifikasi: akses baca diuji tanpa menonaktifkannya; gunakan sandbox marketing untuk simulasi transaksi. Tidak ada deployment atau penghapusan histori.

Temuan seeder diselesaikan mengikuti sistem: subkategori memakai category_id ke kategori anak (tidak menambah kolom subcategory_id), pemetaan kemasan diisi sebelum checkout, skema komisi memakai created_at, reservasi fixture lokal tidak menonaktifkan maintenance. Uji awal browser yang gagal karena selector tombol login/heading marketing disesuaikan ke label aktual, lalu pengulangan lulus.


## UAT tahap 1 dan staging terbatas — 19 Desember 2026

- [x] Teks cashflow/laporan yang ditandai dihapus; data/perhitungan tidak diubah.
- [x] Include-demo referral dihapus dan diabaikan server. Staf sandbox ditandai demo saat dibuat, migrasi fixture lama idempoten tanpa mengganti kode atau komisi.
- [x] Switch AI di header. State global dan dialog terpisah, Atur toko mengambil konfigurasi tersimpan; batal/422/simpan tidak menimpa input global.
- [x] Herd Pest penuh final **294 lulus / 3.966 asersi**; TypeScript dan build lulus. Browser platform tiga fitur lulus lima ukuran/dua bahasa/dua tema; AI enam kombinasi plus batal/422/retry; admin toko nyata **21 dialog, nol temuan/runtime error**.
- [x] Staging Docker/MySQL terisolasi terpasang, 20 akun contoh, 84 produk, 42 order. Queue/scheduler/Reverb berjalan; heartbeat ada, failed jobs nol. Masalah awal line ending entrypoint dan GD WebP ditemukan lalu diperbaiki sebelum penerimaan.
- [x] Firewall UFW dan Docker IPv4/IPv6 aktif/persisten dengan rollback terjadwal saat aktivasi; SSH baru dan empat situs lama lulus. Port DB/internal tidak terjangkau dari luar.
- [x] Caddy staging dengan gerbang/noindex dimuat setelah backup dan validasi. Smoke HTTP nyata **21 pemeriksaan** lulus menggunakan TLS domain VPS yang sudah valid + header Host staging; belum pengganti verifikasi domain staging asli.
- [x] Backup awal dan restore probe lulus (42 order); backup harian privat aktif. Belum ada backup offsite.
- [ ] DNS A rejify → 43.173.11.96 belum tersedia; sertifikat/domain asli dan browser staging menunggu DNS pengguna.
- [ ] Kredensial Xendit test/XenPlatform belum tersedia; langganan dan QRIS provider nyata belum diuji. Gateway tetap disabled/test dan staging menolak live.
- [ ] Operator perlu menyiapkan 2FA pada URL staging asli; MFA tidak dilewati demi pengujian.

Bukti lengkap: [ACCEPTANCE_UAT.md](ACCEPTANCE_UAT.md), [STAGING_RUNBOOK.md](STAGING_RUNBOOK.md), `docs/evidence/staging/`. Tidak ada deployment produksi atau uang nyata. Maintenance lokal yang sebelumnya aktif dipertahankan.


## Verifikasi DNS dan HTTPS subdomain — 19 Desember 2026

DNS A rejify.akbararkana.com telah terverifikasi menuju 43.173.11.96 dengan TTL 300. Sertifikat HTTPS subdomain asli valid. Akses tanpa gerbang menghasilkan 401 sesuai rancangan. Seluruh 21 pemeriksaan HTTP diulang pada subdomain asli (tanpa Host alternatif), lulus dengan verifikasi TLS aktif. Chrome berhasil login pemilik Budi dan marketing Dian pada URL asli, nol runtime error. Bukti `docs/evidence/staging/http-smoke-domain.json`, `browser-domain.json`, serta `docs/screenshots/rejify/staging-*-domain.png`.

Blokir DNS/TLS sebelumnya sudah terselesaikan. Staging terbatas kini aktif pada https://rejify.akbararkana.com. Kredensial Xendit test/XenPlatform belum disediakan sehingga kedua alur provider nyata tetap belum terverifikasi; gateway tetap disabled/test. Operator masih perlu mendaftarkan 2FA sebelum mengakses API Super Admin. Tidak ada deployment produksi.


## Kesamaan lokal dan sign in — 19 Desember 2026

Permintaan pengguna diperjelas pada bagian sign in. Perbandingan runtime awal dengan lokal menunjukkan **1.061 berkas sama**, nol perbedaan kode/aset. TypeScript dan build terbaru lulus. Image kemudian diperbarui dari build yang sama dengan pengecualian file SQLite bawaan kosong (nol pengguna); MySQL dan data staging tidak direset. Backup dibuat sebelum update, cache diulang, 21 pemeriksaan HTTPS lulus, empat situs lama tetap 200/302 sesuai baseline.

Perbedaan sign in berasal dari Basic Auth browser pada reverse proxy, bukan form rejify. Kandidat penghapusan gate disiapkan dan didokumentasikan pada [STAGING_DIRECT_LOGIN.md](STAGING_DIRECT_LOGIN.md). **Belum diterapkan:** peninjauan persetujuan otomatis menolak tindakan karena izin awal mensyaratkan staging terbatas; diperlukan persetujuan eksplisit penghapusan kontrol akses luar. Login aplikasi, firewall, 2FA dan mode test tidak diusulkan untuk dilemahkan.


## Login langsung seperti lokal — disetujui dan diterapkan

Pengguna secara eksplisit menyetujui penghapusan popup username/password staging. Hanya blok Basic Auth untuk domain rejify dihapus setelah backup, validasi Caddy dan reload; domain VPS lain dipertahankan. `/login` sekarang 200 tanpa Authorization tambahan, API sesi anonim tetap 401. **21 pemeriksaan HTTPS tanpa Basic Auth lulus**, Chrome pemilik dan marketing berhasil login tanpa kredensial browser. Screenshot `docs/screenshots/rejify/staging-direct-login.png`; bukti HTTP/browser pada `docs/evidence/staging/` diperbarui.

Konfigurasi terverifikasi: `two_factor_required=true`, gateway mode test (belum diaktifkan karena kredensial belum tersedia), UFW active, failed_jobs nol. Empat situs VPS lama tetap 200/302 sesuai baseline. Status sebelumnya yang menyebut persetujuan penghapusan gate masih tertunda telah terselesaikan. Tidak ada perubahan password pengguna, penghapusan data, penonaktifan 2FA atau pembayaran live.


Akses MySQL desktop melalui SSH disiapkan: bind lokal 127.0.0.1:13306, autentikasi database berhasil, 87 tabel terdeteksi tanpa perubahan data. Password disimpan hanya pada berkas privat .cache yang diabaikan git. Tidak membuka port MySQL publik. Script buka/tutup dan panduan ada di STAGING_RUNBOOK.md.


## 2FA opsional pada Profil saya — selesai lokal dan staging

Sesuai permintaan terbaru, Super Admin, admin toko, anggota yang dibuat admin dan marketing dapat mengaktifkan/menonaktifkan 2FA **miliknya sendiri** melalui Profil saya. Tidak lagi ada form wajib 2FA pada shell platform. Status pending, QR/kunci manual, verifikasi TOTP, recovery codes sekali pakai/regenerasi, konfirmasi kata sandi dan disable tersedia. Akun yang sudah aktif tidak direset; login tetap meminta faktor kedua sampai pengguna menonaktifkannya.

Lokal: **297 tes/4.070 asersi lulus**; 13 tes terarah/185 asersi. TypeScript dan build lulus. Browser lokal dan staging lulus lifecycle penuh serta 12 kombinasi ukuran/tema/bahasa. Profil Super Admin, pemilik/admin dan anggota terverifikasi langsung pada URL online; bukan hanya mock. Kunci/QR disamarkan dalam screenshot. Pemeriksaan visual menemukan masalah encoding pada footer saat penyuntingan; diperbaiki dan build diulang sebelum rilis.

Staging diperbarui setelah backup, tanpa reset database atau histori. Flag wajib 2FA lama tidak lagi digunakan; konfigurasi server lama dibersihkan. 21 smoke HTTP lulus, failed jobs nol, 20 akun showcase/42 order tetap, firewall aktif, pembayaran mode test, empat situs VPS lain tetap sehat. Panduan dan bukti: [OPTIONAL_2FA.md](OPTIONAL_2FA.md). Ini menggantikan catatan sebelumnya yang menyatakan operator wajib enroll/MFA_REQUIRED.


## Persiapan Xendit test dan demo reviewer

Pengguna belum mempunyai akun Xendit dan membutuhkan demo untuk peninjauan. Staging publik tetap tersedia melalui form login rejify. Akun yang disiapkan untuk reviewer: budi.santoso@rejify.test (admin toko Kopi Senja), eko.prasetyo@rejify.test (staf), dian.puspita@rejify.test (marketing/sandbox), password contoh sesuai DEMO_GUIDE.md. Tidak memberikan akun Super Admin atau rahasia server kepada pihak eksternal.

Perbaikan kompatibilitas API v3 test: entity_type CORPORATION, undangan email false, webhook recipient MASTER_ACCOUNT. Status LIVE yang dikembalikan subakun test tidak berarti aktivasi dana nyata. Checkout dev.xen.to diizinkan hanya dalam mode test; host palsu/HTTP ditolak. Tambahan kartu koneksi QRIS di halaman Langganan menyediakan consent, sambungkan, kesalahan inline/retry, periksa status dan tautan pengaturan QRIS; saat gateway platform belum siap, aksi belum diaktifkan.

Herd Pest penuh **299 tes/4.081 asersi lulus**; uji terarah 21 tes/132 asersi. TypeScript/build lulus, UI koneksi 12 kombinasi ukuran/tema/bahasa lulus (respons provider sintetis). Pembaruan staging setelah backup berhasil; 21 smoke HTTP lulus. Browser nyata akun Budi membuka **12 modul**, nol error API/runtime. Data staging tetap 20 akun showcase, 84 produk, 42 order; failed jobs nol, firewall aktif, 2FA opsional. Gateway tetap disabled/test, belum ada pengujian provider nyata atau uang nyata.

Panduan pendaftaran, kredensial, webhook dan jalur demo: [XENDIT_TEST_SETUP.md](XENDIT_TEST_SETUP.md). Template kredensial privat `.cache/xendit-test.env` tersedia tanpa isi secret dan diabaikan git. Berikutnya menunggu pengguna mendaftarkan akun Xendit, lalu development secret, webhook token, Business ID master dan fitur xenPlatform test disiapkan. Tidak mengirim pesan/undangan kepada Xendit atau kontak lain.

### Investigasi perpanjangan admin@kasiraja.test (belum selesai)
- Pengguna melaporkan gagal pada akun toko dan melalui Super Admin, di lokal dan staging.
- Kode akun toko menonaktifkan checkout saat gateway belum siap; jalur Super Admin menggunakan verifikasi manual dan pemeriksaan kuota/masa berlaku tersendiri. Penyebab aktual kegagalan manual belum direproduksi.
- Pemeriksaan SSH `artisan about` berhasil, staging aktif. Log yang dapat dibaca hanya memuat error seeder lama, bukan bukti kegagalan perpanjangan saat ini.
- Pemeriksaan data akun melalui SSH tertahan timeout peninjauan izin otomatis. Herd lokal tidak aktif; koneksi MySQL localhost gagal. Percobaan tes tidak berjalan (bootstrap vendor/autoload.php dinyatakan tidak dapat dibaca oleh runner); belum ada hasil regresi baru.
- Belum mengubah masa berlaku, histori pembayaran, kode bisnis, atau merilis perubahan. Menunggu pesan error modal Super Admin dan pemulihan akses diagnostik.

### Lanjutan diagnosis perpanjangan — akses eksekusi masih terblokir
- Pengguna secara eksplisit mengizinkan startup Herd/MySQL serta perbaikan dan verifikasi lokal/staging.
- Startup Herd/MySQL melalui exec_command dengan require_escalated, retry Herd sekali, pemeriksaan SSH read-only, dan launch Herd melalui Computer Use semuanya tertahan timeout automatic permission approval review. Tidak ada penolakan teknis aplikasi yang dapat disimpulkan dari timeout ini.
- Tidak ada bukti layanan berhasil dinyalakan, reproduksi baru, perubahan kode bisnis, perubahan data akun, atau deployment pada percobaan ini.
- Diperlukan pemulihan akses eksekusi atau startup layanan oleh pengguna sebelum diagnosis berbasis data dapat dilanjutkan. Status milestone tetap belum selesai/belum teruji.

### Pemeriksaan setelah pengguna mengaktifkan layanan lokal
- Inventaris browser/aplikasi menunjukkan Herd aktif dan tab http://kasiraja2.test/platform/plans tersedia. Kendala bukan lagi sekadar layanan yang belum dinyalakan.
- Proses dalam sandbox tetap tidak dapat menjangkau MySQL localhost. CLI Herd di sandbox juga gagal mendeteksi aplikasi Herd. Menjalankan diagnosis di luar sandbox, SSH, dan membaca tab browser tertahan timeout automatic permission approval review.
- Script read-only .cache/inspect-renewal.php dilengkapi status langganan, paket historis/terkini, pemakaian kuota termasuk produk terhapus, dan kesiapan gateway. Tidak mencetak kredensial atau mengubah data.
- Diagnosis aktual dan pengujian dua jalur masih belum selesai. Belum ada patch kode bisnis atau deployment. Pengguna dapat menjalankan script diagnostik langsung untuk mengatasi hambatan akses sesi ini.

### Patch perpanjangan legacy admin@kasiraja.test — implementasi lokal, penerimaan belum selesai
- Data diagnosis dari pengguna: owner #2 adalah demo, tenant #107, trial berakhir 19 Desember 2026, paket Pro historis #12 unit day/multitoko, total dua toko, gateway_ready=false. Status arsip kedua toko belum tersedia pada output tersebut.
- Aktivasi Super Admin kini menghitung toko dan keanggotaan pada toko aktif, mengabaikan produk terhapus logis. Arsip dan histori tidak dihapus. Dua toko yang masih aktif tetap ditolak sesuai aturan satu toko.
- Pemilihan paket aktivasi mengenali code paket historis sehingga Pro lama memilih Pro bulanan terkini; daftar API menyertakan plan_code. Tampilan kuota toko juga mengabaikan arsip.
- Akun toko dapat mengajukan perpanjangan tanpa gateway melalui endpoint owner-only /api/v1/billing/renewal-requests. Permintaan disimpan pada Audit platform, idempoten berdasarkan request_key, tidak membuat pembayaran lunas atau memperpanjang akses. Super Admin tetap memverifikasi pembayaran melalui Langganan toko.
- Regresi awal PlatformSubscriptionsTest: 15 lulus / 163 assertion, sebelum perubahan lanjutan endpoint pengajuan dan kuota entitlements. TypeScript dan build lulus. Sintaks Billing serta tes tambahan lulus.
- Regresi gabungan final, reproduksi browser, diagnosis data langsung, dan staging belum terverifikasi: eksekusi di luar sandbox/SSH tertahan timeout automatic permission approval review. Tidak ada deployment atau perubahan data akun.
- Untuk melanjutkan, jalankan skrip diagnosis yang kini menyertakan stores[].archived_at dan regresi gabungan. Jika kedua toko aktif, arsip fixture tambahan memerlukan pemeriksaan nama/keanggotaan; jangan melemahkan batas paket atau memindahkan histori secara otomatis.

### Verifikasi patch perpanjangan — hasil terbaru
- Diagnosis langsung lokal berhasil: tenant 107 mempunyai Demo Pusat #110 aktif dan Demo Cabang #111 sudah diarsipkan sejak 2026-12-17 05:26:42. Tidak diperlukan pengarsipan tambahan; histori/data akun tidak diubah pada diagnosis ini. Penolakan lama disebabkan hitungan toko termasuk arsip, di samping gateway_ready=false pada checkout mandiri.
- Regresi terkait: 35 tes / 312 assertion lulus. Regresi penuh melalui Herd dengan phpunit.xml asli dan memory_limit=512M: 301 tes / 4102 assertion, 0 error/failure/skip. Bukti docs/evidence/renewal/laravel-full.xml dan test-summary.json. TypeScript/build dan diff whitespace lulus.
- Percobaan suite di sandbox sebelumnya mempunyai 3 error keterbacaan gambar; suite asli di luar sandbox lulus seluruhnya. Vendor dan konfigurasi aplikasi tidak diubah untuk mengatasi pembatasan sandbox.
- Skrip .cache/verify-renewal-account.php lulus pengujian --fixture pada SQLite in-memory: mengarsipkan satu toko sintetis tambahan, pengajuan tanpa aktivasi, aktivasi manual, duplikasi idempoten, histori lama tetap. Skrip menolak production, mode live, dan pemilik non-demo; seluruh perubahan database rollback jika pemeriksaan gagal. Pengujian fixture ini bukan bukti aktivasi akun tenant 107 aktual.
- Paket terbangun .cache/rejify-release.tar.gz SHA256 c799f66694d171c8a93ac014fb84028dd916cde4e2f1bb59c63ffc7b9cfd6d55. Rilis staging yang teramati masih /opt/rejify-staging/releases/xendit-20261219T092409Z.
- Aktivasi akun aktual, unggahan/deployment staging dan browser masih belum selesai: automatic permission approval review timeout pada percobaan dan retry. Belum ada deployment atau aktivasi aktual yang dapat dinyatakan berhasil.
- Disiapkan .cache/finish-renewal.ps1: memeriksa hash paket, verifikasi/aktivasi demo lokal idempoten, unggah staging, backup, rilis dengan rollback aplikasi bila gagal, verifikasi demo staging, lalu browser showcase. Tidak mengubah password, firewall, atau konfigurasi gateway live. Skrip ini belum dijalankan end-to-end. Bukti layanan aktual akan disimpan ke docs/evidence/renewal/local-account.json dan staging-account.json setelah dijalankan; browser.json membedakan akun showcase Budi dari akun legacy admin yang diuji lewat layanan aplikasi.

### 22 Desember 2026 — Perpanjangan demo
Rilis staging renewal-20261222T164417Z setelah backup. admin@kasiraja.test aktif Pro hingga 22 Januari 2027 di lokal dan staging melalui layanan aplikasi. Akun staging dibuat terpisah karena sebelumnya belum ada. Demo Cabang lokal sudah diarsipkan. Delapan cek lulus per lingkungan. Chrome staging memakai Budi dan Super Admin untuk pengajuan, aktivasi dan pengulangan, serta mengecek pilihan Pro untuk admin@kasiraja.test. Tanpa pembayaran riil. iPaymu belum diuji. Bukti [lokal](evidence/renewal/local-account.json), [staging](evidence/renewal/staging-account.json), [Chrome](evidence/renewal/browser.json).

### 22 Desember 2026 — iPaymu sandbox
Staging ipaymu-20261222T170857Z setelah backup. Tanpa perubahan produksi. Demo Pusat (admin@kasiraja.test) memakai gateway QRIS lokal dan staging. Masa aktif tetap 22 Januari 2027.
- Herd lulus 304 tes, 4.152 pemeriksaan. TypeScript dan build lulus. [Hasil Laravel](evidence/ipaymu/laravel.xml).
- Smoke test lokal dan staging melalui API sandbox menerima URL checkout, data QRIS, gambar SVG 200, dan status pending. Baris uji sementara dibatalkan. Status lunas dan callback berulang diuji dengan HTTP fake. Pembayaran riil tidak diuji.
- Chrome lokal dan staging tanpa login pada 390, 768 dan 1440 px. Semua halaman HTTP 200, callback tanpa tanda tangan 401. [FAQ](evidence/ipaymu/staging-faq.png), [Refund](evidence/ipaymu/staging-refund.png), [Syarat](evidence/ipaymu/staging-syarat-ketentuan.png), [Kontak](evidence/ipaymu/staging-kontak.png).
- Belum terverifikasi: simulasi lunas dengan notifikasi asli dari iPaymu membutuhkan login dashboard sandbox. Gunakan tagihan staging baru. Localhost tidak menerima callback publik secara langsung. Jika status tidak pasti, tahan aktivasi manual hingga rekonsiliasi. Tinjau kebijakan sebelum pengajuan ke penyedia.

### Uji callback resmi iPaymu staging — QRIS
Tes Notify Success transaksi sandbox 262107, pesanan sintetis 43, Demo Pusat Rp10.000. Endpoint /api/v1/gateway/ipaymu menghasilkan HTTP 200 dan status success. Database menunjukkan paid pada 2026-12-22 17:17:11 UTC, satu kejadian awaiting_verification, bagian pembayaran review dan nol catatan kas sebelum konfirmasi kasir. Tagihan Pro 2383a6db-9944-48db-9435-ddd1ea717056 masih pending saat pemeriksaan ini. Masa aktif awal 2027-01-22 16:47:58 UTC.

### 23 Desember 2026 WIB — VA iPaymu sandbox
Transaksi 262184 Rp304.382 (Pro Rp299.000) menerima HTTP 200. Setelah perbaikan status escrow dengan PaidStatus paid dan SuccessDate serta restart OPcache staging, callback ulang menghasilkan paid dan satu event. Pro aktif dari akhir lama 22 Januari ke 22 Februari 2027 pukul 23.47.58 WIB. Herd --filter=ipaymu lulus 2 tes, 41 asersi. Perubahan langsung pada kontainer staging perlu disertakan dalam build berikutnya. Settlement dan produksi tidak diuji.

### 23 Desember 2026 WIB — Uji ulang image staging iPaymu
- Rilis escrow-20261222T184531Z aktif pada app, worker, scheduler dan reverb. App healthy. SHA256 IPaymu.php sama di lokal, sumber rilis dan image (1fb4cf735c0c36dd158c4b039869bbd5d59c2215a4226faca1ce06b5670cb3da).
- Herd filter ipaymu lulus 2 tes, 41 asersi. Simulator iPaymu sandbox mengirim dua callback HTTP 200.
- VA 262191 Rp304.382 paid. Pro demo aktif, satu event, akhir 22 Februari menjadi 22 Maret 2027 pukul 23.47.58 WIB.
- QRIS 262190 Rp10.000 paid. Pesanan sintetis 44 tanpa barang menerima 1000000 minor, menunggu verifikasi kasir. Checkout dibuat melalui layanan server. Tidak menguji penyelesaian kasir, settlement atau produksi.

### 26 Desember 2026 WIB — QRIS pelanggan staging
Demo Pusat, produk 86 Teh Melati Demo 2 × Rp10.000 + pajak Rp2.200. Checkout dan konfirmasi melalui layanan Laravel staging. Pesanan 45, simulator iPaymu 263325. Callback HTTP 200 sebelum dan setelah konfirmasi. Sebelum konfirmasi stok 10, laporan dan cashflow nol. Sesudah konfirmasi dan pengulangan stok 8, paid, queued, satu penjualan Rp22.200 dan satu pemasukan sale QRIS Rp22.200. Permintaan identik sukses tanpa perubahan, kunci baru ditolak karena sudah dibayar. Shift uji 15 ditutup. UI kasir dan settlement riil tidak diuji. Tanpa deployment.

### 26 Desember 2026 — QRIS melalui browser staging
- Kopi Senja (akun demo Budi, login Demo Pusat ditolak). Gateway sementara dikembalikan ke static. Chrome membuat pesanan takeaway #46 Rina Demo QRIS, Teh Lemon 1 × Rp28.000. Simulator sandbox 263327 HTTP 200 dua kali, sebelum dan setelah konfirmasi. Konfirmasi melalui dialog kasir browser terpisah karena Chrome lambat.
- Stok 100 menjadi 99, laporan 1–26 Des Rp120.000 menjadi Rp148.000, cashflow harian Rp0 menjadi Rp28.000 dengan satu baris #46. Setelah replay tetap satu pembayaran dan stok 99. Pelacakan dibuka ulang menunjukkan antrean lunas. Pembaruan otomatis saat tab tersembunyi tidak terverifikasi.
- Rilis staging qrui-20261226T053812Z memperbaiki petunjuk upload, tahap verifikasi, label belum dibayar dan nama gateway. TypeScript dan build lulus. Daftar pesanan dan cashflow dicek ulang pada rilis akhir. Dialog sebelum konfirmasi belum diulang setelah perubahan label. Tidak ada deployment produksi.
26 Desember 2026 — staging qrui-20261226T054259Z. Kata sandi admin demo disamakan dengan kredensial demo, Hash::check sebelumnya false. Polling SelfOrderTracking terus dijadwalkan saat hidden setiap 15 detik. TypeScript lulus. Verifikasi browser login dan transisi hidden belum selesai karena navigasi browser lambat dan sesi Budi masih aktif. Produksi tidak disentuh.
