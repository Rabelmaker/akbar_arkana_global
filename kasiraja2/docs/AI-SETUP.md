# AI waiter Qwen

Model default `qwen4-max`, menggunakan Chat Completions yang kompatibel OpenAI. API key hanya di server; tidak dikirim ke browser atau disimpan di tabel penggunaan.

Isi `.env` secara lokal:

```dotenv
AI_ENABLED=true
QWEN_API_KEY=isi_sendiri
QWEN_MODEL=qwen4-max
QWEN_WORKSPACE_ID=workspace_singapore_anda
AI_DAILY_REQUEST_LIMIT=200
```

Gunakan ID workspace sebenarnya. Jika endpoint akun berbeda, isi `QWEN_BASE_URL` dengan base URL resmi workspace (tanpa `/chat/completions`). Region key harus sama dengan endpoint. Jalankan `herd php artisan config:clear`. Pemilik dapat mengatur pelayan, terjemahan, dan batas harian yang lebih rendah di Pengaturan cabang → Asisten AI. Tanpa key, avatar tetap muncul dengan informasi layanan belum disiapkan; tidak ada jawaban AI palsu.

Pelayan hanya menerima katalog aktif cabang (maksimal 80 produk), pertanyaan, dan delapan pesan terakhir. Tidak mengirim nomor HP, PIN, pembayaran, atau riwayat pembelian. Rekomendasi tidak membuat transaksi; pelanggan memilih menu dan opsi sendiri. ID rekomendasi disaring terhadap katalog. Harga dasar ditentukan server. Alergi harus dikonfirmasi kepada staf.

Terjemahan menu pelanggan ke Indonesia atau Inggris menggunakan cache berdasarkan cabang dan hash teks; tidak mengubah nama/deskripsi asli. Ketika provider gagal, katalog asli tetap dapat digunakan. Batas harian menghitung semua permintaan provider, termasuk kegagalan, tanpa retry otomatis. Ledger AI hanya menyimpan model, status, penggunaan token, waktu, dan kode kegagalan generik.

## Kuota gratis

Kuota gratis bergantung pada kelayakan akun/model dan masa berlaku (90 hari di region Singapore), bukan layanan gratis permanen. Aktifkan **Free Quota Only** di konsol Alibaba agar permintaan berhenti ketika kuota habis. Batas aplikasi merupakan batas jumlah panggilan, bukan pengganti pembatasan penagihan provider.

Dokumentasi resmi:
- [OpenAI compatibility dan endpoint workspace](https://www.alibabacloud.com/help/en/model-studio/compatibility-of-openai-with-dashscope)
- [Free quota dan Free Quota Only](https://www.alibabacloud.com/help/en/model-studio/new-free-quota)
- [Chat Completions dan JSON output](https://www.alibabacloud.com/help/en/model-studio/qwen-api-via-openai-chat-completions)

## Riwayat pesanan

Riwayat tamu hanya menampilkan pesanan aktif pada perangkat tersebut. Status selesai/dibatalkan dibuang dari penyimpanan perangkat ketika wizard diperbarui atau riwayat dibuka. Catatan transaksi server tidak dihapus. Pelanggan login menggunakan tab Pesanan saya; tombol riwayat luar disembunyikan. Seluruh kartu dapat ditekan untuk membuka wizard. Pesanan kasir lama menggunakan endpoint sesi pelanggan, dengan pemeriksaan cabang dan pemilik di server, tanpa menciptakan bearer token publik baru.

Panel live chat mengikuti bahasa pertanyaan terakhir pada setiap giliran, terlepas dari pilihan bahasa UI. Pertanyaan ambigu memakai konteks bahasa sebelumnya atau bahasa UI sebagai fallback. Enter mengirim dan Shift+Enter membuat baris baru.
