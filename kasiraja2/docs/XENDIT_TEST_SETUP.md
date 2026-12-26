# Persiapan akun Xendit dan demo review rejify

## Demo yang dapat diberikan kepada Xendit

URL masuk: https://rejify.akbararkana.com/login. Gunakan akun admin toko **budi.santoso@rejify.test**, kata sandi **CobaRejify2026!**. Akun ini memiliki paket Pro serta katalog, bahan/resep, stok, pelanggan, loyalitas, promo/voucher, meja/menu QR, reservasi, aset, transaksi, shift dan laporan contoh. Akun tidak mempunyai akses Super Admin atau data toko lain.

Staf pembanding: **eko.prasetyo@rejify.test**. Marketing dan sandbox privat: **dian.puspita@rejify.test** atau **rudi.hartono@rejify.test**. Ketiganya memakai kata sandi contoh yang sama. Login tidak meminta popup browser tambahan; 2FA adalah pilihan pengguna di profil. Daftar 20 akun dan cakupan seeder ada pada [DEMO_GUIDE.md](DEMO_GUIDE.md).

Seluruh data tersebut sintetis. Sandbox marketing mensimulasikan AI dan pembayaran tanpa provider. Toko Kopi Senja milik Budi adalah toko contoh biasa (bukan sandbox), sehingga dapat dipakai untuk pengujian API Xendit test setelah kredensial siap. Tidak ada pembayaran uang nyata yang diaktifkan sekarang. Akun operator Super Admin dan rahasia VPS tidak diperlukan untuk review pihak Xendit.

Deskripsi produk yang dapat disampaikan:

> rejify adalah aplikasi SaaS kasir dan pengelolaan toko. Pemilik toko membayar paket langganan bulanan kepada rejify. Untuk transaksi penjualan milik toko, integrasi direncanakan memakai QRIS melalui subakun merchant xenPlatform. Saat ini aplikasi memakai data contoh dan sedang menyiapkan integrasi dalam Xendit Test Mode.

## Membuat akun Xendit

1. Daftar pada https://dashboard.xendit.co/register/1?regional=true menggunakan identitas, email dan data usaha Anda yang benar.
2. Verifikasi email dan jawab pertanyaan usaha. Nama produk dapat menjelaskan rejify, sedangkan identitas badan usaha mengikuti dokumen usaha yang sebenarnya. Data contoh aplikasi tidak dipakai sebagai dokumen legal atau identitas merchant.
3. Masuk dashboard dan pastikan Test Mode. Registrasi memberi akses Test Mode; pengujian dana virtual dapat dilakukan sebelum aktivasi live. Ikuti kebutuhan verifikasi usaha yang diminta dashboard jika ingin melanjutkan ke live pada tahap terpisah.
4. Berikan URL login dan akun Budi di atas jika tim Xendit meminta akses untuk meninjau aplikasi.
5. Periksa fitur xenPlatform/sub-account. Jika belum tersedia, minta petunjuk aktivasi kepada Xendit dengan menjelaskan bahwa rejify membutuhkan penerimaan pembayaran langganan platform serta QRIS untuk toko/merchant terpisah.

Rujukan: [Pembuatan akun Xendit](https://docs.xendit.co/docs/create-account), [xenPlatform](https://help.xendit.co/hc/en-us/articles/28160219401753-What-is-xenPlatform).

## Kredensial yang diperlukan setelah akun tersedia

| Nilai | Kegunaan |
| --- | --- |
| Development Secret API Key | Request server ke Payment Sessions dan subakun test. Pilih izin Write untuk penerimaan pembayaran dan Account Write untuk v3 Accounts; izin minimum sesuai produk dashboard. |
| Webhook verification token | Memeriksa x-callback-token pada callback Xendit. Diperoleh dari pengaturan Webhooks. |
| Business ID master/platform | Mengikat pembayaran langganan ke akun rejify yang benar. |
| Fitur xenPlatform/sub-account test | Membuat subakun toko dan request for-user-id; bukan API key baru yang dibagikan ke tiap toko. |

Pada dashboard Test Mode buka Settings → Developers → API Keys, buat Secret Key development; public card key tidak dibutuhkan untuk checkout Payment Link yang digunakan aplikasi. Token webhook ada pada Settings → Webhooks. Jika letak Business ID tidak jelas, gunakan halaman informasi bisnis pada dashboard atau tanyakan kepada Xendit; jangan menebak ID dari contoh.

Simpan nilai secara privat pada `.cache/xendit-test.env` yang diabaikan git. Jangan mengirim API key/token melalui chat atau screenshot. Jangan mengubah XENDIT_ENABLED menjadi true sebelum nilai diperiksa dan dipasang ke server. Jangan mengganti APP_KEY atau kredensial database.

```dotenv
XENDIT_ENABLED=false
XENDIT_MODE=test
XENDIT_SECRET_KEY=
XENDIT_WEBHOOK_TOKEN=
XENDIT_BUSINESS_ID=
```

Rujukan: [API keys](https://docs.xendit.co/docs/api-keys), [penanganan webhook](https://docs.xendit.co/docs/handling-webhooks), [persiapan integrasi](https://docs.xendit.co/docs/payments-integration-setup).

## Webhook dan skenario uji berikutnya

Endpoint: `POST https://rejify.akbararkana.com/api/v1/gateway/webhook`. Konfigurasikan Payment Session Completed dan Expired ke endpoint yang sama setelah token server terpasang. Callback refund yang didukung juga memakai endpoint ini. Request tanpa token valid ditolak. Uji pengiriman dashboard dilakukan setelah konfigurasi server siap; respons provider nyata tidak diklaim terverifikasi hanya dari tes otomatis.

Alur 1: Budi membuka Langganan, membuat tagihan perpanjangan Pro, checkout melalui Xendit test, lalu callback memverifikasi status/akun/referensi/currency/nominal. Callback ulang tidak menambah periode atau komisi lagi. Ini pembayaran tagihan langganan, belum auto-debit berulang.

Alur 2: buat subakun toko test, hubungkan ke toko yang sesuai, pilih QRIS gateway, buat order menu, bayar pada checkout test QRIS, callback masuk, lalu kasir mengonfirmasi operasional dan stok. Tidak menggunakan aplikasi bank untuk mengirim uang nyata pada QR test.

Dokumentasi umum xenPlatform dan referensi v3 memiliki rincian status test yang berbeda; integrasi ini mengikuti referensi v3 yang lebih spesifik: entity_type test wajib CORPORATION, send_email_invite harus false/diabaikan, penerima webhook MASTER_ACCOUNT, dan akun test dibuat langsung berstatus LIVE. LIVE pada respons subakun test bukan aktivasi uang nyata. [Create account v3](https://docs.xendit.co/apidocs/create-account-v3).

Pembayaran test dapat memakai https://dev.xen.to atau checkout-staging.xendit.co. Tautan pendek dev.xen.to hanya diizinkan pada mode test. [Webhook Payment Sessions](https://docs.xendit.co/apidocs/webhook-notification-sent-defined-webhook-url-updates-payment-session).

## Status

Akun Xendit belum dibuat menurut pengguna. API key/token/Business ID belum tersedia; gateway tetap disabled/test. Pengujian provider nyata belum dilakukan. Perbaikan kompatibilitas test dan UI koneksi subakun sudah diterapkan ke staging: 299 tes/4.081 asersi lulus, TypeScript/build lulus, uji UI koneksi lulus 12 kombinasi layar/tema/bahasa. Akun Budi diverifikasi melalui browser nyata pada 12 modul tanpa error API/runtime. Bukti `docs/evidence/staging/xendit-review-demo.json`. 21 smoke HTTP staging juga lulus. Provider belum diuji karena akun/kredensial Xendit belum ada.


## Tampilan koneksi subakun

Pengaturan toko → Metode QRIS → Kelola koneksi pembayaran mengarah ke halaman Langganan. Bagian Pembayaran QRIS toko menampilkan Test Mode serta kondisi belum dikonfigurasi. Setelah kunci platform tersedia, pemilik mengonfirmasi persetujuan dan menekan Hubungkan akun Xendit. Akun test LIVE ditampilkan sebagai Akun uji siap; Periksa status akun mengambil status provider saat diminta. Sesudah siap, Atur metode QRIS kembali ke pengaturan toko. Pembukaan halaman tidak membuat subakun atau memanggil provider.
