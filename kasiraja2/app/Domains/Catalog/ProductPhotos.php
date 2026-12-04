<?php

namespace App\Domains\Catalog;

use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProductPhotos
{
    private const LIMIT = 8;

    public function __construct(
        private CatalogAccess $access,
        private TenantEntitlements $entitlements,
        private ProductPhotoFiles $files,
    ) {}

    public function index(Request $request, int $merchant, int $product): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $record = $this->products($tenant, $product)->firstOrFail(['photo_key']);

        return response()->json($this->gallery($tenant, $merchant, $product, $record->photo_key));
    }

    public function store(Request $request, int $merchant, int $product): JsonResponse
    {
        return $this->upload($request, $merchant, $product, true);
    }

    public function append(Request $request, int $merchant, int $product): JsonResponse
    {
        return $this->upload($request, $merchant, $product, false);
    }

    private function upload(Request $request, int $merchant, int $product, bool $replace): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $this->products($tenant, $product)->firstOrFail(['id']);
        $this->authorizeWrite($tenant);
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=3200,max_height=3200']]);

        $key = (string) Str::uuid();
        try {
            $this->files->store($request->file('photo'), $tenant, $product, $key);
            [$old, $gallery] = DB::transaction(function () use ($request, $merchant, $product, $tenant, $key, $replace): array {
                $this->lockWritable($request, $merchant, $tenant);
                $scope = $this->products($tenant, $product);
                $primary = $scope->firstOrFail(['photo_key'])->photo_key;
                $photos = $this->photos($tenant, $product);
                $old = $replace ? $primary : null;
                if ($old !== null) {
                    (clone $photos)->where('photo_key', $old)->delete();
                }
                if ($photos->count() >= self::LIMIT) {
                    throw new HttpResponseException(response()->json(['code' => 'product_photo_limit'], 409));
                }
                DB::table('product_photos')->insert(['tenant_id' => $tenant, 'product_id' => $product, 'photo_key' => $key]);
                if ($replace || $primary === null) {
                    $primary = $key;
                    $scope->update(['photo_key' => $key, 'updated_at' => now()]);
                }

                return [$old, $this->gallery($tenant, $merchant, $product, $primary)];
            }, attempts: 3);
        } catch (Throwable $error) {
            $this->files->remove($tenant, $product, $key);
            throw $error;
        }
        if ($old !== null) {
            $this->files->remove($tenant, $product, $old);
        }

        return response()->json($gallery, $replace ? 200 : 201);
    }

    public function setPrimary(Request $request, int $merchant, int $product, string $key): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        $gallery = DB::transaction(function () use ($request, $merchant, $product, $tenant, $key): array {
            $this->lockWritable($request, $merchant, $tenant);
            $this->photos($tenant, $product)->where('photo_key', $key)->firstOrFail(['id']);
            $this->products($tenant, $product)->update(['photo_key' => $key, 'updated_at' => now()]);

            return $this->gallery($tenant, $merchant, $product, $key);
        }, attempts: 3);

        return response()->json($gallery);
    }

    public function destroy(Request $request, int $merchant, int $product, ?string $key = null): JsonResponse
    {
        $tenant = $this->access->tenant($request, $merchant);
        [$removed, $gallery] = DB::transaction(function () use ($request, $merchant, $product, $tenant, $key): array {
            $this->lockWritable($request, $merchant, $tenant);
            $scope = $this->products($tenant, $product);
            $primary = $scope->firstOrFail(['photo_key'])->photo_key;
            $removed = $key ?? $primary;
            $photos = $this->photos($tenant, $product);
            if ($removed !== null) {
                abort_unless((clone $photos)->where('photo_key', $removed)->delete() === 1, 404);
                if ($removed === $primary) {
                    $primary = $photos->orderBy('id')->value('photo_key');
                    $scope->update(['photo_key' => $primary, 'updated_at' => now()]);
                }
            }

            return [$removed, $this->gallery($tenant, $merchant, $product, $primary)];
        }, attempts: 3);

        if ($removed !== null) {
            $this->files->remove($tenant, $product, $removed);
        }

        return response()->json($gallery);
    }

    public function show(Request $request, int $merchant, int $product, string $key, string $size): StreamedResponse
    {
        $tenant = $this->access->mediaTenant($request, $merchant);
        $this->photos($tenant, $product)->where('photo_key', $key)->firstOrFail(['id']);
        $path = ProductPhotoFiles::path($tenant, $product, $key, $size);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, 'product.webp', [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function urls(int $merchant, int $product, ?string $key): array
    {
        if ($key === null) {
            return ['photo_url' => null, 'thumbnail_url' => null];
        }

        $base = "/catalog-media/{$merchant}/{$product}/{$key}/";

        return ['photo_url' => $base.'large', 'thumbnail_url' => $base.'thumb'];
    }

    private function gallery(int $tenant, int $merchant, int $product, ?string $primary): array
    {
        return [
            ...self::urls($merchant, $product, $primary),
            'limit' => self::LIMIT,
            'photos' => $this->photos($tenant, $product)->orderBy('id')->pluck('photo_key')
                ->map(fn (string $key) => [
                    'key' => $key,
                    'is_primary' => $key === $primary,
                    ...self::urls($merchant, $product, $key),
                ]),
        ];
    }

    private function lockWritable(Request $request, int $merchant, int $tenant): void
    {
        $this->access->lockTenant($request, $merchant, $tenant);
        $this->authorizeWrite($tenant);
    }

    private function authorizeWrite(int $tenant): void
    {
        if (! $this->entitlements->catalogWritable($tenant)) {
            throw new HttpResponseException(response()->json(['code' => 'product_catalog_inactive'], 403));
        }
    }

    private function products(int $tenant, int $product): Builder
    {
        return DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->where('id', $product);
    }

    private function photos(int $tenant, int $product): Builder
    {
        return DB::table('product_photos')->where('tenant_id', $tenant)->where('product_id', $product);
    }
}
