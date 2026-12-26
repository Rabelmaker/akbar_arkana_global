# Runbook staging rejify

Tujuan staging terbatas: `https://rejify.akbararkana.com`, VPS `ubuntu@43.173.11.96`, SSH 22, private IP 10.11.21.211. Status aktual dan bukti: [ACCEPTANCE_UAT.md](ACCEPTANCE_UAT.md). Ini bukan runbook deployment produksi.

## Akses dan rahasia

- Root stack: `/opt/rejify-staging`; rilis aktif symlink `current`; database/unggahan pada volume Docker proyek `rejify-staging`.
- Env server `/opt/rejify-staging/.env` mode 600; env rilis adalah symlink ke berkas ini. Jangan menaruhnya dalam tar/git, log, tangkapan layar atau tiket.
- Kredensial operator dibuat acak; salinan privat lokal `.cache/rejify-staging-access.json` (diabaikan git). Akun operator `operator@rejify.akbararkana.com`. Password tidak ditulis di dokumentasi.
- Semua akun contoh di [DEMO_GUIDE.md](DEMO_GUIDE.md) memakai data sintetis staging. Popup Basic Auth dihapus dengan persetujuan eksplisit pengguna; akses kini langsung ke form login rejify. 2FA bersifat opsional untuk setiap akun dan dikelola melalui Profil saya. Akun yang telah mengaktifkannya tetap menghadapi tantangan 2FA saat login; kata sandi harus dikonfirmasi untuk mengelola fitur. Lihat OPTIONAL_2FA.md.
- Environment staging hanya mengizinkan gateway test. MAIL_MAILER=array; noindex; APP_DEBUG=false; secure session cookies. Seeder staging memerlukan STAGING_SHOWCASE_ENABLED eksplisit dan tetap dilarang pada production.

## Struktur layanan

`app`, `db`, `worker`, `scheduler`, `reverb` memakai compose `current/deploy/staging/compose.yml`. Web hanya bind `127.0.0.1:18085`; DB tidak memiliki host port. Reverse proxy Caddy lama terhubung melalui network `direkap-sumopod_default`; alias khusus `rejify-staging-web` dan `rejify-staging-reverb`.

Caddy host config `/opt/direkap/deploy/sumopod/Caddyfile`; backup sebelum perubahan berada di `backups/Caddyfile-before-*`. Rute lama dipertahankan. Trust proxy aplikasi dibatasi IP Caddy yang teramati `172.18.0.6`; periksa ulang IP ini jika proxy di-recreate.

## Operasi

```sh
cd /opt/rejify-staging
export RELEASE_TAG=$(cat rejify-release-tag.txt)
sudo -E docker compose --env-file .env -f current/deploy/staging/compose.yml ps
sudo -E docker compose --env-file .env -f current/deploy/staging/compose.yml logs --tail 50 worker scheduler reverb
sudo -E docker compose --env-file .env -f current/deploy/staging/compose.yml exec -u www-data app php artisan queue:failed
sudo /opt/rejify-staging/backup.sh
sudo systemctl status rejify-staging-backup.timer
```

Jangan mencetak `docker inspect` tanpa filter atau `compose config`: output dapat memuat secret. `docker compose down -v`, migrate:fresh, volume prune, reset database dan seeder production tidak digunakan.

Runtime menyediakan GD WebP. Skrip shell wajib LF tanpa BOM. Entrypoint membuat storage dan public/storage sebelum menjalankan proses, dan worker memakai www-data. Cache konfigurasi hanya setelah env final tersedia.

## Paket rilis berikutnya

1. Luluskan Herd Pest, TypeScript, build, browser sesuai perubahan. `python deploy/staging/package-release.py` hanya memasukkan sumber aplikasi dan `public/build`, mengecualikan env, vendor, data lokal dan cache.
2. Buat direktori rilis baru; upload/extract tar; tautkan env. Gunakan image tag rilis baru agar rollback dapat memakai image sebelumnya. Jalankan backup sebelum migrasi.
3. Bangun image dari Dockerfile staging, start app/db, migrate --force pada DB staging, config/view cache, lalu worker/scheduler/Reverb. Jangan menjalankan bootstrap operator pada deployment biasa.
4. `rejify:staging-bootstrap` hanya untuk inisialisasi staging eksplisit; password operator dibaca stdin, tidak argumen CLI. Rerun tidak mengganti password/histori.
5. Periksa health, heartbeat, failed jobs, login, aset foto, isolasi tenant, login/noindex dan situs lama. Pemindahan symlink saja tidak mengembalikan schema DB; rollback schema harus ditinjau terhadap migrasi dan backup.

## DNS, TLS dan Xendit

Tambahkan A `rejify` ke `43.173.11.96` pada DNS akbararkana.com. Caddy telah memuat rute dan akan memperoleh sertifikat setelah DNS benar. Jangan menyatakan TLS staging lulus berdasarkan probe Host alternatif. Setelah DNS tersedia jalankan `python3 current/deploy/staging/http-smoke.py` tanpa REJIFY_PROBE_CONNECT_HOST, lalu uji browser pada URL asli.

Isi XENDIT_ENABLED, XENDIT_MODE=test, XENDIT_SECRET_KEY development, XENDIT_WEBHOOK_TOKEN dan XENDIT_BUSINESS_ID secara privat. Recreate semua proses aplikasi setelah perubahan env dan buat ulang config cache web. Jangan mengganti APP_KEY/DB password yang sudah digunakan.

Callback `POST https://rejify.akbararkana.com/api/v1/gateway/webhook` tersedia publik; aplikasi memeriksa token serta status/akun/referensi/nominal provider. Transport WebSocket `/app/*` tersedia publik; kanal privat tetap meminta tanda tangan autentikasi aplikasi. Akses halaman masuk tidak membutuhkan kredensial browser tambahan; API privat tetap membutuhkan sesi aplikasi dan otorisasi server.

Uji dua alur terpisah: langganan akun platform; order QRIS subakun merchant. Kanal/subakun test harus aktif di Xendit. Webhook berulang tidak boleh menambah aktivasi/komisi/pembayaran. Refund provider tidak otomatis membalik pembukuan; lihat [SAAS_PLATFORM.md](SAAS_PLATFORM.md). Panduan provider: [Payment Sessions](https://docs.xendit.co/apidocs/create-session), [XenPlatform testing](https://docs.xendit.co/docs/testing-xenplatform-features).

## Firewall dan pemulihan

Inbound host: 22/tcp, 80/tcp, 443/tcp, 443/udp. DOCKER-USER memanggil REJIFY-PUBLISHED hanya untuk paket masuk eth0, mengizinkan koneksi established dan tujuan port publik yang diperlukan. Konfigurasi persisten `rejify-published-firewall.service`; installer hanya untuk baseline UFW sebelumnya inactive dan menolak rerun ketika sudah active. [Docker menjelaskan hubungan port publish dengan firewall](https://docs.docker.com/engine/network/packet-filtering-firewalls/).

Backup aturan lama `/opt/rejify-staging/backups/firewall-*`. Pemulihan darurat melalui SSH/konsol VPS: `sudo /opt/rejify-staging/firewall-rollback.sh` menghapus rantai milik staging dan menonaktifkan UFW sesuai baseline semula; situs tidak dihapus. Ini membuka kembali firewall host sehingga hanya dilakukan untuk pemulihan, lalu diperbaiki. Tidak menyentuh aturan panel penyedia.

Backup harian privat mencakup DB dan storage/app, tervalidasi gzip/tar; restore probe ke database sekali pakai pernah lulus. Pantau disk, jumlah backup, failed jobs dan heartbeat. Backup offsite/retensi serta uji kegagalan VPS penuh masih perlu diputuskan sebelum produksi. Jangan menghapus backup atau image milik aplikasi lain.

Pada 19 Desember 2026 pengguna secara eksplisit menyetujui penghapusan Basic Auth. Form login rejify, Fitur 2FA akun, firewall dan pembayaran test tetap berlaku. Kebijakan terbaru menjadikan 2FA opsional melalui profil bagi semua peran. File gate/password lama bukan lagi kredensial akses yang digunakan.


## Akses database dari aplikasi desktop melalui SSH

Jalankan dari PowerShell pada komputer lokal: `./deploy/staging/open-database-tunnel.ps1`. Script mengambil IP container privat yang berlaku saat itu, memakai SSH ubuntu@43.173.11.96 dengan host key terverifikasi, dan hanya bind 127.0.0.1:13306. SSH memakai autentikasi kunci yang sudah tersedia; tidak mengubah kunci, firewall atau port publik. Jangan mengaktifkan tunnel SSH kedua di aplikasi jika memakai tunnel ini.

Di aplikasi desktop pilih MySQL, host `127.0.0.1`, port `13306`, database `rejify_staging`, user `rejify`. Password hanya berada pada berkas privat lokal `.cache/rejify-database-connection.json` (diabaikan git), tidak pada dokumen. Akun ini mempunyai akses aplikasi pada database staging, bukan database aplikasi VPS lain.

Koneksi telah diuji melalui PDO/MySQL: SELECT 1 berhasil, database rejify_staging, 87 tabel. Data tidak diubah. Tunnel lokal aktif setelah persiapan. Untuk menutup, jalankan `./deploy/staging/close-database-tunnel.ps1`; untuk membuka kembali setelah komputer restart atau koneksi putus jalankan script buka. Tidak ada port database publik yang ditambahkan.
