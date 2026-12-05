<?php

namespace App\Domains\Operations;

use App\Domains\Catalog\CatalogAccess;
use App\Domains\Catalog\ProductPhotoFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductGallery
{
    public function staff(Request $r, int $merchant, int $product, ?string $key = null, string $size = 'large')
    {
        $tenant = app(CatalogAccess::class)->mediaTenant($r, $merchant);

        return $this->render($tenant, $product, $r->url(), $key, $size, false);
    }

    public function menu(Request $r, string $token, int $product, ?string $key = null, string $size = 'large')
    {
        $link = app(PublicMenus::class)->resolve($token);
        app(SaleCatalog::class)->available($link->tenant_id, $link->merchant_id)->where('products.id', $product)->firstOrFail();

        return $this->render($link->tenant_id, $product, $r->url(), $key, $size);
    }

    public function order(Request $r, int $merchant, int $order, int $product, ?string $key = null, string $size = 'large')
    {
        app(CashAccess::class)->merchant($r, $merchant, 'orders.view');
        $o = DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->firstOrFail();

        return $this->orderMedia($o, $product, $r->url(), $key, $size);
    }

    public function tracking(Request $r, string $token, int $product, ?string $key = null, string $size = 'large')
    {
        $o = app(SplitPayments::class)->resolve($token);

        return $this->orderMedia($o, $product, $r->url(), $key, $size);
    }

    public function account(Request $r, string $token, int $order, int $product, ?string $key = null, string $size = 'large')
    {
        $link = app(PublicMenus::class)->resolve($token);
        $customer = app(CustomerAccess::class)->requireCustomer($r, $link->merchant_id);
        $o = DB::table('sales_orders')->where('merchant_id', $link->merchant_id)->where('customer_id', $customer->id)->where('id', $order)->firstOrFail();

        return $this->orderMedia($o, $product, $r->url(), $key, $size);
    }

    private function orderMedia(object $o, int $product, string $url, ?string $key, string $size)
    {
        DB::table('sales_order_lines')->where('order_id', $o->id)->where('product_id', $product)->firstOrFail();
        $tenant = (int) DB::table('merchants')->where('id', $o->merchant_id)->value('tenant_id');

        return $this->render($tenant, $product, $url, $key, $size);
    }

    private function render(int $tenant, int $product, string $url, ?string $key, string $size, bool $activeOnly = true)
    {
        $record = DB::table('products')->where('tenant_id', $tenant)->where('id', $product)->whereNull('deleted_at')->first();
        $photos = $record ? DB::table('product_photos')->where('tenant_id', $tenant)->where('product_id', $product)->orderBy('id')->pluck('photo_key')->all() : [];
        $variants = $record ? DB::table('product_variants')->where('tenant_id', $tenant)->where('product_id', $product)->when($activeOnly, fn ($q) => $q->where('is_active', true))->whereNotNull('photo_key')->get(['id', 'name', 'photo_key']) : collect();
        if ($key) {
            abort_unless(in_array($key, [...$photos, ...$variants->pluck('photo_key')->all()], true), 404);
            abort_unless(in_array($size, ['large', 'thumb']), 404);
            $path = ProductPhotoFiles::path($tenant, $product, $key, $size);
            abort_unless(Storage::disk('local')->exists($path), 404);

            return Storage::disk('local')->response($path, 'product.webp', ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        }
        $rows = [];
        if ($record && in_array($record->photo_key, $photos, true)) {
            $photos = array_values(array_unique([$record->photo_key, ...$photos]));
        }
        foreach ($photos as $photo) {
            $rows[] = ['key' => $photo, 'url' => $url.'/media/'.$photo.'/large', 'thumbnail_url' => $url.'/media/'.$photo.'/thumb', 'variant_id' => null];
        }
        foreach ($variants as $v) {
            $rows[] = ['key' => $v->photo_key, 'url' => $url.'/media/'.$v->photo_key.'/large', 'thumbnail_url' => $url.'/media/'.$v->photo_key.'/thumb', 'variant_id' => $v->id, 'name' => $v->name];
        }

        return response()->json(['photos' => $rows])->header('Cache-Control', 'private, no-store');
    }
}
