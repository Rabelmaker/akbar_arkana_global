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
