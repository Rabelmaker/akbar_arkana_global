<?php

namespace App\Domains\Operations;

use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;

class DigitalReceipt
{
    public function render(object $order, array $branch, ?string $logo, $lines, $parts, bool $loyaltyEnabled, int $points, string $format, bool $download)
    {
        $money = fn ($n) => 'Rp '.number_format($n / 100, $n % 100 ? 2 : 0, ',', '.');
        $rows = [$branch['name']];
        foreach (['address', 'city', 'province', 'postal_code', 'phone', 'whatsapp', 'email', 'website'] as $key) {
            if (! empty($branch[$key])) {
                $rows[] = $branch[$key];
            }
        }
        $rows[] = 'Struk #'.$order->id.($order->payment_status === 'refunded' ? ' - REFUND' : '');
        $rows[] = 'Kasir: '.$order->cashier_name;
        $rows[] = CarbonImmutable::parse($order->paid_at, 'UTC')->setTimezone($branch['timezone'])->format('d/m/Y H:i');
        if ($order->customer_name) {
            $rows[] = 'Pelanggan: '.$order->customer_name;
        }if ($order->table_name) {
            $rows[] = 'Meja: '.$order->table_name;
        }$rows[] = str_repeat('-', 36);
        foreach ($lines as $line) {
            $rows[] = $line->product_name.($line->is_gift ? ' - GRATIS' : '');
            foreach (['variant_name', 'packaging_name'] as $key) {
                if ($line->$key) {
                    $rows[] = '  '.$line->$key;
                }
            }foreach (json_decode($line->addons, true) as $addon) {
                $rows[] = '  + '.$addon['name'];
            }$rows[] = $line->quantity.' x '.$money($line->is_gift ? 0 : $line->unit_minor).' = '.$money($line->is_gift ? 0 : $line->total_minor);
        }
        $rows[] = str_repeat('-', 36);
        $rows[] = 'Subtotal: '.$money($order->subtotal_minor ?? $order->total_minor);
        if ($order->discount_minor) {
            $rows[] = 'Potongan: -'.$money($order->discount_minor);
        }$rows[] = 'Pajak '.($order->tax_rate_bps / 100).'%: '.$money($order->tax_minor);
        $rows[] = 'TOTAL: '.$money($order->total_minor);
        $names = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris_static' => 'QRIS', 'mixed' => 'Campuran'];
        $rows[] = 'Metode: '.($names[$order->method] ?? $order->method);
        if ($order->method === 'cash') {
            $rows[] = 'Tunai: '.$money($order->received_minor ?? $order->total_minor);
            $rows[] = 'Kembali: '.$money(($order->received_minor ?? $order->total_minor) - $order->total_minor);
        }
        if ($parts->count() > 1) {
            foreach ($parts as $part) {
                $rows[] = $part->label.' - '.($names[$part->method] ?? $part->method).': '.$money($part->amount_minor);
            }
        }
        if ($loyaltyEnabled && $order->customer_id) {
            $rows[] = 'Poin transaksi: +'.($branch['points_earned'] ?? $points);
        }$rows[] = 'Terima kasih atas kunjungan Anda.';
        $wrapped = [];
        foreach ($rows as $row) {
            // Wrap by Unicode characters, including long product names without spaces.
            $chunks = [];
            while (mb_strlen($row) > 56) {
                $chunk = mb_substr($row, 0, 56);
                $break = mb_strrpos($chunk, ' ');
                $length = $break !== false && $break > 15 ? $break : 56;
                $chunks[] = mb_substr($row, 0, $length);
                $row = ltrim(mb_substr($row, $length));
            }
            $chunks[] = $row;
            foreach ($chunks as $text) {
                $wrapped[] = $text;
            }
        }
        // Use the same high-resolution receipt for preview, sharing and PDF.
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $bold = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        $height = count($wrapped) * 36 + 430;
        $image = imagecreatetruecolor(800, $height);
        $background = imagecolorallocate($image, 241, 245, 244);
        $white = imagecolorallocate($image, 255, 255, 255);
        $ink = imagecolorallocate($image, 23, 37, 31);
        $muted = imagecolorallocate($image, 83, 103, 93);
        $green = imagecolorallocate($image, 22, 101, 52);
        $pale = imagecolorallocate($image, 220, 252, 231);
        $rule = imagecolorallocate($image, 226, 234, 230);
        imagefill($image, 0, 0, $background);
        imagefilledrectangle($image, 24, 24, 776, $height - 24, $white);
        $text = function (string $value, int $size, int $x, int $y, int $color, bool $heavy = false) use ($image, $font, $bold): void {
            imagettftext($image, $size, 0, $x, $y, $color, $heavy ? $bold : $font, $value);
        };
        $center = function (string $value, int $size, int $y, int $color, bool $heavy = false) use ($text, $font, $bold): void {
            $box = imagettfbbox($size, 0, $heavy ? $bold : $font, $value);
            $text($value, $size, (int) ((800 - ($box[2] - $box[0])) / 2), $y, $color, $heavy);
        };
        $brand = imagecreatefrompng(public_path('branding/rejify/receipt.png'));
        imagecopyresampled($image, $brand, 310, 30, 0, 0, 180, 54, imagesx($brand), imagesy($brand));
        imagefilledellipse($image, 400, 130, 66, 66, $pale);
        imagesetthickness($image, 4);
        imageline($image, 383, 130, 395, 142, $green);
        imageline($image, 395, 142, 418, 117, $green);
        $center($order->payment_status === 'refunded' ? 'Pembayaran dikembalikan' : 'Pembayaran berhasil', 19, 199, $ink, true);
        $center($money($order->total_minor), 34, 257, $green, true);
        $center('STRUK DIGITAL  /  #'.$order->id, 13, 291, $muted);
        imageline($image, 56, 319, 744, 319, $rule);
        $y = 357;
        foreach ($wrapped as $index => $row) {
            if (str_starts_with($row, '---')) {
                imageline($image, 56, $y - 13, 744, $y - 13, $rule);
                $y += 36;

                continue;
            }
            $heavy = $index === 0 || str_starts_with($row, 'TOTAL:');
            if (str_starts_with($row, 'TOTAL:')) {
                imagefilledrectangle($image, 48, $y - 28, 752, $y + 10, $pale);
            }
            if (preg_match('/^(Subtotal|Potongan|Pajak [0-9.,]+%|TOTAL|Metode|Tunai|Kembali): (.+)$/u', $row, $pair)) {
                $size = $heavy ? 19 : 16;
                $text($pair[1], $size, 56, $y, $heavy ? $ink : $muted, $heavy);
                $box = imagettfbbox($size, 0, $heavy ? $bold : $font, $pair[2]);
                $text($pair[2], $size, 744 - ($box[2] - $box[0]), $y, $heavy ? $ink : $muted, $heavy);
                $y += 36;

                continue;
            }
            $size = $heavy ? 19 : 16;
            $box = imagettfbbox($size, 0, $heavy ? $bold : $font, $row);
            $size = min($size, $size * 680 / max(1, $box[2] - $box[0]));
            $text($row, (int) $size, 56, $y, $heavy ? $ink : $muted, $heavy);
            $y += 36;
        }
        imageline($image, 56, $height - 86, 744, $height - 86, $rule);
        $center('Terima kasih · rejify', 12, $height - 52, $muted);
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);
        $type = 'image/png';
        if ($format === 'pdf') {
            $options = new Options;
            $options->set('isRemoteEnabled', false);
            $options->set('isPhpEnabled', false);
            $options->setChroot(storage_path('app'));
            $pdf = new Dompdf($options);
            $pdf->loadHtml('<html><head><style>@page{margin:0}body{margin:0}img{display:block;width:400pt}</style></head><body><img src="data:image/png;base64,'.base64_encode($bytes).'"></body></html>');
            $pdf->setPaper([0, 0, 400, $height / 2 + 1]);
            $pdf->render();
            $bytes = $pdf->output();
            $type = 'application/pdf';
        }

        return response($bytes)->header('Content-Type', $type)->header('Content-Disposition', ($download ? 'attachment' : 'inline').'; filename="struk-'.$order->id.'.'.$format.'"')->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow')->header('X-Content-Type-Options', 'nosniff');
    }
}
