<?php

namespace App\Domains\Operations;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalePricing
{
    public function __construct(private SaleCatalog $catalog) {}

    public function prepare(int $tenant, int $merchant, array $items, bool $requirePackaging = true, bool $automaticPackaging = false, string $fulfillment = 'takeaway'): array
    {
        $ids = array_column($items, 'product_id');
        $products = $this->catalog->available($tenant, $merchant)->whereIn('products.id', $ids)->get()->keyBy('id');
        $configuration = $this->catalog->configuration($tenant, $ids);
        $variantPackaging = app(PackagingOptions::class)->forVariants($merchant, array_filter(array_column($items, 'variant_id')));
        $addonComponents = DB::table('addon_components as c')->join('inventory_items as i', 'i.id', '=', 'c.inventory_item_id')->where('c.merchant_id', $merchant)->where('i.merchant_id', $merchant)->whereIn('c.addon_option_id', array_unique(array_merge(...array_map(fn ($item) => $item['addon_ids'] ?? [], $items))))->get(['c.*', 'i.is_asset', 'i.archived_at'])->groupBy('addon_option_id');
        $packagingOptions = app(PackagingOptions::class)->forProducts($merchant, $ids);
        $configuredPackaging = DB::table('product_packaging')->where('merchant_id', $merchant)->whereIn('product_id', $ids)->pluck('product_id')->all();
        $recipes = DB::table('recipe_components')->join('inventory_items as ingredient', 'ingredient.id', '=', 'recipe_components.inventory_item_id')->where('recipe_components.merchant_id', $merchant)->whereIn('recipe_components.product_id', $ids)
            ->where('ingredient.kind', 'ingredients')->whereNull('recipe_components.archived_at')->get(['recipe_components.*'])->groupBy('product_id');
        $own = DB::table('product_stock_items as s')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')->where('s.merchant_id', $merchant)->whereIn('s.product_id', $ids)->get(['s.product_id', 's.variant_key', 'i.id', 'i.stock_units'])->keyBy(fn ($row) => $row->product_id.':'.$row->variant_key);
        $lines = [];
        $stock = [];
        $total = 0;
        foreach ($items as $index => $item) {
            $product = $products->get($item['product_id']);
            if ($product === null) {
                throw ValidationException::withMessages(['items.'.$index => 'Produk sudah tidak tersedia di toko ini.']);
            }
            $card = $this->catalog->card($product, $merchant, $configuration);
            if ($product->has_variants && ! isset($item['variant_id'])) {
                throw ValidationException::withMessages(['items.'.$index => 'Pilih varian aktif untuk produk ini.']);
            }
            $variant = null;
            $price = $card['price_minor'];
            if (isset($item['variant_id'])) {
                $variant = collect($card['variants'])->firstWhere('id', $item['variant_id']);
                if ($variant === null) {
                    throw ValidationException::withMessages(['items.'.$index => 'Pilih varian aktif dari produk ini.']);
                }
                $price = $variant['price_minor'];
            }
            $basePrice = $price;
            $selected = $item['addon_ids'] ?? [];
            $addons = [];
            foreach ($card['groups'] as $group) {
                $choices = array_values(array_filter($group['options'], fn (array $option) => in_array($option['id'], $selected, true)));
                if (count($choices) < $group['min_selections'] || count($choices) > $group['max_selections']) {
                    throw ValidationException::withMessages(['items.'.$index => 'Jumlah pilihan add-on '.$group['name'].' tidak sesuai.']);
                }
                foreach ($choices as $option) {
                    $price += $option['price_minor'];
                    $addons[] = [...$option, 'group_name' => $group['name']];
                }
            }
            if (count($addons) !== count($selected)) {
                throw ValidationException::withMessages(['items.'.$index => 'Add-on sudah tidak tersedia untuk produk ini.']);
            }
            $components = $product->type === 'recipe' ? $recipes->get($product->id, collect()) : collect();
            if ($product->type !== 'recipe') {
                $itemStock = $own->get($product->id.':'.($item['variant_id'] ?? 0));
                if (! $itemStock) {
                    throw ValidationException::withMessages(['items.'.$index => 'Tambahkan stok untuk '.$product->name.' terlebih dahulu.']);
                }
                $stock[$itemStock->id] = ($stock[$itemStock->id] ?? 0) + $item['quantity'] * 10000;
            }
            $packaging = app(FulfillmentPackaging::class)->option($merchant, (int) $product->id, $item['variant_id'] ?? null, $fulfillment);
            $price = ($packaging['price_minor'] ?? $basePrice) + ($packaging['extra_price_minor'] ?? 0) + ($price - $basePrice);
            foreach ($selected as $addon) {
                foreach ($addonComponents->get($addon, collect()) as $component) {
                    if ($component->archived_at !== null) {
                        throw ValidationException::withMessages(['items' => 'Persediaan add-on sudah tidak aktif.']);
                    }
                    if ($component->is_asset) {
                        continue;
                    }
                    [$whole, $fraction] = array_pad(explode('.', (string) $component->quantity, 2), 2, '');
                    $units = (int) $whole * 10000 + (int) str_pad($fraction, 4, '0');
                    $stock[$component->inventory_item_id] = ($stock[$component->inventory_item_id] ?? 0) + $units * $item['quantity'];
                }
            }
            if ($packaging && ! $packaging['is_asset']) {
                [$whole, $fraction] = array_pad(explode('.', (string) $packaging['quantity'], 2), 2, '');
                $units = (int) $whole * 10000 + (int) str_pad($fraction, 4, '0');
                $stock[$packaging['id']] = ($stock[$packaging['id']] ?? 0) + $units * $item['quantity'];
            }
            if ($product->type === 'recipe' && $components->isEmpty()) {
                throw ValidationException::withMessages(['items.'.$index => 'Lengkapi resep untuk '.$product->name.' terlebih dahulu.']);
            }
            foreach ($components as $component) {
                [$whole, $fraction] = array_pad(explode('.', (string) $component->quantity, 2), 2, '');
                $units = (int) $whole * 10000 + (int) str_pad($fraction, 4, '0');
                $stock[$component->inventory_item_id] = ($stock[$component->inventory_item_id] ?? 0) + $units * $item['quantity'];
            }
            $variantCost = isset($item['variant_id']) ? $configuration['variants']->get($product->id, collect())->firstWhere('id', $item['variant_id'])?->cost_price : null;
            $variantRecord = isset($item['variant_id']) ? $configuration['variants']->get($product->id, collect())->firstWhere('id', $item['variant_id']) : null;
            $cost = ($variantRecord?->custom_configuration ? $variantCost : null) ?? $product->cost_price;
            $costMinor = $packaging['cost_minor'] ?? ($cost === null ? null : CashAmounts::minor($cost));
            if (($packaging['use_master_price'] ?? false) && ! ($packaging['price_included'] ?? true) && $packaging['extra_cost_minor'] === null) {
                $costMinor = null;
            }
            if ($costMinor !== null) {
                $costMinor += $packaging['extra_cost_minor'] ?? 0;
            }
            $costDetails = [];
            if ($product->type === 'recipe') {
                $costMinor = 0;
                $costComponents = $components->all();
                foreach ($selected as $addon) {
                    foreach ($addonComponents->get($addon, collect()) as $component) {
                        $costComponents[] = $component;
                    }
                }
                foreach ($costComponents as $component) {
                    $inventory = DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $component->inventory_item_id)->whereNull('archived_at')->first();
                    if ($inventory && $inventory->is_asset) {
                        continue;
                    }
                    if (! $inventory || $inventory->cost_price === null) {
                        throw ValidationException::withMessages(['cost' => 'Lengkapi harga modal bahan untuk '.$product->name.'.']);
                    }
                    if ($inventory->is_asset) {
                        continue;
                    }
                    $amount = app(FulfillmentPackaging::class)->amount($inventory->cost_price, $component->quantity);
                    $costMinor += $amount;
                    $costDetails[] = ['inventory_item_id' => $inventory->id, 'name' => $inventory->name, 'quantity' => $component->quantity, 'unit' => $inventory->unit, 'unit_cost' => $inventory->cost_price, 'cost_minor' => $amount];
                }
            }
            if ($product->type !== 'recipe') {
                foreach ($selected as $addon) {
                    foreach ($addonComponents->get($addon, collect()) as $component) {
                        if ($component->is_asset) {
                            continue;
                        }
                        $inventory = DB::table('inventory_items')->where('merchant_id', $merchant)->where('id', $component->inventory_item_id)->first();
                        if (! $inventory || $inventory->cost_price === null) {
                            $costMinor = null;

                            continue;
                        }
                        $amount = app(FulfillmentPackaging::class)->amount($inventory->cost_price, $component->quantity);
                        if ($costMinor !== null) {
                            $costMinor += $amount;
                        }
                        $costDetails[] = ['inventory_item_id' => $inventory->id, 'name' => $inventory->name, 'quantity' => $component->quantity, 'unit_cost' => $inventory->cost_price, 'cost_minor' => $amount];
                    }
                }
            }
            if ($packaging && ! $packaging['is_asset']) {
                if ($packaging['master_cost'] === null) {
                    if ($product->type === 'recipe') {
                        throw ValidationException::withMessages(['cost' => 'Lengkapi harga modal kemasan untuk '.$product->name.'.']);
                    }
                    $costMinor = null;
                } elseif ($costMinor !== null) {
                    $packingCost = app(FulfillmentPackaging::class)->amount($packaging['master_cost'], $packaging['quantity']);
                    $costMinor += $packingCost;
                    $costDetails[] = ['inventory_item_id' => $packaging['id'], 'name' => $packaging['name'], 'quantity' => $packaging['quantity'], 'unit_cost' => $packaging['master_cost'], 'cost_minor' => $packingCost];
                }
            }
            if ($costMinor > CashAmounts::MAX_MINOR) {
                throw ValidationException::withMessages(['items' => 'Harga pokok melebihi batas nominal.']);
            }
            $lineTotal = $price * $item['quantity'];
            $total += $lineTotal;
            $lines[] = [
                'variant_id' => $item['variant_id'] ?? null, 'product_id' => $product->id, 'product_name' => $product->name,
                'sku' => $product->sku, 'variant_name' => $variant['name'] ?? null,
                'packaging_item_id' => $packaging['id'] ?? null, 'packaging_name' => $packaging['name'] ?? null, 'packaging_is_asset' => $packaging['is_asset'] ?? false,
                'cost_snapshot' => $costMinor === null ? null : json_encode(['source' => $product->type === 'recipe' ? 'recipe' : 'standard', 'components' => $costDetails, 'unit_cost_minor' => $costMinor]),
                'product_unit_minor' => $packaging['price_minor'] ?? $basePrice, 'unit_cost_minor' => $costMinor, 'quantity' => $item['quantity'], 'unit_minor' => $price, 'total_minor' => $lineTotal,
                'addons' => json_encode($addons, JSON_THROW_ON_ERROR),
            ];
        }
        foreach ($own as $balance) {
            if (($stock[$balance->id] ?? 0) > (int) $balance->stock_units) {
                throw ValidationException::withMessages(['items' => 'Stok produk atau varian tidak mencukupi.']);
            }
        }
        if ($total > CashAmounts::MAX_MINOR) {
            throw ValidationException::withMessages(['items' => 'Total pesanan melebihi batas nominal.']);
        }
        ksort($stock);

        return ['lines' => $lines, 'stock' => $stock, 'total' => $total];
    }
}
