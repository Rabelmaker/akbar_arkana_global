# Kesiapan beta rejify

Status lokal, belum siap rilis.

- [x] Verifikasi SVG asli dan varian terang/gelap, login, registrasi, pemasaran dan sidebar desktop.
- [x] Uji unduhan struk digital dan build frontend.
- [ ] Periksa cetak fisik, email aktual, ikon perangkat dan seluruh tampilan Super Admin.
- [ ] Validasi UI resep dan langganan pada semua ukuran dan kedua bahasa.
- [ ] Terapkan batas satu toko per pemilik dan staf, simulasi pemindahan akses lama serta validasi hak akses.
- [ ] Lengkapi konsol Super Admin, pemantauan anomali, privasi lokasi dan audit.
- [ ] Jalankan regresi menyeluruh, pemeriksaan layanan dan persiapan rilis.

### Super Admin
- [x] Navigasi logo, dashboard ringkasan, log dan tinjauan keamanan dasar, uji blokir sementara.
- [ ] Peta, grafik pertumbuhan, validasi GeoIP dan GPS, pengiriman Reverb, scheduler dan worker aktif, pengujian browser mobile serta migrasi satu toko.

### Pembaruan 16 Desember · kontrol beta

- [x] Uji layout 22 halaman, navigasi ringkas, dua bahasa dan tema dengan data sintetis. Bukti di PROGRESS.md.
- [x] Uji persetujuan 2FA, kode pemulihan, konflik toko, perlindungan admin terakhir saat pemindahan, pembatalan penangguhan, antrean terisolasi dan pengiriman Reverb sintetis.
- [ ] Wajibkan 2FA untuk beta sesudah pendaftaran dan penyimpanan kode pemulihan. Verifikasi login ulang dan pencabutan sesi pada perangkat kedua.
- [ ] Tinjau konflik keanggotaan melalui Akun pengguna. Konfirmasi admin pengganti tiap toko dan evaluasi paket lama dengan kuota lebih dari satu sebelum membuka beta. Jangan mengubah histori.
- [ ] Validasi GeoIP lokal, GPS perangkat dengan izin, kanal privat Reverb, scheduler dan worker berkelanjutan, gateway, email dan pemulihan backup. Tampilan layanan yang belum terverifikasi tidak menjamin layanan berjalan.
- [ ] Audit semua label dan dialog secara manual, zoom browser 125%, serta alur transaksi pelanggan selama penangguhan. Uji browser berbasis fixture tidak menggantikan pengujian integrasi ini.

### Verifikasi lokal 17 Desember 2026

- [x] OTP saat login ulang dan otorisasi kanal platform dengan 2FA wajib pada fixture. Sesi dua perangkat sintetis dan token pengingat pengguna dicabut, sesi akun lain tetap ada.
- [x] WebSocket privat bertanda tangan pada kanal uji acak. Otorisasi kanal admin diperiksa terpisah melalui API.
- [x] Penangguhan menolak pesanan QR baru. Setelah pemulihan, pesanan yang sama dapat diajukan.
- [x] Sinyal scheduler dan worker terbaca lintas proses untuk satu siklus pada antrean terisolasi. Email tertangkap transport array dan gateway diuji dengan simulasi.
- [x] Pemulihan MySQL dengan dua skema sementara, satu snapshot sintetis dan checksum yang cocok. Kedua skema uji sudah dibuang.
- [x] Chrome menguji izin lokasi diterima, ditolak dan tidak dipilih menggunakan koordinat simulasi. Estimasi IP diuji dengan pembaca sintetis. Skala layar 1,25 disimulasikan.
- [ ] Sebelum beta eksternal, konfirmasi pendaftaran admin dan kode pemulihan sebelum mewajibkan 2FA. Tinjau tiga paket lama berkuota beberapa toko. Tidak ada akun multitoko aktif tanpa penetapan pada pemeriksaan lokal di luar sandbox.
- [ ] Verifikasi layanan terus-menerus, kanal admin dari browser yang login, email masuk, gateway sandbox penyedia, cadangan terjadwal dan pemulihan lengkap. Herd belum memiliki ekstensi GeoIP. GPS perangkat fisik perlu origin aman. Audit dialog dan zoom asli ditutup oleh pembaruan UI lokal berikut.


### Model satu toko dan penyempurnaan UI — hasil akhir 17 Desember 2026

Bagian ini menggantikan checklist model lama tentang cabang, pemilihan toko utama dan admin pengganti. Model saat ini tidak memindahkan akun antar toko dan tidak mengangkat admin kedua.

- [x] Model satu toko nyata satu admin, anggota satu toko, endpoint admin lama ditutup, marketing tanpa toko nyata.
- [x] Pengelolaan gabungan, edit anggota, tindakan sensitif dengan kata sandi/alasan, penghapusan logis dan pencabutan sesi, histori tetap disimpan.
- [x] Paket baru bulanan dengan billing anchor; manual, checkout dan webhook memakai layanan periode yang sama. Snapshot hari historis dipertahankan. Tahun kabisat dan replay webhook diuji.
- [x] Referral otomatis dan backfill idempoten, komisi per akun, atribusi/tarif terkunci, demo marketing terisolasi dan terisi.
- [x] Lima segera berakhir + daftar lengkap, sidebar, tabel/pagination, modal paket/pembayaran/trial, keamanan, AI, maintenance, pengumuman, sandbox, laporan/cashflow, SEO server.
- [x] Seeder sesuai model baru; konflik sintetis ditangani tanpa membuang histori. Pemeriksaan lokal akhir nol konflik aktif dan nol akun tanpa kode.
- [x] Regresi Herd: 284 tes, 3.853 asersi; race MySQL dua proses lulus; TypeScript/build lulus. Browser platform 23 tujuan, marketing dan modal langganan lulus. Bukti dan perintah terdapat di PROGRESS.md.
- [ ] Gerbang eksternal yang belum dibuktikan: GPS perangkat fisik, gateway sandbox penyedia, pengiriman email nyata, kanal admin dengan browser login, worker/scheduler berkelanjutan dan pemulihan cadangan lengkap. Uji layar skala 1,25 dan fixture browser tidak menggantikan ini.
- [ ] Sebelum beta publik: selesaikan pendaftaran/penyimpanan pemulihan 2FA lalu wajibkan 2FA; evaluasi paket historis beberapa toko tanpa menulis ulang snapshot. Konfigurasi lokal tetap bukan bukti kesiapan produksi.

Tidak ada deployment publik atau penghapusan transaksi historis. Ringkasan MRR paket bulanan memakai harga snapshot per bulan; snapshot hari lama tetap dinormalisasi berdasarkan durasi historis.


### Penyempurnaan UI per fitur — verifikasi final lokal

- [x] Tombol refresh manual dihapus; pemuatan awal/filter/pagination/sesudah simpan dan coba lagi saat gagal dipertahankan.
- [x] Aksi ikon 44 px dengan tooltip dan nama aksesibel; dialog bersama modern, judul panjang aman, gulir dan footer dapat dijangkau.
- [x] Trial: switch di header kanan, durasi dan paket sejajar pada tablet/desktop.
- [x] Profil lima tab, kuota/status/tanggal lokal, aktivasi dan koreksi; katalog terkini hanya bulanan satu toko, satu admin + anggota; versi lama hanya histori.
- [x] Empat kartu laporan; demo selalu dikecualikan pada laporan/cashflow dan CSV meskipun parameter lama dikirim; ekspor bersebelahan dengan pencatatan cashflow.
- [x] Herd Pest final: 286 tes / 3.870 asersi lulus. TypeScript dan build lulus. Regresi platform 23 tujuan pada lima ukuran, kedua bahasa/tema lulus; langganan, marketing, pelanggan dan interaksi validasi/fokus lulus.
- [x] Audit dialog aktif dan tinjauan screenshot per skenario: lihat [UI_MODAL_AUDIT.md](UI_MODAL_AUDIT.md). Pemeriksaan browser asli 125% melalui menu Chrome terdokumentasi; lima tab profil dibuka melalui UI native dan zoom dipulihkan ke 100%.
- [x] Pemeriksaan data lokal: nol konflik admin multitoko aktif, nol akun tanpa referral. Akun audit ditandai demo; tidak ada transaksi historis dihapus.

Tidak ada deployment. Gerbang eksternal pada bagian sebelumnya tetap terbuka: bukti fixture dan pemeriksaan UI lokal tidak membuktikan email/provider pembayaran/AI nyata, GPS fisik, atau operasi layanan terus-menerus.


### Showcase lokal 20 akun dan penyederhanaan dashboard/laporan

- [x] Dashboard lima aktivitas + Selengkapnya ke audit berpagination.
- [x] Batas 92 hari laporan dihapus pada UI/API/CSV, urutan tanggal tetap tervalidasi; agregasi rentang panjang tidak menambah cabang SQL per hari.
- [x] 72 akun QA dihapus logis, 62 toko diarsipkan, seluruh 317 pesanan lama tetap ada. Akun nyata/Super Admin tidak menjadi sasaran.
- [x] Dua puluh akun login bernama/email jelas (12 pemilik, 6 anggota, 2 marketing) dan fixture fitur siap di lokal, idempoten dan menjaga histori. [Panduan demo](DEMO_GUIDE.md) memuat akun serta cara mencoba tiap modul.
- [x] Regresi penuh Herd 289 tes/3.900 asersi, TypeScript/build, matriks browser dashboard/laporan, login dan halaman fixture nyata lulus. Laporan data demo tetap dikecualikan dari angka bisnis.

Maintenance yang sudah aktif dipertahankan. Provider gateway/AI, email, status worker/scheduler dan kesehatan layanan tidak dipalsukan oleh seeder. Tidak ada deployment; gerbang eksternal sebelumnya tetap belum terverifikasi.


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

### Gate perpanjangan legacy (belum lulus end-to-end)
Patch lokal memperbaiki hitungan toko arsip dan pemilihan versi paket. Pengajuan dari akun toko tanpa gateway hanya mencatat permintaan ke Audit platform; aktivasi memerlukan verifikasi manual Super Admin. TypeScript/build lulus, regresi awal 15 tes/163 assertion lulus; regresi gabungan final, browser dan staging masih tertahan akses eksekusi. Perlu memastikan tenant #107 hanya mempunyai satu toko aktif dan menguji pengajuan → verifikasi → masa aktif baru tanpa mengubah histori. Staging belum diperbarui.

### Pembaruan gate perpanjangan (hasil terbaru)
- [x] Akar masalah lokal terkonfirmasi: satu toko aktif + satu arsip masih dihitung sebagai dua oleh implementasi lama; Pro historis mempunyai pengganti bulanan. Gateway mandiri belum siap.
- [x] Pengajuan manual owner-only, aktivasi Super Admin, kuota arsip, serta idempotensi diuji: 35 tes terkait; suite penuh Herd 301 tes / 4102 assertion lulus. TypeScript/build lulus.
- [x] Verifier diuji dengan fixture terisolasi termasuk pengarsipan ekstra tanpa menghapus histori.
- [ ] Aktivasi admin@kasiraja.test pada database lokal aktual.
- [ ] Deployment staging dan aktivasi akun aktual di staging.
- [ ] Regresi browser terhadap rilis baru; tests/browser/subscription-renewal.mjs disiapkan, belum dijalankan.
Blokir saat ini: peninjauan izin otomatis kehabisan waktu pada aktivasi aktual/unggah/akses browser. Tidak ada perubahan produksi. .cache/finish-renewal.ps1 menyediakan langkah terjaga yang dapat dijalankan melalui terminal pengguna; hasil aktual masih perlu dibaca sebelum gate dinyatakan lulus.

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
