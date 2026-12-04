<?php

namespace App\Domains\Catalog;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProductPhotoFiles
{
    public function store(UploadedFile $file, int $tenant, int $product, string $key): void
    {
        $path = $file->getPathname();
        $contents = file_get_contents($path);
        $image = $contents === false ? false : @imagecreatefromstring($contents);
        if ($image === false) {
            throw ValidationException::withMessages(['photo' => __('Foto tidak dapat dibaca.')]);
        }

        foreach (['large' => 1280, 'thumb' => 240] as $size => $edge) {
            $scaled = $this->resize($image, $edge);
            ob_start();
            try {
                $encoded = imagewebp($scaled, null, 84);
                $bytes = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            if (! $encoded || ! $bytes || ! Storage::disk('local')->put(self::path($tenant, $product, $key, $size), $bytes)) {
                throw new RuntimeException('Could not store the optimized product photo.');
            }
        }
    }

    public function remove(int $tenant, int $product, string $key): void
    {
        Storage::disk('local')->delete([
            self::path($tenant, $product, $key, 'large'),
            self::path($tenant, $product, $key, 'thumb'),
        ]);
    }

    public static function path(int $tenant, int $product, string $key, string $size): string
    {
        return "catalog/{$tenant}/products/{$product}/{$key}-{$size}.webp";
    }

    private function resize(GdImage $image, int $edge): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $edge / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($canvas === false) {
            throw new RuntimeException('Could not allocate an image buffer.');
        }
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        if (! imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
            throw new RuntimeException('Could not resize product photo.');
        }

        return $canvas;
    }
}
