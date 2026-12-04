# Pemetaan Materialize Vue

Referensi menggunakan resources/ts pada paket vue-laravel-version/typescript-version/full-version Materialize v13.2.0. Tema dan defaults dipakai dari plugins/vuetify.

| Halaman KasirAja | Referensi Vue full version |
|---|---|
| Pola sidebar dan navbar | layouts/components/DefaultLayoutWithVerticalNav.vue |
| Super Admin: tenant, paket, dan audit | pages/apps/user/list/index.vue; pola tabel/filter/aksi dan shell bersama; accordion untuk mobile |
| Login dan registrasi | pages/login.vue dan pages/register.vue |
| Produk | pages/apps/ecommerce/product/list/index.vue |
| Editor produk | pages/apps/ecommerce/product/add/index.vue |
| Kategori dan subkategori | pages/apps/ecommerce/product/category-list.vue |
| Pelanggan dan daftar operasional | pages/apps/ecommerce/customer/list/index.vue |
| Staf | pages/apps/user/list/index.vue |
| Peran | pages/apps/roles/index.vue |
| Pengaturan akun dan merchant | pages/pages/account-settings/[tab].vue |
| Formulir outlined | views/demos/forms/form-layout/DemoFormLayoutVerticalForm.vue |
| Tabel dasar | views/demos/forms/tables/simple-table/DemoSimpleTableBasic.vue |
| Dialog formulir | views/demos/components/dialog/DemoDialogForm.vue |
| Kasir, pilihan produk, dan checkout | pages/apps/ecommerce/product/list/index.vue + demo dialog formulir; alur transaksi KasirAja |
| Pesanan dan detail pembayaran | pages/apps/ecommerce/order/list/index.vue + pages/apps/invoice/preview/[id].vue |
| Shift dan cashflow | pola daftar/invoice, kartu ringkasan, dan demo formulir vertikal |
| Diskon dan voucher | pola daftar ecommerce, demo formulir vertikal, dan demo dialog formulir |
| Dasbor transaksi nyata | pola kartu statistik dan grafik dashboard ecommerce; data dari pembayaran, refund, shift, serta ledger KasirAja |
| Laporan harian | pola daftar ecommerce/invoice, filter tanggal, grafik, dan accordion mobile |
| Publikasi menu/QR | pola list ecommerce, dialog formulir, dan accordion mobile |
| Menu pelanggan publik | pola kartu ecommerce dan filter; shell publik ringan dengan kontrol tema/bahasa aplikasi |
| Antrean pesanan pelanggan | pola daftar order ecommerce, filter status, dialog detail, dan accordion mobile |
| Status pesanan publik | kartu detail/invoice ringkas, chip status, rincian item, serta kontrol tema/bahasa |
| Tombol tutup dialog | @core/components/DialogCloseBtn.vue |

Screenshot komponen sumber dan implementasi KasirAja ada di docs/screenshots/materialize. Renderer referensi dibuat oleh tests/browser/materialize-design.mjs di .cache/materialize-design-reference. Susunan field dan aksi mengikuti data serta izin KasirAja. Tabel berubah menjadi accordion di bawah breakpoint md Vuetify.
