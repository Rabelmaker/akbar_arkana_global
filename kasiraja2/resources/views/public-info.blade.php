@php
$pages = [
 'faq'=>['Pertanyaan umum',[
 'Apa itu Rejify?'=>'Rejify adalah aplikasi kasir untuk mengelola pesanan, produk, stok, anggota toko, dan laporan penjualan. Pemilik memilih paket sesuai kebutuhan satu toko.',
 'Bagaimana cara memperpanjang paket?'=>'Masuk sebagai pemilik, buka Langganan, pilih paket dan lanjutkan ke iPaymu. Pilih metode yang tersedia pada halaman pembayaran. Untuk paket bulanan aktif yang sama, perpanjangan dihitung dari akhir masa aktif.',
 'Bagaimana pelanggan membayar pesanan?'=>'Jika toko mengaktifkan pembayaran online, buka tagihan pesanan dan pindai QRIS sesuai nominal. Tunggu konfirmasi pembayaran dan konfirmasi pesanan dari kasir.',
 'Sudah membayar tetapi status belum berubah?'=>'Jangan mengulang pembayaran. Simpan nomor referensi, waktu dan nominal transaksi. Hubungi kasir untuk pesanan atau tim Rejify untuk langganan.',
 ]],
 'refund'=>['Kebijakan pengembalian dana',[
 'Pembayaran langganan'=>'Jika terjadi pembayaran ganda, nominal keliru, atau layanan belum aktif setelah pembayaran berhasil, ajukan pemeriksaan melalui admin@akbararkana.com.',
 'Pembayaran pesanan toko'=>'Hubungi toko tempat Anda bertransaksi untuk pembatalan atau kendala pesanan. Jika status pembayaran berbeda dengan bukti transaksi, tim Rejify dapat membantu menelusuri referensi pembayaran.',
 'Cara pengajuan'=>'Sertakan nama toko, email akun, tanggal, nominal, nomor referensi, dan bukti pembayaran yang telah disamarkan. Jangan mengirim PIN, OTP, atau kata sandi.',
 'Proses pemeriksaan'=>'Tim akan mencocokkan bukti dengan catatan transaksi dan menyampaikan hasil melalui email. Jika disetujui, proses dan waktu pengembalian mengikuti metode pembayaran serta penyedia terkait. Transaksi simulasi tidak melibatkan dana riil.',
 ]],
 'syarat-ketentuan'=>['Syarat dan ketentuan',[
 'Layanan'=>'PT Akbar Arkana Global menyediakan Rejify untuk membantu pengelolaan toko. Pemilik bertanggung jawab atas data usaha, produk, harga, dan hak akses anggota.',
 'Keamanan akun'=>'Gunakan data yang benar, jaga kerahasiaan akses, dan segera laporkan penggunaan akun tanpa izin. Dilarang mengakses data toko lain atau memanipulasi transaksi.',
 'Paket dan pembayaran'=>'Periksa harga, kuota, dan periode sebelum membayar. Satu paket bulanan berlaku untuk satu toko dengan satu admin pemilik. Aktivasi dilakukan setelah pembayaran terverifikasi. Kembali dari halaman pembayaran tidak membuktikan pelunasan.',
 'Pesanan pelanggan'=>'Toko bertanggung jawab atas ketersediaan produk, pemenuhan pesanan, serta penanganan keluhan produk. Untuk masalah pembayaran, lihat kebijakan pengembalian dana.',
 ]],
 'kontak'=>['Hubungi Rejify',[
 'PT Akbar Arkana Global'=>'Kota Bekasi, Jawa Barat, Indonesia.',
 'Dukungan akun dan langganan'=>'Kirim email dengan nama toko dan uraian kendala. Untuk masalah pembayaran, tambahkan tanggal, nominal, dan nomor referensi.',
 'Bantuan pesanan'=>'Hubungi kasir toko terlebih dahulu untuk perubahan pesanan. Jangan membagikan kata sandi, PIN, atau kode verifikasi kepada siapa pun.',
 ]],
];
[$title,$items]=$pages[$page];
@endphp
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $title }} · Rejify</title>
<style>
*{box-sizing:border-box}body{margin:auto;padding:24px;max-width:860px;background:#f4f8f6;color:#182b27;font:16px/1.65 system-ui,sans-serif;overflow-wrap:anywhere}
header,nav{display:flex;gap:16px;flex-wrap:wrap;align-items:center}header{justify-content:space-between}a{color:#08733e;text-underline-offset:4px}
main{background:white;border:1px solid #dce8df;border-radius:24px;padding:clamp(20px,5vw,48px);margin:28px 0;box-shadow:0 12px 36px #16372908}
h1{font-size:clamp(26px,5vw,38px);line-height:1.2;margin:0 0 24px}h2{font-size:18px;margin:0 0 6px}p{margin:0;color:#42564f}section{border-top:1px solid #dce8df;padding:20px 0}
aside{padding:14px;background:#fff5d6;border-radius:12px;margin-bottom:18px}nav{margin-bottom:24px}[aria-current]{font-weight:bold;color:#182b27}
</style></head><body>
<header><a href="/"><img src="/branding/rejify/rejify-light.svg" width="134" alt="Rejify"></a><a href="/pricing">Lihat paket</a></header>
<main><h1>{{ $title }}</h1>
@if(app()->environment('staging','local','testing'))<aside>Lingkungan uji coba. Pembayaran disimulasikan tanpa dana riil.</aside>@endif
@foreach($items as $heading=>$description)<section><h2>{{ $heading }}</h2><p>{{ $description }}</p></section>@endforeach
<a href="mailto:admin@akbararkana.com">admin@akbararkana.com</a></main>
<nav aria-label="Informasi Rejify">@foreach($pages as $slug=>$info)<a href="/{{ $slug }}" @if($page===$slug) aria-current="page" @endif>{{ $info[0] }}</a>@endforeach</nav>
</body></html>
