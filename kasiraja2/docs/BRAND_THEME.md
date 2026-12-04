# Logo dan warna KasirAja

Panduan pengguna pada 1 Desember 2026 menggantikan penggunaan sementara warna ungu default. Komponen dan susunan Materialize tetap dipakai.

Logo terang berasal dari `logo terang kasiraja.png`, untuk permukaan terang. Logo gelap berasal dari `logo gelap kasiraja.png`, untuk permukaan gelap. Kedua PNG asli disalin tanpa pengolahan ke `public/kasiraja-light.png` dan `public/kasiraja-dark.png`. Proporsi tampil dijaga menggunakan `object-fit: contain`; area merek 124 × 74 piksel. Sumber lokal pengguna berada di Google Drive, folder Akbar Arkana Global/pos.

| Peran | Terang | Gelap |
| --- | --- | --- |
| Primer/CTA | #00AA13 | #64DB75 |
| Hover primer | #00880F | #45BD57 |
| Permukaan primer | #E5F7E7 | #203A2D |
| Latar halaman | #FFFFFF | #10151C |
| Kartu/navbar/sidebar | #F7F7F7 | #19232F |
| Teks utama | #1C1D1D | #F2F5F7 |
| Teks sekunder | #686868 | #B6BEC9 |
| Border | #E5E5E5 | #344252 |
| Error | #EE2737 | #FF7C87 |
| Warning | #EF6A00 | #FFAB66 |
| Info/pembayaran | #00AED6 | #51D4F2 |

Token berada di `resources/js/kasiraja/materialize/theme.ts`. Revisi 1 Desember 2026 mengikuti permintaan agar ukuran tombol tema terang sama dengan tema gelap: tombol default memakai tinggi 38 piksel, teks 15 piksel, bobot 500. Aturan khusus tema terang yang sebelumnya memperbesar tombol menjadi 44 piksel/19 piksel/bold telah dihapus. Revisi kontras berikutnya memakai hijau #00880F dan teks putih khusus tombol primer/sukses terisi pada tema terang; token identitas #00AA13 tetap dipertahankan. Tema gelap memakai teks charcoal di atas hijau terang. Hover dikecualikan untuk tombol nonaktif; Checkout nonaktif memakai warna netral. Ukuran 38/15 piksel dan bobot 500 tetap sama di kedua tema. Tautan dan tulisan tonal kecil memakai #00770D. Tulisan status memakai varian ink yang lebih gelap; tombol error terisi memakai merah gelap agar teks putih tetap terbaca. Acuan: [WCAG SC 1.4.3](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html).

Komposisi mengikuti arahan sekitar 80% permukaan netral, 15% teks gelap, dan 5% aksen hijau: halaman putih, kartu abu terang, ikon ringkasan netral, dan menu aktif mint tonal. Area merek sidebar kini 180 × 108 piksel, terpusat dalam header setinggi 148 piksel. Logo autentikasi tetap proporsional 124 × 74 piksel. URL PNG memakai parameter versi untuk memperbarui cache logo lama.

Revisi terbaru mengecilkan area logo sidebar menjadi **120 × 72 piksel** dalam header **100 piksel**, sesuai umpan balik bahwa ukuran sebelumnya terlalu besar. Logo memakai object-fit contain, tetap terpusat dan proporsional. Kontrol cabang menjadi menu tombol dengan identitas toko. Bahasa memakai bendera SVG, sedangkan kontrol tema menjadi matahari/bulan langsung dengan transisi singkat dan penghormatan pada reduced motion.

Scrollbar sidebar memakai jalur transparan, thumb tipis membulat dengan warna teks permukaan beropasitas rendah, serta aksen hijau saat hover/drag. Bayangan halus atas/bawah mengikuti posisi gulir untuk menandakan konten lanjutan. Smooth scroll hanya aktif ketika pengguna tidak meminta reduced motion. Ruang bawah menu dipertahankan.

Tema gelap merupakan adaptasi karena gambar panduan hanya menetapkan nilai untuk tema terang. Aksen neon pada logo asli dipertahankan; warna tombol memakai hijau panduan. Tidak ada perubahan pada data bisnis atau harga akibat perubahan tema.
