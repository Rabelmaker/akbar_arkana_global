# Blueprint proyek

Laravel menyajikan satu entry point Blade dan API JSON /api/v1. Fortify menyediakan autentikasi berbasis sesi. Sanctum melindungi API sesi. Vue Router mengatur navigasi dan Pinia menyimpan preferensi lokal. Domain berikutnya mencakup Tenancy, Merchant, Authorization, Catalog, Inventory, Sales, Payment, Cashier, Finance, Reporting, Notification, Subscription, Marketing, dan AI.

Referensi food-pos menunjukkan fulfillment, konsumsi stok resep, dan pembalikan transaksi sebagai operasi atomik. Office CMS memisahkan izin lihat, buat, ubah, dan hapus role. Halaman Office CMS tidak dapat di-resolve, sehingga rujukan diambil dari route dan controller lokal.
