# Rancangan database

Daftar domain berikut merupakan rancangan awal yang lebih luas dari paket rilis. Migrasi yang sudah diterapkan menjadi acuan schema aktual; daftar ini tidak berarti seluruh fitur sudah tersedia. Gunakan database MySQL bersama dengan FK dan indeks komposit untuk hubungan antar data yang dimiliki tenant atau merchant.

Pengelolaan platform menambahkan `merchants.archived_at`, penanda `merchant_invitations.platform_admin_invitation`, dan `platform_management_events` untuk snapshot/alasan perubahan cabang dan admin. FK mempertahankan rujukan historis. Konteks dan menu publik menolak cabang arsip; membership/peran dipertahankan untuk pemulihan. Undangan admin tetap memakai hash token dan mekanisme penerimaan V2, dengan verifikasi tambahan terhadap kewenangan Super Admin pengundang.

Referral memakai `referral_codes`, atribusi unik `tenant_referrals`, `referral_commissions` unik per atribusi/event pembayaran, serta `referral_events`. Tarif disimpan sebagai integer basis point, nominal sebagai integer sen; atribusi mengunci tarif onboarding. Payout terhubung satu-ke-satu dengan pengeluaran `platform_cash_entries.source = referral`, dilindungi dari CRUD manual. Kolom source default manual mempertahankan data cashflow lama. FK dan snapshot mempertahankan riwayat; rollback yang menjatuhkan tabel referral menghapus histori sehingga produksi harus memakai migrasi perbaikan maju dan backup.

- Platform dan tenancy mencakup tenant, merchant, membership, role dan izin per merchant, paket, langganan, invoice, dan entitlement.
- Katalog dan inventori mencakup kategori, subkategori, produk, varian, grup add-on, opsi, unit, bahan, resep, kemasan, supplier, pembelian, penerimaan, transfer, opname, waste, batch, dan movement ledger.
- Penjualan mencakup meja, pelanggan, loyalitas, promosi, voucher, order, item, snapshot add-on, pembayaran, refund, dan event webhook.
- Keuangan mencakup register, shift, serah terima, kas masuk/keluar, tutup harian, persetujuan, financial account, cashflow, dan reconciliation.
- Platform dan integrasi mencakup marketing, referral, commission, cashflow platform, jadwal WhatsApp, penerima, delivery log, penggunaan AI, dan audit log.

Gunakan DECIMAL untuk uang dan kuantitas. Simpan snapshot harga dan diskon pada penjualan serta gunakan reversal di ledger. Uji keunikan idempotency key dan isolasi tenant dengan data sintetis.

Fase 3 telah membuat tabel tenants, merchants, dan merchant_memberships. Foreign key komposit pada membership memverifikasi pasangan tenant dan merchant. Penghapusan akun pemilik dibatasi selama tenant masih tercatat.

Spatie Permission memakai merchant_id sebagai team. Akses platform memakai users.is_platform_admin. users.is_demo_account menandai akun pengembangan agar seeder tidak mengambil alih akun lain.

Undangan staf menyimpan merchant, pengundang, role, email penerima, hash token, kedaluwarsa, dan waktu penerimaan atau pembatalan.

Fase 3 menambah subscription_plans untuk konfigurasi paket dan tenant_subscriptions untuk status akses tenant. Lock baris tenant membuat penerimaan undangan di merchant berbeda memakai satu batas pengguna unik.

subscription_plans.merchant_limit membatasi jumlah merchant per tenant. Pembuatan merchant mengambil lock baris tenant sebelum menghitung kuota dan menyimpan merchant beserta membership pemilik.

Profil merchant menyimpan alamat, provinsi, kota atau kabupaten, kecamatan, kode pos, telepon, WhatsApp, email, dan situs. Kolom tambahan nullable agar merchant yang sudah ada dapat dibuka sebelum profil dilengkapi.

product_categories menyimpan klasifikasi dua tingkat tenant. Foreign key komposit tenant_id dan parent_id membatasi induk pada tenant yang sama. Kolom turunan parent_scope membentuk constraint unik nama pada kategori utama dan pada tiap induk. Arsip mempertahankan kode dan relasi.

products menyimpan data produk dasar tenant, dengan SKU dan barcode unik dalam tenant, harga DECIMAL(12,2), serta foreign key komposit tenant dan klasifikasi. product_limit membatasi jumlah catatan produk per paket, termasuk produk nonaktif.

product_variants memakai foreign key komposit tenant dan produk. Harga DECIMAL(12,2) nullable mengikuti harga induk ketika kosong. SKU dan barcode unik pada setiap tabel dan diperiksa lintas tabel produk dan varian di bawah lock tenant.

addon_groups dan addon_options menyimpan katalog add-on tenant. product_addon_groups menyimpan penugasan dengan foreign key komposit, sehingga produk dan grup harus berada dalam tenant yang sama. Harga tambahan memakai DECIMAL(12,2).

merchant_products menyimpan harga jual opsional dan ketersediaan per cabang. Foreign key komposit memastikan merchant dan produk berasal dari tenant yang sama. Harga dasar dan catatan tanpa override berlaku di cabang lain.

products.photo_key menyimpan versi foto utama. File WebP berukuran besar dan thumbnail memakai jalur privat tenant dan produk. URL dipetakan lewat route yang memeriksa merchant aktif dan izin katalog.

product_photos menyimpan identitas file galeri per tenant dan produk. products.photo_key tetap sebagai penunjuk foto utama. Migrasi mengisi galeri dari semua penunjuk yang sudah ada.
