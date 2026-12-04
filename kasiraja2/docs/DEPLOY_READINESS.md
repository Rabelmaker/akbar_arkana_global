# Posisi implementasi dan kesiapan deploy

**Catatan prioritas terbaru:** pengguna meminta fokus perbaikan fitur satu per satu dan mengabaikan urutan fase. Penilaian berbobot di dokumen ini adalah baseline historis, bukan urutan kerja aktif. Perbaikan terbaru tersedia di PROGRESS.md.

Diperbarui 1 Desember 2026. Penilaian ini untuk paket rilis yang diminta pengguna: operasional cabang, Super Admin, Sandbox, pembayaran manual, menu pelanggan, AI Waiter dengan fallback, dan terjemahan tersimpan. Impor food-pos dan QR dinamis berada di luar paket. Offline, WhatsApp otomatis, dan infrastruktur skala besar dari blueprint awal tidak dianggap sebagai fitur yang sudah selesai.

**Fase aktif: 10 dari 12 — SaaS komersial. Estimasi menuju siap deploy produksi: sekitar 70% (rentang 65–75%). Belum siap dinyatakan produksi.**

Persentase adalah estimasi berbobot berdasarkan cakupan dan bukti lokal, bukan jumlah file, rasio tes lulus, atau jaminan durasi tersisa. Fase berjalan saling tumpang tindih; mencapai Fase 10 tidak berarti semua rincian Fase 0–9 sudah ditutup. Temuan QA bisa mengubah estimasi.

| Fase | Bobot | Poin terpenuhi | Bukti dan pekerjaan terbuka |
| --- | ---: | ---: | --- |
| 0–2: fondasi dan UI Materialize | 10 | 10 | Shell, dua tema, responsive, formulir, accordion, pagination dan screenshot tersedia |
| 3: tenancy, auth, peran/izin | 10 | 9 | Sesi, onboarding, undangan, membership dan kuota berjalan; konfigurasi email/akses produksi perlu diuji |
| 4: katalog | 10 | 9 | Produk, klasifikasi, varian, add-on, foto, impor/ekspor dan harga cabang berjalan; validasi dataset operasional lebih besar belum selesai |
| 5: inventori | 8 | 7 | Bahan, kemasan, resep, mutasi dan pengembalian stok berjalan; stress test stok lintas koneksi belum dijalankan |
| 6: POS/pesanan/pembayaran manual | 12 | 10 | Checkout, snapshot, idempotensi, status, pelunasan dan refund penuh berjalan; uji beban/konkurensi produksi masih terbuka |
| 7: shift dan cashflow cabang | 8 | 7 | Buka/tutup/ganti shift, selisih, kas masuk/keluar dan audit berjalan; validasi proses kas oleh pengguna belum ditutup |
| 8: menu dan pemesanan QR | 7 | 6 | Publikasi, token, permintaan, penerimaan kasir dan pelacakan berjalan; pengujian operasional multi perangkat masih diperlukan |
| 9: laporan | 7 | 4 | Dasbor, rekap penjualan/cashflow dan CSV berjalan; kelengkapan laporan bisnis dan penerimaan pengguna belum ditutup |
| 10: komersial Super Admin | 10 | 8 | Paket, aktivasi/perpanjangan manual, audit, laporan, cashflow, cabang/admin serta referral dengan komisi sekali dan payout manual tersedia; koreksi/refund penuh dengan komisi tertunda tersedia; pemulihan komisi terbayar, komisi pengganti, dan Sandbox belum selesai |
| 11: AI dan terjemahan | 8 | 0 | Baru rekomendasi model/rancangan kuota. AI Waiter, cache terjemahan database, evaluasi, dan pengendalian biaya belum diimplementasikan |
| 12: QA rilis dan operasional produksi | 10 | 2 | Tes dan browser lokal tersedia. Staging, restore backup, concurrency MySQL, UAT serta konfigurasi produksi belum diverifikasi |
| **Total** | **100** | **72 ≈ 70%** | **Sekitar 30% pekerjaan berbobot masih terbuka** |

## Bukti terbaru

- Laravel: 106 tes lulus, 2 dilewati, 1.330 asersi. Dua tes yang dilewati mengikuti fitur 2FA yang belum diaktifkan; kelulusan tes tidak membuktikan seluruh lingkup SaaS selesai.
- TypeScript dan build produksi lulus. Referral, cabang/admin, laporan dan cashflow platform dimuat per halaman; bundle utama sekitar 492,8 kB.
- Browser untuk menu induk pada tambah/impor/ubah produk, query/hash, back/forward, serta laporan langganan dan CSV tersedia di `docs/screenshots/navigation-reports`. Bukti operasional sebelumnya ada di `docs/screenshots/cash-desk`.
- Pengujian fitur utama memakai SQLite terisolasi dan browser Herd/MySQL lokal. Belum ada laporan stress/konkurensi MySQL lintas koneksi yang membuktikan voucher/stok/checkout serentak aman di lingkungan produksi.

## Urutan penyelesaian

1. Tutup Fase 10: koreksi/refund sumber pembayaran langganan yang diaudit beserta perlakuan komisi; Sandbox sintetis dengan pembatasan sesi serta pengecualian laporan produksi. Referral sekali/payout manual, pengelolaan cabang/admin dan cashflow sudah tersedia. Pengelolaan cabang tidak menghapus akun pengguna global atau memindahkan cabang antar tenant.
2. Tutup Fase 11: konfigurasi provider, implementasi AI Waiter berbasis katalog dengan validasi/fallback, cache terjemahan, metering/kuota biaya per tenant dan evaluasi Indonesia–Inggris.
3. Tutup Fase 12: uji isolasi seluruh modul termasuk Sandbox, race/idempotensi pada MySQL lintas koneksi, UAT alur kerja, aksesibilitas, dan beban realistis.
4. Siapkan dan uji staging: migrasi dengan data sintetis, konfigurasi environment produksi (debug, secret, sesi/CSRF, HTTPS), mail, storage, queue/scheduler yang digunakan, logging/monitoring dan health check. Pilih target hosting berdasarkan kebutuhan yang terukur.
5. Buktikan backup/restore dan prosedur rollback; periksa dependensi dan lisensi template sesuai catatan proyek, pisahkan akun/data demo, lalu siapkan keputusan go-live. Belum ada deployment atau provisioning infrastruktur dalam milestone ini.

Pembayaran QR dinamis serta impor data food-pos tidak menjadi penghalang penyelesaian paket ini karena memang dijadwalkan di luar rilis. Dokumen ini menggantikan penanda status Fase 4 yang masih ada dalam catatan historis.
