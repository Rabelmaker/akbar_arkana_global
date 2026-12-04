# Akun staf dan izin toko

Menu **Akun staf dan peran** memiliki tab **Akun staf** serta **Peran dan izin**. Rute lama `/roles` diarahkan ke tab peran.

## Akun staf

Pemilik/pengelola yang berizin mengisi nama, email unik, kata sandi beserta konfirmasi, lalu memilih peran. Akun langsung terikat pada toko aktif, tanpa tautan undangan dan tanpa mengganti sesi pengelola. Kata sandi menggunakan hashing model User/Fortify. Pembuatan akun mengikuti kuota pengguna paket.

Akun staf dapat diubah identitas, kata sandi opsional, serta perannya. Cabut akses menghapus keanggotaan/izin toko dan mempertahankan akun serta riwayat transaksi. Pemilik, diri sendiri, super admin, dan anggota dengan izin lebih tinggi tetap dilindungi.

## Izin per tindakan

Izin yang dapat dipilih mencakup **Lihat dasbor toko** (`merchant.view`), **Gunakan kasir** (`pos.use`), serta tindakan berikut.

| Fitur | Izin |
| --- | --- |
| Produk | Lihat, Tambah, Ubah, Hapus/arsip, Impor, Ekspor |
| Stok produk | Lihat, Ubah |
| Kategori dan subkategori | Lihat, Tambah, Ubah, Hapus/arsip |
| Add-on | Lihat, Tambah, Ubah, Hapus/arsip |
| Bahan baku | Lihat, Tambah, Ubah, Hapus/arsip |
| Alat dan kemasan | Lihat, Tambah, Ubah, Hapus/arsip |
| Resep | Lihat, Tambah, Ubah, Hapus/arsip |
| Mutasi bahan dan kemasan | Lihat, Tambah |
| Meja dan QR menu | Lihat, Tambah, Ubah, Hapus/arsip |
| Pelanggan | Lihat, Tambah, Ubah, Hapus/arsip, Pulihkan |
| Diskon | Lihat, Tambah, Ubah, Hapus/arsip |
| Voucher | Lihat, Tambah, Ubah, Hapus/arsip |
| Pesanan | Lihat, Terima pembayaran, Ubah, Batalkan, Refund, Bagi tagihan, Verifikasi pembayaran |
| Pesanan pelanggan | Lihat, Terima pesanan, Tolak pesanan |
| Shift kasir | Lihat, Tambah, Tutup shift |
| Arus kas | Lihat, Tambah, Ubah, Hapus/arsip |
| Laporan penjualan | Lihat, Ekspor |
| Poin pelanggan | Lihat, Tukar hadiah, Koreksi poin, Batalkan hadiah, Atur program |
| Akun staf | Lihat, Tambah, Ubah, Hapus/arsip |
| Peran dan izin | Lihat, Tambah, Ubah, Hapus/arsip |
| Pengaturan toko | Lihat, Ubah |
| Asisten AI | Lihat, Ubah |

Izin berlaku hanya dalam toko aktif yang diverifikasi dari keanggotaan dan penetapan akun di server. Pengelola tidak dapat memberikan izin yang tidak dimilikinya. Mengaktifkan izin tindakan pada editor juga memilih izin baca modul agar daftar dapat digunakan. Izin tersebut tidak menghapus aturan bisnis: stok, status pembayaran, shift aktif, validasi data, serta perlindungan pemilik tetap berlaku.

## Kompatibilitas dan istilah

Izin kelompok lama tetap dikenali dan dijabarkan ke izin tindakan saat peran lama diedit. Menyimpan peran melalui editor memakai daftar tindakan eksplisit sehingga tidak ada izin kelompok tersembunyi yang tertinggal. Izin tambahan pelanggan/penukaran hadiah tidak disebarkan otomatis ke seluruh staf lama; pemilik memilih peran yang sesuai.

Istilah antarmuka menggunakan **Toko**, **Pengaturan toko**, **Identitas toko**, **Kontak**, **Rekening**, dan **Pajak dan struk**. Nama bisnis tersimpan, endpoint API, foreign key merchant, dan konteks tenant dipertahankan agar kompatibel.
