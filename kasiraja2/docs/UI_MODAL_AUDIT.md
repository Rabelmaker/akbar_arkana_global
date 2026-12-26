# Audit dialog UI lokal

Pemeriksaan 17 Desember 2026. Setiap skenario pada tabel dibuka di Chrome, diperiksa pada 390/768/1440 px dan tema terang/gelap. Screenshot ditinjau langsung; pemeriksaan ukuran dan runtime mendukung tinjauan visual. Ini adalah jumlah skenario, bukan jumlah komponen unik. Beberapa produk menggunakan dialog yang sama.

Admin toko memakai akun marketing sintetis dan sandbox privat melalui server lokal. Super Admin memakai respons API sintetis untuk menguji keadaan normal, kosong, detail dan konfirmasi tanpa memutasi akun merchant nyata. Interaksi validasi, pembatalan, simpan dan fokus keyboard juga diuji melalui customer-dialog-ui dan materialize-interactions. Matriks halaman mencakup Indonesia/Inggris; screenshot inventaris dialog menggunakan Indonesia.

Zoom browser asli 125% diatur melalui menu Chrome dan indikatornya direkam. Lima tab profil dibuka melalui kontrol native, judul panjang dan konten bergulir diperiksa. Zoom kedua jendela dikembalikan ke 100%. Bukti native tersimpan di folder screenshots/rejify; fixture viewport berskala tidak dipakai sebagai pengganti zoom native.

Komponen cabang lama yang tidak terjangkau rute tidak dihidupkan kembali. Dialog pelanggan publik berada di luar cakupan admin. Tidak dilakukan deployment atau penghapusan transaksi. Pengiriman email nyata, provider AI/gateway, GPS fisik dan operasi worker berkelanjutan tetap memerlukan pengujian integrasi terpisah.

| Fitur/rute | Dialog/aksi | Hasil | Bukti contoh |
| --- | --- | --- | --- |
| staff-roles | Tambah peran | Lulus | [390 terang](screenshots/rejify/modal-audit/staff-roles-0-390-light.png) |
| staff-roles | Lihat izin | Lulus | [390 terang](screenshots/rejify/modal-audit/staff-roles-1-390-light.png) |
| customers | Tambah | Lulus | [390 terang](screenshots/rejify/modal-audit/customers-0-390-light.png) |
| customers | Detail poin pelanggan | Lulus | [390 terang](screenshots/rejify/modal-audit/customers-1-390-light.png) |
| customers | Ubah | Lulus | [390 terang](screenshots/rejify/modal-audit/customers-2-390-light.png) |
| customers | Hapus | Lulus | [390 terang](screenshots/rejify/modal-audit/customers-3-390-light.png) |
| ingredients | Tambah | Lulus | [390 terang](screenshots/rejify/modal-audit/ingredients-0-390-light.png) |
| ingredients | Mutasi stok | Lulus | [390 terang](screenshots/rejify/modal-audit/ingredients-1-390-light.png) |
| ingredients | Ubah | Lulus | [390 terang](screenshots/rejify/modal-audit/ingredients-2-390-light.png) |
| ingredients | Hapus | Lulus | [390 terang](screenshots/rejify/modal-audit/ingredients-3-390-light.png) |
| packaging | Tambah | Lulus | [390 terang](screenshots/rejify/modal-audit/packaging-0-390-light.png) |
| packaging | Ubah | Lulus | [390 terang](screenshots/rejify/modal-audit/packaging-1-390-light.png) |
| packaging | Hapus | Lulus | [390 terang](screenshots/rejify/modal-audit/packaging-2-390-light.png) |
| packaging | Mutasi stok | Lulus | [390 terang](screenshots/rejify/modal-audit/packaging-3-390-light.png) |
| recipes | Tambah resep | Lulus | [390 terang](screenshots/rejify/modal-audit/recipes-0-390-light.png) |
| recipes | Hapus | Lulus | [390 terang](screenshots/rejify/modal-audit/recipes-1-390-light.png) |
| products | Kelola stok Americano Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/products-0-390-light.png) |
| products | Hapus produk | Lulus | [390 terang](screenshots/rejify/modal-audit/products-1-390-light.png) |
| products | Kelola stok Croissant Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/products-2-390-light.png) |
| products | Kelola stok Kopi Susu Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/products-3-390-light.png) |
| products | Kelola stok Nasi Ayam Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/products-4-390-light.png) |
| products | Kelola stok Teh Lemon Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/products-5-390-light.png) |
| categories | Tambah kategori | Lulus | [390 terang](screenshots/rejify/modal-audit/categories-0-390-light.png) |
| categories | Hapus | Lulus | [390 terang](screenshots/rejify/modal-audit/categories-1-390-light.png) |
| subcategories | Tambah subkategori | Lulus | [390 terang](screenshots/rejify/modal-audit/subcategories-0-390-light.png) |
| add-ons | Tambah grup | Lulus | [390 terang](screenshots/rejify/modal-audit/add-ons-0-390-light.png) |
| add-ons | Ubah | Lulus | [390 terang](screenshots/rejify/modal-audit/add-ons-1-390-light.png) |
| add-ons | Hapus grup | Lulus | [390 terang](screenshots/rejify/modal-audit/add-ons-2-390-light.png) |
| discounts | Tambah diskon | Lulus | [390 terang](screenshots/rejify/modal-audit/discounts-0-390-light.png) |
| discounts | Ubah promosi | Lulus | [390 terang](screenshots/rejify/modal-audit/discounts-1-390-light.png) |
| discounts | Arsipkan promosi | Lulus | [390 terang](screenshots/rejify/modal-audit/discounts-2-390-light.png) |
| discounts | Hapus promosi | Lulus | [390 terang](screenshots/rejify/modal-audit/discounts-3-390-light.png) |
| vouchers | Tambah voucher | Lulus | [390 terang](screenshots/rejify/modal-audit/vouchers-0-390-light.png) |
| vouchers | Ubah promosi | Lulus | [390 terang](screenshots/rejify/modal-audit/vouchers-1-390-light.png) |
| vouchers | Arsipkan promosi | Lulus | [390 terang](screenshots/rejify/modal-audit/vouchers-2-390-light.png) |
| vouchers | Hapus promosi | Lulus | [390 terang](screenshots/rejify/modal-audit/vouchers-3-390-light.png) |
| tables | Lihat & unduh QR | Lulus | [390 terang](screenshots/rejify/modal-audit/tables-0-390-light.png) |
| staff | Ubah akun staf | Lulus | [390 terang](screenshots/rejify/modal-audit/staff-0-390-light.png) |
| reservations | Pengaturan | Lulus | [390 terang](screenshots/rejify/modal-audit/reservations-0-390-light.png) |
| reservations | Tambah reservasi | Lulus | [390 terang](screenshots/rejify/modal-audit/reservations-1-390-light.png) |
| assets | Tambah aset | Lulus | [390 terang](screenshots/rejify/modal-audit/assets-0-390-light.png) |
| assets | Ubah aset | Lulus | [390 terang](screenshots/rejify/modal-audit/assets-1-390-light.png) |
| assets | Audit aset | Lulus | [390 terang](screenshots/rejify/modal-audit/assets-2-390-light.png) |
| assets | Riwayat aset | Lulus | [390 terang](screenshots/rejify/modal-audit/assets-3-390-light.png) |
| orders | Lihat pesanan | Lulus | [390 terang](screenshots/rejify/modal-audit/orders-0-390-light.png) |
| shifts | Tutup shift | Lulus | [390 terang](screenshots/rejify/modal-audit/shifts-0-390-light.png) |
| shifts | Lihat shift | Lulus | [390 terang](screenshots/rejify/modal-audit/shifts-1-390-light.png) |
| cashflow | Catat cashflow | Lulus | [390 terang](screenshots/rejify/modal-audit/cashflow-0-390-light.png) |
| pos | Lihat detail Americano Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-0-390-light.png) |
| pos | Tambah Americano Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-1-390-light.png) |
| pos | Lihat detail Croissant Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-2-390-light.png) |
| pos | Tambah Croissant Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-3-390-light.png) |
| pos | Lihat detail Kopi Susu Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-4-390-light.png) |
| pos | Tambah Kopi Susu Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-5-390-light.png) |
| pos | Lihat detail Nasi Ayam Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-6-390-light.png) |
| pos | Tambah Nasi Ayam Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-7-390-light.png) |
| pos | Lihat detail Pasta Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-8-390-light.png) |
| pos | Tambah Pasta Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-9-390-light.png) |
| pos | Lihat detail Teh Lemon Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-10-390-light.png) |
| pos | Tambah Teh Lemon Sandbox | Lulus | [390 terang](screenshots/rejify/modal-audit/pos-11-390-light.png) |
| referrals-commissions | Catat dibayar | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/referrals-commissions-0-390-light.png) |
| referrals-commissions | Batalkan | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/referrals-commissions-1-390-light.png) |
| stores | Profil | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/stores-0-390-light.png) |
| stores | Arsipkan | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/stores-1-390-light.png) |
| stores | Hapus | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/stores-2-390-light.png) |
| plans | Tambah paket | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/plans-0-390-light.png) |
| plans | Ubah | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/plans-1-390-light.png) |
| plans | Arsipkan | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/plans-2-390-light.png) |
| plans | Hapus | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/plans-3-390-light.png) |
| tenants | Profil | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/tenants-0-390-light.png) |
| tenants | Aktivasi / perpanjang | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/tenants-1-390-light.png) |
| history | Detail | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/history-0-390-light.png) |
| history | Koreksi / refund | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/history-1-390-light.png) |
| cashflow | Catat cashflow | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/cashflow-0-390-light.png) |
| cashflow | Detail catatan | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/cashflow-1-390-light.png) |
| cashflow | Koreksi catatan | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/cashflow-2-390-light.png) |
| cashflow | Batalkan catatan | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/cashflow-3-390-light.png) |
| referrals | Ubah kode | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/referrals-0-390-light.png) |
| referrals | Arsipkan kode | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/referrals-1-390-light.png) |
| referrals | Detail referral | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/referrals-2-390-light.png) |
| security | Rincian | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/security-0-390-light.png) |
| sessions | Cabut semua sesi | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/sessions-0-390-light.png) |
| ai | Atur toko | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/ai-0-390-light.png) |
| announcements | Buat pengumuman | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/announcements-0-390-light.png) |
| announcements | Ubah | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/announcements-1-390-light.png) |
| announcements | Hapus | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/announcements-2-390-light.png) |
| sandbox | Reset sandbox | Lulus | [390 terang](screenshots/rejify/platform-modal-audit/sandbox-0-390-light.png) |
| Admin toko — dialog bersarang | checkout | Lulus | [390 terang](screenshots/rejify/modal-audit/deep-checkout-390-light.png) |
| Admin toko — dialog bersarang | table-qr | Lulus | [390 terang](screenshots/rejify/modal-audit/deep-table-qr-390-light.png) |
| Admin toko — dialog bersarang | bank-account | Lulus | [390 terang](screenshots/rejify/modal-audit/deep-bank-account-390-light.png) |
| Admin toko — dialog bersarang | ingredient-receipt | Lulus | [390 terang](screenshots/rejify/modal-audit/deep-ingredient-receipt-390-light.png) |
| Admin toko — dialog bersarang | help-center | Lulus | [390 terang](screenshots/rejify/modal-audit/deep-help-center-390-light.png) |
| Admin toko — dialog bersarang | order-notifications | Lulus | [390 terang](screenshots/rejify/modal-audit/deep-order-notifications-390-light.png) |
| Admin toko — dialog bersarang | product-gallery | Lulus | [390 terang](screenshots/rejify/modal-audit/deep-product-gallery-390-light.png) |

Jumlah akhir: **94 skenario** (60 admin toko, 27 Super Admin, 7 dialog bersarang). Galeri menggunakan respons foto SVG sintetis tanpa mengunggah atau mengubah katalog.

Bukti zoom asli: [indikator 125%](screenshots/rejify/chrome-audit-native-125.png), [Ringkasan](screenshots/rejify/profile-overview-native-125.png), [Langganan](screenshots/rejify/profile-subscription-native-125.png), [Anggota](screenshots/rejify/profile-members-native-125.png), [Pembayaran](screenshots/rejify/profile-payments-native-125.png), [Aktivitas](screenshots/rejify/profile-activity-native-125.png).


## Tambahan dialog 2FA profil

Alur password, setup QR/TOTP, batal/resume, recovery/regenerasi dan penonaktifan diperiksa melalui browser lokal dan staging. Viewport 390/768/1440, terang/gelap, Indonesia/Inggris lulus tanpa overflow/runtime error. Tinjauan visual dilakukan pada kartu ponsel/desktop, dialog setup dengan QR/kunci disamarkan, profil Super Admin dan anggota online. Bukti `screenshots/rejify/two-factor/`; pengujian ini tidak mengklaim pengulangan zoom browser asli 125%.
