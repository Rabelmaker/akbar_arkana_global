<?php

namespace App\Domains\Operations;

use App\Domains\Catalog\ProductPhotoFiles;
use App\Domains\Platform\PlatformSettings;
use App\Domains\Platform\Xendit;
use App\Domains\Subscription\TenantEntitlements;
use App\Support\PageSize;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PublicMenus
{
    public function __construct(private CashAccess $access, private SaleCatalog $catalog, private TenantEntitlements $entitlements) {}

    public function index(Request $request, int $merchant): JsonResponse
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'table_search' => ['nullable', 'string', 'max:100']]);
        $links = DB::table('public_menu_links as links')->leftJoin('dining_tables as tables', 'tables.id', '=', 'links.table_id')
            ->whereNull('links.deleted_at')->where('links.merchant_id', $merchant)->orderByDesc('links.id')->select('links.*', 'tables.name as table_name', 'tables.archived_at as table_archived_at')->paginate(PageSize::get());
        $links->through(fn (object $link) => $this->resource($link));

        $default = DB::table('public_menu_links')->where('merchant_id', $merchant)->where('default_slot', 1)->whereNull('revoked_at')->whereNull('deleted_at')->first();

        return response()->json(['default_link' => $default ? $this->resource($default) : null, 'links' => $links, 'tables' => DB::table('dining_tables')->where('merchant_id', $merchant)->whereNull('archived_at')
            ->where('name', 'like', '%'.($data['table_search'] ?? '').'%')->orderBy('name')->limit(100)->get(['id', 'name'])]);
    }

    public function store(Request $request, int $merchant): JsonResponse
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');

        return DB::transaction(function () use ($request, $merchant): JsonResponse {
            $active = $this->access->lock($request, $merchant, 'merchant.settings.manage');
            abort_unless($this->entitlements->catalogWritable($active->tenant_id), 403, 'Langganan belum aktif untuk publikasi menu.');
            $data = $request->validate(['label' => ['required', 'string', 'max:100'], 'table_id' => ['nullable', 'integer',
                Rule::exists('dining_tables', 'id')->where('merchant_id', $merchant)->whereNull('archived_at')]]);
            abort_if(DB::table('public_menu_links')->whereNull('deleted_at')->where('merchant_id', $merchant)->whereNull('revoked_at')->count() >= 100, 422, 'Maksimal 100 tautan aktif. Cabut tautan lama terlebih dahulu.');
            $token = bin2hex(random_bytes(32));
            $id = DB::table('public_menu_links')->insertGetId(['merchant_id' => $merchant, 'table_id' => $data['table_id'] ?? null,
                'label' => $data['label'], 'token_hash' => hash('sha256', $token), 'token_ciphertext' => Crypt::encryptString($token), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);

            return response()->json($this->resource(DB::table('public_menu_links')->where('id', $id)->firstOrFail()), 201);
        }, attempts: 3);
    }

    public function revoke(Request $request, int $merchant, int $link): JsonResponse
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');

        return DB::transaction(function () use ($request, $merchant, $link): JsonResponse {
            $this->access->lock($request, $merchant, 'merchant.settings.manage');
            $query = DB::table('public_menu_links')->whereNull('deleted_at')->where('merchant_id', $merchant)->where('id', $link);
            $record = (clone $query)->firstOrFail();
            if ($record->revoked_at === null) {
                $query->update(['default_slot' => null, 'revoked_at' => now('UTC'), 'updated_at' => now('UTC')]);
                if ($record->default_slot) {
                    app(UniversalMenu::class)->ensure($merchant);
                }
            }

            return response()->json(['revoked' => true]);
        }, attempts: 3);
    }

    public function destroy(Request $request, int $merchant, int $link)
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');

        return DB::transaction(function () use ($request, $merchant, $link) {
            $this->access->lock($request, $merchant, 'merchant.settings.manage');
            $query = DB::table('public_menu_links')->where('merchant_id', $merchant)->where('id', $link)->whereNull('deleted_at');
            $record = (clone $query)->firstOrFail();
            $query->update(['default_slot' => null, 'deleted_at' => now(), 'revoked_at' => now(), 'updated_at' => now()]);

            if ($record->default_slot) {
                app(UniversalMenu::class)->ensure($merchant);
            }

            return response()->noContent();
        }, 3);
    }

    public function qr(Request $request, int $merchant, int $link)
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        $record = DB::table('public_menu_links')->whereNull('deleted_at')->where('merchant_id', $merchant)->where('id', $link)->whereNull('revoked_at')->firstOrFail();
        $writer = new Writer(new ImageRenderer(new RendererStyle(320, 4), new SvgImageBackEnd));

        return response($writer->writeString($this->resource($record)['url']), 200, ['Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store', 'Content-Disposition' => 'inline; filename="menu-'.$link.'.svg"', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function show(Request $request, string $token): JsonResponse
    {
        $link = $this->resolve($token);
        $data = $request->validate(['product_id' => ['nullable', 'integer', 'min:1'], 'q' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1'],
            'subcategory_id' => ['nullable', 'integer', 'min:1'], 'category_id' => ['nullable', 'integer', 'min:1'], 'budget' => ['nullable', CashAmounts::RULE]]);
        $query = $this->catalog->available($link->tenant_id, $link->merchant_id);
        $classifications = (clone $query)->get(['products.category_id', 'classification.parent_id']);
        $ids = $classifications->flatMap(fn ($row) => [$row->category_id, $row->parent_id])->filter()->unique();
        $categories = $this->catalog->categories($link->tenant_id)->whereIn('id', $ids)->values();
        if (isset($data['product_id'])) {
            $query->where('products.id', $data['product_id']);
        }
        if (! empty($data['q'])) {
            $query->where('products.name', 'like', '%'.$data['q'].'%');
        }
        $this->catalog->filter($query, $link->tenant_id, $data);
        if (isset($data['budget'])) {
            $query->whereRaw('CAST(COALESCE(branch.selling_price, products.selling_price) AS DECIMAL(12,2)) <= CAST(? AS DECIMAL(12,2))', [$data['budget']]);
        }
        $products = $query->orderBy('products.name')->orderBy('products.id')->paginate(PageSize::get('per_page', [10, 12, 24, 25, 36, 48, 50, 100], 12));
        request()->attributes->set('catalog_fulfillment', $link->table_id ? 'dine_in' : request()->input('fulfillment', 'takeaway'));
        $config = $this->catalog->configuration($link->tenant_id, $products->pluck('id')->all());
        $packaging = app(PackagingOptions::class)->forProducts($link->merchant_id, $products->pluck('id')->all());
        $variantPacking = app(PackagingOptions::class)->forVariants($link->merchant_id, $config['variants']->flatten(1)->pluck('id')->all());
        $products->through(function (object $product) use ($link, $config, $token, $packaging, $variantPacking): array {
            $card = $this->catalog->card($product, $link->merchant_id, $config);
            unset($card['sku']);
            $card['gallery_url'] = '/api/v1/menu/'.$token.'/gallery/'.$product->id;
            foreach ($card['variants'] as &$choice) {
                if ($choice['photo_url']) {
                    $choice['photo_url'] = str_replace('/api/v1/product-gallery/'.$link->merchant_id.'/'.$product->id, '/api/v1/menu/'.$token.'/gallery/'.$product->id, $choice['photo_url']);
                }
            }unset($choice);
            $card['packaging'] = array_slice($packaging[$product->id] ?? [], 0, 1);
            foreach ($card['variants'] as &$variant) {
                if (array_key_exists($variant['id'], $variantPacking)) {
                    $variant['packaging'] = array_slice($variantPacking[$variant['id']], 0, 1);
                }
            }
            $card['thumbnail_url'] = $product->photo_key ? '/api/v1/menu/'.$token.'/photos/'.$product->id : null;

            return $this->catalog->presentCard($card, $link->merchant_id);
        });

        return response()->json(['ai_translations' => true, 'qris_available' => app(PlatformSettings::class)->sandbox($link->tenant_id) || ((bool) DB::table('merchants')->where('id', $link->merchant_id)->value('payment_qr_key') || ((\App\Domains\Platform\IPaymu::ready() || app(Xendit::class)->ready()) && DB::table('merchants')->where('id', $link->merchant_id)->where('qris_mode', 'gateway')->exists() && (\App\Domains\Platform\IPaymu::ready() || DB::table('gateway_accounts')->where('tenant_id', $link->tenant_id)->where('status', 'LIVE')->exists()))), 'branch' => ['name' => $link->merchant_name, 'timezone' => $link->timezone], 'table' => $link->table_name,
            'tax' => app(SaleTax::class)->calculate($link->merchant_id, 0), 'tables' => DB::table('dining_tables')->where('merchant_id', $link->merchant_id)->whereNull('archived_at')->orderBy('name')->get(['id', 'name']), 'locked_table_id' => $link->table_id, 'merchant_id' => $link->merchant_id, 'categories' => $categories, 'products' => $products])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function photo(string $token, int $product)
    {
        $link = $this->resolve($token);
        $record = $this->catalog->available($link->tenant_id, $link->merchant_id)->where('products.id', $product)->firstOrFail();
        abort_if($record->photo_key === null, 404);
        $path = ProductPhotoFiles::path($link->tenant_id, $product, $record->photo_key, 'thumb');
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'product.webp', ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function resolve(string $token): object
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $token), 404);
        $link = DB::table('public_menu_links as links')->join('merchants', 'merchants.id', '=', 'links.merchant_id')
            ->leftJoin('dining_tables as tables', 'tables.id', '=', 'links.table_id')->where('links.token_hash', hash('sha256', $token))
            ->whereNull('links.deleted_at')->whereNull('links.revoked_at')->whereNull('tables.archived_at')->whereNull('merchants.archived_at')
            ->first(['links.id', 'links.table_id', 'links.merchant_id', 'merchants.tenant_id', 'merchants.name as merchant_name', 'merchants.timezone', 'tables.name as table_name']);
        abort_unless($link && $this->entitlements->catalogWritable($link->tenant_id), 404);

        return $link;
    }

    private function resource(object $link): array
    {
        return ['is_default' => ($link->default_slot ?? null) === 1, 'id' => $link->id, 'label' => $link->label, 'table_id' => $link->table_id, 'table_name' => $link->table_name ?? null,
            'revoked' => $link->revoked_at !== null, 'table_archived' => ($link->table_archived_at ?? null) !== null,
            'created_at' => $link->created_at, 'url' => $link->revoked_at ? null : url('/menu/'.Crypt::decryptString($link->token_ciphertext)),
            'qr_url' => $link->revoked_at ? null : '/api/v1/menu-links/'.$link->merchant_id.'/'.$link->id.'/qr'];
    }
}
