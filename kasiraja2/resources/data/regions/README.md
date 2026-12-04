# Referensi wilayah Indonesia

Snapshot lokal untuk select alamat cabang. Formulir membaca database aplikasi, bukan API pihak ketiga.

- Sumber: [cahyadsn/wilayah](https://github.com/cahyadsn/wilayah), commit `c2eff0881e3c75b8822f8c84ea9d23affc11aadb`, berkas `db/wilayah.sql`.
- Diambil 2 Desember 2026. Metadata dan SHA-256 berkas SQL asal disimpan pada `indonesia.json`.
- Lisensi MIT dan atribusi disertakan pada `LICENSE`.
- Hanya tiga tingkat yang disertakan: 38 provinsi, 514 kota/kabupaten, dan 7.265 kecamatan (7.817 baris). Desa, pulau, koordinat dan kode pos tidak diimpor.
- SQL tidak pernah dieksekusi. Pasangan kode/nama diekstrak menjadi JSON, keunikan kode dan keberadaan seluruh induk diperiksa, lalu seeder melakukan upsert berurutan menurut tingkat.

Jalankan `herd php artisan migrate --force` dan `herd php artisan db:seed --class=AdministrativeRegionSeeder` pada lokal. DatabaseSeeder juga memanggil seeder referensi ini. Pengulangan tidak menambah duplikat atau menghapus referensi yang masih digunakan.

API sesi terautentikasi: `GET /api/v1/regions` untuk provinsi; `?parent_code=11` untuk kota/kabupaten; `?parent_code=11.01` untuk kecamatan. Kode/nama dari database divalidasi server saat menyimpan profil cabang. Nama bebas lama tetap tersimpan sampai pengguna menggantinya melalui select.
