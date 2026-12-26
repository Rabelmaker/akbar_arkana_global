# Perubahan login staging yang menunggu persetujuan

Kode/tampilan lokal dan staging telah dibandingkan: 1.061 berkas aplikasi dan aset sama sebelum file SQLite bawaan kosong dikeluarkan dari image. TypeScript dan build terbaru lulus. SQLite bawaan mempunyai nol pengguna dan tidak digunakan MySQL staging.

Permintaan terbaru pengguna: bagian sign in sama persis dengan lokal. Perbedaan yang teridentifikasi adalah Basic Auth pada reverse proxy, yang meminta username/password browser sebelum form rejify. Form aplikasi berasal dari build yang sama.

Usulan konkret: hapus hanya blok `basic_auth` pada fallback `handle` untuk host `rejify.akbararkana.com`, sehingga pengunjung langsung melihat form login aplikasi. Pertahankan HTTPS, noindex, login aplikasi, otorisasi merchant, 2FA Super Admin, rate limiting login, firewall, data staging dan gateway test. Domain dan aplikasi VPS lain tetap sama.

Kandidat konfigurasi lokal: `.cache/rejify-direct-login.Caddyfile`. Kandidat belum diterapkan. Peninjauan persetujuan otomatis menolak penghapusan karena persetujuan awal menyebut staging terbatas dan belum ada izin eksplisit menghapus kontrol akses luar. Tunggu persetujuan eksplisit sebelum perubahan Caddy persisten.

Pembaruan image yang mengecualikan database SQLite bawaan dilakukan terpisah dan mempertahankan Basic Auth. Tidak menyalin database atau password lokal ke VPS.


## Login langsung seperti lokal — disetujui dan diterapkan

Pengguna secara eksplisit menyetujui penghapusan popup username/password staging. Hanya blok Basic Auth untuk domain rejify dihapus setelah backup, validasi Caddy dan reload; domain VPS lain dipertahankan. `/login` sekarang 200 tanpa Authorization tambahan, API sesi anonim tetap 401. **21 pemeriksaan HTTPS tanpa Basic Auth lulus**, Chrome pemilik dan marketing berhasil login tanpa kredensial browser. Screenshot `docs/screenshots/rejify/staging-direct-login.png`; bukti HTTP/browser pada `docs/evidence/staging/` diperbarui.

Konfigurasi terverifikasi: `two_factor_required=true`, gateway mode test (belum diaktifkan karena kredensial belum tersedia), UFW active, failed_jobs nol. Empat situs VPS lama tetap 200/302 sesuai baseline. Status sebelumnya yang menyebut persetujuan penghapusan gate masih tertunda telah terselesaikan. Tidak ada perubahan password pengguna, penghapusan data, penonaktifan 2FA atau pembayaran live.
