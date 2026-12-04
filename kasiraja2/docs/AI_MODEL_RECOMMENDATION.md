# Kandidat API AI KasirAja — 1 Desember 2026

Rekomendasi awal: uji GPT-6 Luna untuk terjemahan Indonesia–Inggris dan AI Waiter berbasis katalog. Ini penilaian kecocokan dari kebutuhan aplikasi serta dokumentasi, belum hasil benchmark atau integrasi aktif.

Harga USD per satu juta token, permintaan teks standar tanpa cache:

| Model | Input | Output | Catatan |
| --- | ---: | ---: | --- |
| GPT-6 Luna | 0,10 | 0,50 | Kandidat awal biaya terendah pada perbandingan ini; gunakan konteks pendek |
| DeepSeek Flash | 0,15–0,30 | 0,60–1,20 | Harga off-peak hingga peak |
| Gemini 3.5 Flash-Lite | 0,30 | 2,50 | Dokumentasi secara khusus menyebut tugas terjemahan dan pemrosesan sederhana |

Sumber resmi yang diperiksa pada tanggal di atas: [OpenAI](https://developers.openai.com/api/docs/models/gpt-6-luna), [DeepSeek](https://api-docs.deepseek.com/quick_start/pricing/), [Google](https://aistudio.google.com/docs/pricing#gemini-3.5-flash-lite). Harga dapat berubah; konteks panjang, reasoning, cache, batch, dan alat memiliki aturan masing-masing.

Contoh perbandingan: 10.000 permintaan × 1.000 token input dan 200 token output = 10 juta input + 2 juta output. Perkiraan token standar tanpa cache: Luna USD 2; DeepSeek USD 2,70–5,40; Gemini USD 8. Belum termasuk pajak, retry, alat tambahan, atau token reasoning di luar asumsi output.

Implementasi yang disarankan:

- Terjemahkan saat konten berubah, simpan hasil terjemahan berdasarkan hash teks sumber, bahasa asal/tujuan, dan versi. Pertukaran bahasa membaca database; tidak memanggil AI setiap render. Pertahankan kamus antarmuka yang ditinjau manusia untuk label penting.
- AI Waiter menerima katalog aktif cabang dan anggaran, menghasilkan ID produk/varian/add-on terstruktur, lalu server memvalidasi semua ID serta harga dan stok. AI tidak menjadi sumber total checkout atau keputusan pembayaran.
- Batasi input, output, permintaan per sesi, dan pengeluaran harian. Timeout/kegagalan memakai rekomendasi katalog yang deterministik.
- Sebelum produksi, bandingkan terjemahan dua arah pada nama menu, alergi, istilah kasir, serta permintaan anggaran; uji ID produk palsu, menu nonaktif, prompt injection, timeout, dan keluaran JSON tidak valid. Ukur biaya aktual, latensi, serta kualitas; naikkan model hanya pada kasus yang gagal.

Belum ada provider dipilih, kredensial baru dibuat, atau API berbayar dipanggil dalam milestone rekomendasi ini. Terjemahan AI/database dan AI Waiter tetap pekerjaan implementasi berikutnya.

## AI Waiter untuk SaaS dan pembayaran sesuai pemakaian

Pilihan awal tetap GPT-6 Luna untuk waiter berbasis teks. Dukungan function calling dan structured outputs memungkinkan jawaban dibatasi ke ID katalog. Mulai dengan reasoning none/low dan batas output; kualitas bahasa Indonesia, alergi, serta anggaran tetap perlu dievaluasi. Suara membutuhkan layanan audio tambahan.

API dihitung menurut token. Akun OpenAI baru memakai prabayar, minimum pembelian USD 5; saldo berkurang mengikuti pemakaian dan dapat diisi otomatis. Ini berbeda dari langganan ChatGPT. Kredit umumnya kedaluwarsa satu tahun; penghentian setelah saldo habis dapat terlambat sehingga tetap perlu batas biaya aplikasi. Sumber: [prepaid billing](https://help.openai.com/en/articles/8264644-setting-up-and-managing-prepaid-api-billing). Gemini juga menyediakan tingkat berbayar berdasarkan penggunaan: [billing Gemini](https://aistudio.google.com/docs/billing).

Ilustrasi: 100 cabang × 20 percakapan/hari × 30 hari × 4 panggilan/percakapan = 240.000 panggilan. Asumsi rata-rata 1.500 input dan 250 output per panggilan menghasilkan 360 juta input + 60 juta output: Luna sekitar USD 66 untuk token standar tanpa cache. Ini ilustrasi, bukan jaminan; riwayat, retry, reasoning, pajak, serta alat tambahan dapat menaikkan biaya. Satu percakapan empat panggilan pada asumsi ini sekitar USD 0,0011.

Rancangan SaaS yang disarankan, belum diimplementasikan:

- Provider dipanggil backend; API key tidak dikirim ke browser. Konteks tenant/cabang berasal dari token menu terverifikasi.
- Catat token, biaya, model, status, latensi, dan request ID per tenant/cabang. Hindari menyimpan percakapan pelanggan secara penuh sebagai default.
- Reservasi anggaran atomik sebelum panggilan, lalu rekonsiliasi dari usage provider. Terapkan batas harian/bulanan tiap tenant, batas global, serta rate limit sesi/cabang.
- Kuota waiter mengikuti paket SaaS; kuota habis beralih ke rekomendasi katalog. Satu tenant tidak boleh menghabiskan kapasitas platform.
- Cache katalog sesuai tenant/cabang/versi, kirim hanya menu relevan, batasi riwayat dan output. Cache terjemahan di database.
- Timeout, retry terbatas, dan fallback katalog untuk 429/layanan gagal. Harga, stok, promosi, dan checkout tetap divalidasi server.
- Uji beban berdasarkan percakapan bersamaan. [Batas provider mengikuti usage tier](https://developers.openai.com/api/docs/models/gpt-6-luna#rate-limits); biaya rendah tidak berarti kapasitas tanpa batas.
