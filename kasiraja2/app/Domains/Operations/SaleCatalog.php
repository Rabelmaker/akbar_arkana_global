<?php

namespace App\Domains\Operations;

use App\Domains\Catalog\CatalogProducts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleCatalog
{
    public function __construct(private CatalogProducts $catalog) {}

    public function available(int $tenant, int $merchant): Builder
    {
        return $this->catalog->query($tenant, $merchant)->where('products.is_active', true)
            ->whereNull('classification.archived_at')->whereNull('parent.archived_at')
            ->where(fn (Builder $q) => $q->whereNull('branch.is_available')->orWhere('branch.is_available', true));
    }

    public function configuration(int $tenant, array $products): array
    {
        $variants = DB::table('product_variants')->where('tenant_id', $tenant)->whereIn('product_id', $products)
            ->where('is_active', true)->orderBy('id')->get(['id', 'product_id', 'name', 'selling_price', 'cost_price', 'custom_configuration', 'photo_key'])->groupBy('product_id');
        $assignments = DB::table('product_addon_groups as assigned')
            ->join('addon_groups as groups', 'groups.id', '=', 'assigned.group_id')
            ->where('assigned.tenant_id', $tenant)->whereIn('assigned.product_id', $products)->where('groups.is_active', true)->whereNull('groups.deleted_at')
            ->orderBy('groups.id')->get(['assigned.product_id', 'groups.id', 'groups.name', 'groups.min_selections', 'groups.max_selections']);
        $options = DB::table('addon_options')->whereNull('deleted_at')->where('tenant_id', $tenant)->whereIn('group_id', $assignments->pluck('id'))
            ->where('is_active', true)->orderBy('id')->get(['id', 'group_id', 'name', 'unit', 'price_delta'])->groupBy('group_id');
        $groups = [];
        foreach ($assignments as $assignment) {
            $groups[$assignment->product_id][] = [
                'id' => $assignment->id, 'name' => $assignment->name,
                'min_selections' => (int) $assignment->min_selections, 'max_selections' => (int) $assignment->max_selections,
                'options' => $options->get($assignment->id, collect())->map(fn (object $option) => [
                    'id' => $option->id, 'name' => $option->name, 'unit' => $option->unit, 'price_minor' => CashAmounts::minor($option->price_delta),
                ])->all(),
            ];
        }

        return ['variants' => $variants, 'groups' => $groups];
    }

    private function discountProducts(int $merchant, int $product): bool
    {
        $key = 'sale_discounts_'.$merchant;
        if (! request()->attributes->has($key)) {
            $ids = [];
            foreach (app(SalePromotions::class)->active($merchant)->whereIn('rules_version', [2, 3])->where('kind', 'discounts')->get(['product_ids', 'product_scope']) as $row) {
                $ids = [...$ids, ...($row->product_scope === 'all' ? [-1] : []), ...json_decode($row->product_ids ?? '[]', true)];
            }
            request()->attributes->set($key, $ids);
        }

        return in_array(-1, request()->attributes->get($key), true) || in_array($product, request()->attributes->get($key), true);
    }

    public function topSelling(int $merchant): array
    {
        $ranking = request()->attributes->get('sale_catalog_ranking', []);
        if (isset($ranking[$merchant])) {
            return $ranking[$merchant];
        }
        $zone = DB::table('merchants')->where('id', $merchant)->value('timezone');
        $start = CarbonImmutable::now($zone)->startOfDay()->subDays(29)->utc();
        $end = CarbonImmutable::now($zone)->endOfDay()->utc();

        $ranking[$merchant] = DB::table('sales_order_lines as l')
            ->join('sales_orders as o', 'o.id', '=', 'l.order_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('product_categories as c', 'c.id', '=', 'p.category_id')->leftJoin('product_categories as parent', 'parent.id', '=', 'c.parent_id')->whereNull('c.archived_at')->whereNull('parent.archived_at')
            ->leftJoin('merchant_products as b', fn ($j) => $j->on('b.product_id', '=', 'p.id')->where('b.merchant_id', $merchant))
            ->where('o.merchant_id', $merchant)->where('o.payment_status', 'paid')->where('o.status', '!=', 'cancelled')
            ->where('o.total_minor', '>', 0)->whereBetween('o.paid_at', [$start, $end])->where('p.is_active', true)->whereNull('p.deleted_at')
            ->where(fn ($q) => $q->whereNull('b.is_available')->orWhere('b.is_available', true))
            ->groupBy('l.product_id')->orderByRaw('COUNT(DISTINCT o.id) DESC, SUM(l.quantity) DESC, l.product_id ASC')
            ->limit(5)->pluck('l.product_id')->map(fn ($id) => (int) $id)->all();
        request()->attributes->set('sale_catalog_ranking', $ranking);

        return $ranking[$merchant];
    }

    public function categories(int $tenant)
    {
        return DB::table('product_categories as c')->leftJoin('product_categories as p', 'p.id', '=', 'c.parent_id')
            ->where('c.tenant_id', $tenant)->whereNull('c.archived_at')->whereNull('p.archived_at')
            ->orderBy('c.sort_order')->orderBy('c.id')->get(['c.id', 'c.name', 'c.parent_id']);
    }

    public function filter(Builder $query, int $tenant, array $data): void
    {
        if (! empty($data['category_id'])) {
            DB::table('product_categories')->where('tenant_id', $tenant)->where('id', $data['category_id'])->whereNull('parent_id')->whereNull('archived_at')->firstOrFail();
            $query->where(fn ($q) => $q->where('products.category_id', $data['category_id'])->orWhere('classification.parent_id', $data['category_id']));
        }
        if (! empty($data['subcategory_id'])) {
            abort_unless(! empty($data['category_id']), 422, 'Pilih kategori terlebih dahulu.');
            DB::table('product_categories')->where('tenant_id', $tenant)->where('id', $data['subcategory_id'])->where('parent_id', $data['category_id'])->whereNull('archived_at')->firstOrFail();
            $query->where('products.category_id', $data['subcategory_id']);
        }
    }

    public function preview(int $merchant, int $product, int $price): array
    {
        $key = 'promotion_preview_'.$merchant;
        if (! request()->attributes->has($key)) {
            request()->attributes->set($key, app(SalePromotions::class)->active($merchant)->where('kind', 'discounts')->whereIn('rules_version', [2, 3])->orderBy('id')->get());
        }
        $best = null;
        $conditions = [];
        foreach (request()->attributes->get($key) as $promo) {
            $ids = json_decode($promo->product_ids ?? '[]', true);
            if ($promo->product_scope !== 'all' && ! in_array($product, $ids, true)) {
                continue;
            }
            if ($promo->min_purchase_minor > $price) {
                $conditions[] = ['name' => $promo->name, 'type' => $promo->type, 'value_units' => (int) $promo->value_units, 'minimum_minor' => (int) $promo->min_purchase_minor, 'maximum_minor' => $promo->max_discount_minor, 'product_scope' => $promo->product_scope, 'ends_at' => $promo->end_date];

                continue;
            }
            $quote = app(SalePromotions::class)->productQuote($promo, [['product_id' => $product, 'product_unit_minor' => $price, 'quantity' => 1]]);
            if ($quote && (! $best || $quote['discount_minor'] > $best['discount_minor'])) {
                $best = [...$quote, 'ends_at' => $promo->end_date];
            }
        }

        return ['original_price_minor' => $price, 'sale_price_minor' => $price - ($best['discount_minor'] ?? 0), 'saving_minor' => $best['discount_minor'] ?? 0, 'automatic_promotion' => $best, 'promotion_conditions' => $conditions];
    }

    public function presentCard(array $card, int $merchant): array
    {
        $card['variants'] ??= [];
        $card['has_variants'] ??= false;
        $mode = request()->attributes->get('catalog_fulfillment', request()->input('fulfillment', 'takeaway'));
        if ($card['has_variants']) {
            $card['packaging'] = [];
        }
        $card['packaging_ready'] = true;
        $card['unavailable_reason'] = null;
        try {
            if (! $card['has_variants']) {
                $option = app(FulfillmentPackaging::class)->option($merchant, $card['id'], null, $mode);
                $card['packaging'] = $option ? [$option] : [];
            }
            foreach ($card['variants'] as &$variant) {
                $option = app(FulfillmentPackaging::class)->option($merchant, $card['id'], $variant['id'], $mode);
                $variant['packaging'] = $option ? [$option] : [];
            }unset($variant);
        } catch (ValidationException $e) {
            $card['packaging_ready'] = false;
            $card['unavailable_reason'] = 'Perlu pengaturan kemasan';
            $card['packaging'] = [];
            foreach ($card['variants'] as &$variant) {
                $variant['packaging'] = [];
            }unset($variant);
        }
        $recipe = DB::table('products')->where('id', $card['id'])->value('type') === 'recipe';
        if ($recipe) {
            $components = DB::table('recipe_components as r')->join('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')->where('r.merchant_id', $merchant)->where('r.product_id', $card['id'])->whereNull('r.archived_at')->get(['i.cost_price', 'i.archived_at']);
            $missing = $components->isEmpty() || $components->contains(fn ($c) => $c->cost_price === null || $c->archived_at !== null);
            foreach (array_merge($card['packaging'] ?? [], ...array_map(fn ($v) => $v['packaging'] ?? [], $card['variants'])) as $pack) {
                if (! $pack['is_asset'] && ($pack['master_cost'] ?? null) === null) {
                    $missing = true;
                }
            }if ($missing) {
                $card['packaging_ready'] = false;
                $card['unavailable_reason'] = 'Lengkapi resep dan harga modal bahan/kemasan';
            }
        }
        $choices = $card['has_variants'] ? $card['variants'] : [['price_minor' => $card['price_minor'], 'packaging' => $card['packaging'] ?? []]];
        $best = null;
        foreach ($choices as $choice) {
            $packages = $choice['packaging'] ?? $card['packaging'] ?? [];
            if (! $packages) {
                $packages = [['price_minor' => $choice['price_minor'], 'extra_price_minor' => 0]];
            }
            foreach ($packages as $package) {
                $base = $package['price_minor'] ?? $choice['price_minor'];
                $extra = $package['extra_price_minor'] ?? 0;
                $preview = $this->preview($merchant, (int) $card['id'], (int) $base);
                $candidate = [...$preview, 'display_original_minor' => $base + $extra, 'display_sale_minor' => $preview['sale_price_minor'] + $extra];
                if (! $best || $candidate['display_sale_minor'] < $best['display_sale_minor']) {
                    $best = $candidate;
                }
            }
        }

        $clean = fn ($options) => array_map(fn ($option) => array_diff_key($option, array_flip(['master_cost', 'cost_minor', 'extra_cost_minor'])), $options);
        $card['packaging'] = $clean($card['packaging'] ?? []);
        foreach ($card['variants'] as &$v) {
            $v['packaging'] = $clean($v['packaging'] ?? []);
        }unset($v);

        return $best ? [...$card, ...$best] : $card;
    }

    public function card(object $product, int $merchant, array $configuration): array
    {
        $resource = $this->catalog->resource($product, $merchant);
        $price = CashAmounts::minor($resource['effective_selling_price']);

        $preview = $this->preview($merchant, (int) $product->id, $price);
        $card = [
            ...$preview, 'gallery_url' => '/api/v1/product-gallery/'.$merchant.'/'.$product->id,
            'id' => $product->id, 'name' => $product->name, 'sku' => $product->sku,
            'description' => $product->description, 'category_id' => $resource['category_id'],
            'subcategory_id' => $resource['subcategory_id'], 'promotion_available' => $this->discountProducts($merchant, (int) $product->id), 'tags' => array_values(array_unique(array_filter([...json_decode($product->custom_tags ?? '[]', true), $product->is_featured ? 'Unggulan' : null, $product->is_specialty ? 'Specialty' : null, in_array((int) $product->id, $this->topSelling($merchant), true) ? 'Top Selling' : null]))),
            'category_name' => $resource['category_name'], 'subcategory_name' => $resource['subcategory_name'],
            'stock_units' => $resource['stock_units'], 'has_variants' => (bool) $product->has_variants, 'price_minor' => $price, 'thumbnail_url' => $resource['thumbnail_url'],
            'variants' => ($product->has_variants ? $configuration['variants']->get($product->id, collect()) : collect())->map(fn (object $variant) => [
                'id' => $variant->id, 'name' => $variant->name,
                ...$this->preview($merchant, (int) $product->id, (! $variant->custom_configuration || $variant->selling_price === null) ? $price : CashAmounts::minor($variant->selling_price)),
                'photo_url' => $variant->photo_key ? '/api/v1/product-gallery/'.$merchant.'/'.$product->id.'/media/'.$variant->photo_key.'/large' : null,
                'price_minor' => (! $variant->custom_configuration || $variant->selling_price === null) ? $price : CashAmounts::minor($variant->selling_price),
            ])->all(),
            'groups' => $configuration['groups'][$product->id] ?? [],
        ];
        if ($product->has_variants && count($card['variants'])) {
            $best = collect($card['variants'])->sortBy('sale_price_minor')->first();
            $card = [...$card, ...$this->preview($merchant, (int) $product->id, $best['price_minor']), 'price_minor' => $best['price_minor']];
        }

        return $card;
    }
}
