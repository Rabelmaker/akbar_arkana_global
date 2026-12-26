# 2FA opsional pada profil akun

## Perilaku

Buka avatar akun → **Profil saya** → **Autentikasi dua faktor**. Fitur tersedia untuk Super Admin, pemilik/admin toko, anggota yang dibuat admin dan akun marketing. Status awal akun baru tetap belum aktif. Akun yang sudah mengaktifkan 2FA mempertahankan kunci dan tantangan login; tidak direset oleh deployment.

Pengguna mengonfirmasi kata sandi, memindai QR atau menyalin kunci ke autentikator, lalu mengonfirmasi TOTP enam digit. Sebelum konfirmasi, statusnya menunggu konfirmasi dan pengaturan dapat dilanjutkan atau dibatalkan. Setelah aktif tersedia kode pemulihan sekali pakai, pembuatan kode baru, dan penonaktifan. Semua tindakan pengelolaan meminta konfirmasi kata sandi. Menutup dialog menghapus kunci/kode dari state UI; tidak membatalkan 2FA yang sudah aktif.

Penonaktifan hanya berlaku untuk pengguna yang sedang masuk; parameter user_id tidak dapat menargetkan akun lain. Akun tanpa 2FA tetap dapat masuk sesuai perannya. Akses Super Admin dan kanal keamanan realtime tetap memerlukan peran Super Admin, tetapi tidak lagi mewajibkan opt-in 2FA. Tidak ada pengelolaan 2FA milik anggota oleh admin toko.

## Implementasi

- `AccountTwoFactor.vue` berada dalam profil; dialog 2FA global pada shell Super Admin dihapus.
- `GET /api/v1/account/security` memuat available/enabled/pending, memerlukan autentikasi dan no-store. Tidak mengirim secret atau recovery codes.
- Endpoint Fortify bawaan tetap menangani konfirmasi kata sandi, QR, TOTP, recovery code dan disable; tidak membuat algoritme autentikasi baru. [Dokumentasi Fortify](https://laravel.com/docs/13.x/fortify#two-factor-authentication).
- Flag lama PLATFORM_REQUIRE_2FA tidak lagi digunakan; perilaku sekarang opsional untuk semua peran. Secret/recovery akun yang telah aktif tetap terenkripsi oleh mekanisme Fortify.
- Profil Super Admin memakai navigasi platform; profil anggota tidak memerlukan izin pengaturan bisnis toko.

## Verifikasi lokal

Herd Pest penuh: **297 tes, 4.070 asersi**, lulus. Pengujian terarah: 13 tes/185 asersi. Cakupan mencakup kata sandi salah, konfirmasi TOTP, status pending/aktif, recovery code baru membatalkan kode lama, recovery code tidak dapat dipakai dua kali, disable membutuhkan konfirmasi kata sandi terkini, login tanpa tantangan setelah disable, dan anggota yang benar-benar dibuat melalui endpoint admin dapat mengatur miliknya sendiri.

TypeScript/build lulus; warning chunk/realtime lama tetap nonfatal. Browser nyata pada akun contoh Dian lulus aktivasi, QR, batal/resume, regenerasi, recovery login, disable dan login biasa. Dua bahasa, dua tema, tiga ukuran (390/768/1440), nol runtime error atau overflow. Kunci dan QR disamarkan pada screenshot. Akun contoh dikembalikan ke status 2FA belum aktif setelah pengujian.

Log: `storage/logs/optional-2fa-full-tests.log`, `optional-2fa-tests.log`, `optional-2fa-build.log`, `optional-2fa-browser.log`. Bukti: `docs/evidence/staging/two-factor-local.json`, `docs/screenshots/rejify/two-factor/`.

## Staging

Sudah diterapkan ke https://rejify.akbararkana.com. Browser lifecycle penuh pada akun contoh lulus dalam 12 kombinasi viewport/tema/bahasa. Profil Super Admin, admin toko dan anggota semuanya terverifikasi langsung di Chrome; API status 200 dan health Super Admin menyatakan mfa_required=false. Akun contoh yang dipakai untuk lifecycle dikembalikan ke kondisi awal belum aktif; akun lain tidak diubah.

21 pemeriksaan HTTP staging tambahan lulus. Database tetap 20 akun showcase/42 order, failed jobs nol, queue/scheduler/Reverb sehat, UFW aktif, mode gateway test. Empat situs VPS lain merespons sesuai baseline. Bukti `docs/evidence/staging/two-factor-staging.json`, `two-factor-roles.json`; screenshot `staging-super-admin-profile.png`, `staging-member-profile.png` dan `staging-enabled-*` dalam folder bukti 2FA. Database/histori tidak direset.
