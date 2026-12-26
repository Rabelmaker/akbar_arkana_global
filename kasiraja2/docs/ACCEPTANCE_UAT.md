# Penerimaan lokal dan staging rejify — 19 Desember 2026

## Hasil lokal

- Herd Pest penuh setelah perubahan staging: **294 tes lulus, 3.966 asersi**, 183.597 ms. Log `storage/logs/uat-staging-full-tests.log`. PHPUnit memakai SQLite in-memory, bukan database merchant lokal.
- TypeScript (`npm run check`) dan build (`npm run build`) lulus; `storage/logs/uat-build.log`. Peringatan bundler chunk besar/campuran impor realtime tetap ada.
- `AcceptanceJourneyTest`: 41 asersi melalui HTTP Laravel. Pendaftaran → referral otomatis → satu toko → staf → admin kedua ditolak → pembelian bahan → produk resep → shift → quote → checkout/pembayaran idempoten → dapur → laporan → refund memakai snapshot resep lama → stok kembali → penutupan shift tanpa selisih → isolasi toko/peran.
- Suite yang sama mencakup periode bulan kalender/Februari kabisat, snapshot lama, webhook ganda, penangguhan/penghapusan, referral, sandbox, kas, promosi dan modul operasi. Provider memakai HTTP fake; ini tidak membuktikan konektivitas Xendit nyata.
- `PlatformReferralIsolationTest`: kode staf sandbox lama tetap tersembunyi meskipun `include_demo=1`; backfill dapat diulang, kode tetap sama; pemilik marketing nyata tidak keliru ditandai demo karena mempunyai sandbox.
- Browser cashflow/laporan/referral: 390/768/1024/1280/1440 px, Indonesia/Inggris, terang/gelap lulus. `storage/logs/uat-platform-browser.log`.
- Browser AI: batal, validasi 422, simpan override, dan perubahan global belum disimpan tetap terjaga. Switch ada di header; 390/768/1440 px, dua tema lulus. `storage/logs/uat-ai-state.log`.
- Browser admin toko memakai akun contoh **Dian Puspita** dan sandbox privat pada server Herd nyata: pelanggan, pesanan, POS, shift, cashflow, staf, pengaturan, langganan; **21 dialog**, nol temuan overflow/runtime. `storage/logs/uat-store-browser.log`. Pemeriksaan ini tidak membuat order jual baru.
- Bukti perubahan ditinjau langsung: `docs/screenshots/rejify/ai-state-1440-dark.png`, `stage-cashflow-1440-light.png`, `stage-reports-390-light.png`, `stage-referrals-1440-dark.png`. Inventaris dialog menyeluruh dan zoom browser asli 125% sebelumnya tetap ada di [UI_MODAL_AUDIT.md](UI_MODAL_AUDIT.md); zoom asli tidak diklaim diuji ulang dalam putaran ini.

## Perbaikan yang selesai

Teks yang ditandai pada cashflow dan laporan dihapus. Referral selalu mengecualikan demo/sandbox, termasuk parameter kompatibilitas lama. Staf sandbox baru ditandai demo sebelum hook referral berjalan; migrasi mengoreksi fixture lama tanpa mengubah komisi/snapshot. Form AI global dipisahkan dari form dialog; Atur toko mengambil konfigurasi server yang tersimpan. Menyimpan override hanya memuat ulang pemakaian sehingga input global tidak hilang. Tidak ada panggilan provider saat membuka halaman AI.

## Staging nyata

Stack Docker terpisah pada `43.173.11.96`, nama proyek `rejify-staging`, PHP 8.4/Apache dan MySQL 8.4. Database, volume, env, akun operator dan kunci baru; tidak menyalin database lokal. Terdapat **20 akun showcase**, 84 produk, 42 order fixture, nol konflik keanggotaan toko nyata, nol failed jobs. Migrasi lengkap, WebP, tautan penyimpanan publik, config/view cache, queue, scheduler dan Reverb berhasil. Heartbeat worker/scheduler teramati.

`http-smoke.py` melakukan **21 pemeriksaan HTTP nyata** ke Caddy dan MySQL staging: sesi anonim 401; login pemilik/staf/marketing; data pelanggan/laporan; penolakan Super Admin bagi akun biasa; izin staf; masuk sandbox; akses lintas toko 404. Bukti `docs/evidence/staging/http-smoke.json`.

DNS staging belum tersedia. Probe menghubungkan HTTPS ke **akbararkana.com** dengan sertifikat situs tersebut yang valid dan header Host `rejify.akbararkana.com`. Tidak memakai opsi mengabaikan sertifikat. Hasil ini membuktikan rute Caddy/aplikasi staging, **belum membuktikan DNS dan sertifikat TLS rejify.akbararkana.com**. Browser publik staging masih menunggu DNS.

Gerbang staging: tanpa Basic Auth 401, dengan kredensial 200, header `X-Robots-Tag: noindex, nofollow`. Callback tanpa token tetap 401. Akses WebSocket hanya membuka transport; kanal privat masih membutuhkan otorisasi aplikasi. Super Admin wajib menyiapkan 2FA sebelum API platform dapat diakses; tidak dibuat konfirmasi 2FA palsu.

## Firewall, backup, dan layanan yang dipertahankan

UFW aktif/persisten: inbound hanya 22/tcp, 80/tcp, 443/tcp, 443/udp; outgoing diizinkan. Rantai khusus `REJIFY-PUBLISHED` pada DOCKER-USER membatasi trafik publik Docker IPv4/IPv6. Rollback 180 detik dipasang sebelum perubahan, dibatalkan setelah koneksi SSH baru serta empat situs lama lulus. Tidak mematikan password SSH atau mengubah kunci/port SSH tanpa mengetahui kebutuhan pemulihan pengguna.

Probe dari luar: 22/80/443 terjangkau; 3306/6379/18084/18085 tidak terjangkau. Ini pemeriksaan port terarah, bukan audit seluruh jaringan. Firewall panel penyedia belum dapat diperiksa.

Baseline dan sesudah perubahan: akbararkana.com 200; officecms.akbararkana.com 302; rabelmaker.tech 200; n8n.rabelmaker.tech 200. Container/aplikasi lain tetap berjalan.

Backup DB dan storage/app dibuat privat. Restore probe MySQL ke database sekali pakai lulus, 42 order cocok, probe dihapus. Timer harian 02:15 UTC + jitter aktif. Backup masih pada VPS yang sama; salinan offsite dan pemulihan jika VPS hilang belum disiapkan.

## Belum terverifikasi dan syarat penutupan

1. DNS A **rejify → 43.173.11.96**, lalu verifikasi HTTPS subdomain, login browser publik, 2FA operator dan gerbang staging pada URL asli.
2. Akun **Xendit test/XenPlatform** beserta development secret, callback token, business ID, subakun merchant dan kanal QRIS test. Jangan kirim secret dalam chat. Simpan aman pada `.env` lokal atau server, lalu hanya variabel gateway yang disalin.
3. Dua alur provider nyata: checkout langganan dan order QRIS; completed/expired, callback ulang, rekonsiliasi scheduler, jumlah/akun/currency salah, hasil redirect tanpa aktivasi palsu. Saat ini `XENDIT_ENABLED=false`, mode test; staging menolak mode live.
4. Refund provider hanya merekam status; reversal pembukuan/langganan memakai prosedur manual yang terdokumentasi, tidak otomatis memindah dana. Refund sebagian perlu ditinjau sesuai prosedur sebelum menyatakan alur finansial lengkap.
5. Provider AI, pengiriman email keluar dan kanal pembayaran live tidak diuji. MAIL_MAILER=array mencegah email contoh terkirim ke orang lain.

Tidak ada deployment produksi atau transaksi uang nyata. Status keseluruhan: lokal lulus; infrastruktur staging dan smoke backend lulus; pembukaan domain dan UAT Xendit masih tertahan kebutuhan eksternal di atas.


## Verifikasi DNS dan HTTPS subdomain — 19 Desember 2026

DNS A rejify.akbararkana.com telah terverifikasi menuju 43.173.11.96 dengan TTL 300. Sertifikat HTTPS subdomain asli valid. Akses tanpa gerbang menghasilkan 401 sesuai rancangan. Seluruh 21 pemeriksaan HTTP diulang pada subdomain asli (tanpa Host alternatif), lulus dengan verifikasi TLS aktif. Chrome berhasil login pemilik Budi dan marketing Dian pada URL asli, nol runtime error. Bukti `docs/evidence/staging/http-smoke-domain.json`, `browser-domain.json`, serta `docs/screenshots/rejify/staging-*-domain.png`.

Blokir DNS/TLS sebelumnya sudah terselesaikan. Staging terbatas kini aktif pada https://rejify.akbararkana.com. Kredensial Xendit test/XenPlatform belum disediakan sehingga kedua alur provider nyata tetap belum terverifikasi; gateway tetap disabled/test. Operator masih perlu mendaftarkan 2FA sebelum mengakses API Super Admin. Tidak ada deployment produksi.


## Login langsung seperti lokal — disetujui dan diterapkan

Pengguna secara eksplisit menyetujui penghapusan popup username/password staging. Hanya blok Basic Auth untuk domain rejify dihapus setelah backup, validasi Caddy dan reload; domain VPS lain dipertahankan. `/login` sekarang 200 tanpa Authorization tambahan, API sesi anonim tetap 401. **21 pemeriksaan HTTPS tanpa Basic Auth lulus**, Chrome pemilik dan marketing berhasil login tanpa kredensial browser. Screenshot `docs/screenshots/rejify/staging-direct-login.png`; bukti HTTP/browser pada `docs/evidence/staging/` diperbarui.

Konfigurasi terverifikasi: `two_factor_required=true`, gateway mode test (belum diaktifkan karena kredensial belum tersedia), UFW active, failed_jobs nol. Empat situs VPS lama tetap 200/302 sesuai baseline. Status sebelumnya yang menyebut persetujuan penghapusan gate masih tertunda telah terselesaikan. Tidak ada perubahan password pengguna, penghapusan data, penonaktifan 2FA atau pembayaran live.


## 2FA opsional pada Profil saya — selesai lokal dan staging

Sesuai permintaan terbaru, Super Admin, admin toko, anggota yang dibuat admin dan marketing dapat mengaktifkan/menonaktifkan 2FA **miliknya sendiri** melalui Profil saya. Tidak lagi ada form wajib 2FA pada shell platform. Status pending, QR/kunci manual, verifikasi TOTP, recovery codes sekali pakai/regenerasi, konfirmasi kata sandi dan disable tersedia. Akun yang sudah aktif tidak direset; login tetap meminta faktor kedua sampai pengguna menonaktifkannya.

Lokal: **297 tes/4.070 asersi lulus**; 13 tes terarah/185 asersi. TypeScript dan build lulus. Browser lokal dan staging lulus lifecycle penuh serta 12 kombinasi ukuran/tema/bahasa. Profil Super Admin, pemilik/admin dan anggota terverifikasi langsung pada URL online; bukan hanya mock. Kunci/QR disamarkan dalam screenshot. Pemeriksaan visual menemukan masalah encoding pada footer saat penyuntingan; diperbaiki dan build diulang sebelum rilis.

Staging diperbarui setelah backup, tanpa reset database atau histori. Flag wajib 2FA lama tidak lagi digunakan; konfigurasi server lama dibersihkan. 21 smoke HTTP lulus, failed jobs nol, 20 akun showcase/42 order tetap, firewall aktif, pembayaran mode test, empat situs VPS lain tetap sehat. Panduan dan bukti: [OPTIONAL_2FA.md](OPTIONAL_2FA.md). Ini menggantikan catatan sebelumnya yang menyatakan operator wajib enroll/MFA_REQUIRED.


## Persiapan Xendit test dan demo reviewer

Pengguna belum mempunyai akun Xendit dan membutuhkan demo untuk peninjauan. Staging publik tetap tersedia melalui form login rejify. Akun yang disiapkan untuk reviewer: budi.santoso@rejify.test (admin toko Kopi Senja), eko.prasetyo@rejify.test (staf), dian.puspita@rejify.test (marketing/sandbox), password contoh sesuai DEMO_GUIDE.md. Tidak memberikan akun Super Admin atau rahasia server kepada pihak eksternal.

Perbaikan kompatibilitas API v3 test: entity_type CORPORATION, undangan email false, webhook recipient MASTER_ACCOUNT. Status LIVE yang dikembalikan subakun test tidak berarti aktivasi dana nyata. Checkout dev.xen.to diizinkan hanya dalam mode test; host palsu/HTTP ditolak. Tambahan kartu koneksi QRIS di halaman Langganan menyediakan consent, sambungkan, kesalahan inline/retry, periksa status dan tautan pengaturan QRIS; saat gateway platform belum siap, aksi belum diaktifkan.

Herd Pest penuh **299 tes/4.081 asersi lulus**; uji terarah 21 tes/132 asersi. TypeScript/build lulus, UI koneksi 12 kombinasi ukuran/tema/bahasa lulus (respons provider sintetis). Pembaruan staging setelah backup berhasil; 21 smoke HTTP lulus. Browser nyata akun Budi membuka **12 modul**, nol error API/runtime. Data staging tetap 20 akun showcase, 84 produk, 42 order; failed jobs nol, firewall aktif, 2FA opsional. Gateway tetap disabled/test, belum ada pengujian provider nyata atau uang nyata.

Panduan pendaftaran, kredensial, webhook dan jalur demo: [XENDIT_TEST_SETUP.md](XENDIT_TEST_SETUP.md). Template kredensial privat `.cache/xendit-test.env` tersedia tanpa isi secret dan diabaikan git. Berikutnya menunggu pengguna mendaftarkan akun Xendit, lalu development secret, webhook token, Business ID master dan fitur xenPlatform test disiapkan. Tidak mengirim pesan/undangan kepada Xendit atau kontak lain.
