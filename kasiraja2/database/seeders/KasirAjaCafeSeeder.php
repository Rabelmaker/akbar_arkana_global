<?php

namespace Database\Seeders;

use App\Domains\Catalog\ProductPhotoFiles;
use App\Domains\Catalog\ProductStock;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class KasirAjaCafeSeeder extends Seeder
{
    public function run(ProductPhotoFiles $photos): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Seeder kafe hanya untuk lokal/pengujian.');
        }
        $data = json_decode(file_get_contents(database_path('seeders/data/cafe-products.json')), true, flags: JSON_THROW_ON_ERROR);
        if (count($data['products']) !== 50) {
            throw new RuntimeException('Fixture kafe harus berisi 50 produk.');
        }
        foreach ($data['products'] as $product) {
            if (! is_file($this->image($product['code']))) {
                throw new RuntimeException('Gambar fixture belum tersedia: '.$product['code']);
            }
        }
        $this->call(KasirAjaDemoSeeder::class);
        $this->call(KasirAjaCatalogCleanupSeeder::class);
        $createdPhotos = [];
        try {
            DB::transaction(function () use ($data, $photos, &$createdPhotos): void {
                $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
                $tenant = DB::table('tenants')->where('owner_id', $owner->id)->lockForUpdate()->firstOrFail();
                if (! $owner->is_demo_account || $tenant->name !== 'KasirAja Demo') {
                    throw new RuntimeException('Seeder hanya boleh mengisi tenant KasirAja Demo.');
                }
                $branches = DB::table('merchants')->where('tenant_id', $tenant->id)->whereIn('name', ['Demo Pusat', 'Demo Cabang'])->get();
                $inventory = [];
                foreach ($branches as $branch) {
                    DB::table('merchants')->where('id', $branch->id)->lockForUpdate()->firstOrFail();
                    foreach ($data['ingredients'] as $item) {
                        $inventory[$branch->id][$item['name']] = $this->inventory($branch->id, $owner->id, $item['name'], 'ingredients', $item['unit'], $item['opening']);
                    }
                    foreach ($this->supplies() as [$name, $size, $cost, $price, $asset]) {
                        $inventory[$branch->id][$name] = $this->inventory($branch->id, $owner->id, $name, 'packaging', 'pcs', $asset ? 0 : 500,
                            ['size' => $size, 'cost_price' => $cost, 'selling_price' => $price, 'is_asset' => $asset]);
                    }
                }
                $groups = $this->addons($tenant->id, $branches->pluck('id')->all(), $inventory);
                $categories = [];
                foreach ($data['products'] as $index => $item) {
                    $root = $item['category'];
                    $category = $categories[$root] ??= $this->record('product_categories', ['tenant_id' => $tenant->id, 'parent_id' => null, 'name_key' => mb_strtolower($root)], ['name' => $root, 'code' => (string) Str::ulid(), 'sort_order' => 0]);
                    $subKey = $root.':'.$item['subcategory'];
                    $subcategory = $categories[$subKey] ??= $this->record('product_categories', ['tenant_id' => $tenant->id, 'parent_id' => $category, 'name_key' => mb_strtolower($item['subcategory'])], ['name' => $item['subcategory'], 'code' => (string) Str::ulid(), 'sort_order' => 0]);
                    $sku = $item['code'];
                    // Existing demo edits, deletions, prices and recipes are intentionally retained.
                    $existing = DB::table('products')->where('tenant_id', $tenant->id)->where('sku', $sku)->first();
                    if ($existing) {
                        if ($existing->deleted_at === null) {
                            $this->seedStock($tenant->id, $existing->id, $owner->id, $item, $branches);
                            $this->variants($tenant->id, $existing->id, $item, $branches, $inventory);
                        }

                        continue;
                    }
                    $product = DB::table('products')->insertGetId(['tenant_id' => $tenant->id, 'category_id' => $subcategory,
                        'name' => $item['name'], 'sku' => $sku, 'barcode' => '8999500'.str_pad((string) ($index + 1), 6, '0', STR_PAD_LEFT),
                        'description' => $this->description($item) ?: null, 'selling_price' => $item['selling_price'], 'cost_price' => $item['cost_price'],
                        'type' => $item['type'], 'is_active' => $item['active'], 'has_variants' => $item['variants'], 'created_at' => now(), 'updated_at' => now()]);
                    $key = (string) Str::uuid();
                    $createdPhotos[] = [$tenant->id, $product, $key];
                    $photos->store(new UploadedFile($this->image($item['code']), $item['code'].'.jpg', test: true), $tenant->id, $product, $key);
                    DB::table('products')->where('id', $product)->update(['photo_key' => $key]);
                    DB::table('product_photos')->insert(['tenant_id' => $tenant->id, 'product_id' => $product, 'photo_key' => $key]);
                    foreach ($branches as $branch) {
                        $items = $inventory[$branch->id];
                        foreach ($item['recipe'] as $name => $quantity) {
                            $this->record('recipe_components', ['merchant_id' => $branch->id, 'product_id' => $product, 'inventory_item_id' => $items[$name]], ['quantity' => $quantity]);
                        }
                        foreach ($this->packaging($item) as [$name, $included]) {
                            $this->packing('product_packaging', $branch->id, 'product_id', $product, $items[$name], $included);
                        }
                    }
                    $this->seedStock($tenant->id, $product, $owner->id, $item, $branches);
                    $this->variants($tenant->id, $product, $item, $branches, $inventory);
                    $assigned = match ($item['category']) {
                        'Kopi' => ['Kopi', 'Perlengkapan'],
                        'Non-kopi' => ['Manis', 'Perlengkapan'],
                        'Makanan' => ['Pelengkap', 'Pedas', 'Perlengkapan'],
                        'Kudapan' => ['Pelengkap', 'Perlengkapan'],
                        default => [],
                    };
                    foreach ($assigned as $group) {
                        DB::table('product_addon_groups')->insertOrIgnore(['tenant_id' => $tenant->id, 'product_id' => $product, 'group_id' => $groups[$group]]);
                    }
                }
            });
        } catch (Throwable $error) {
            foreach ($createdPhotos as [$tenant, $product, $key]) {
                $photos->remove($tenant, $product, $key);
            }
            throw $error;
        }
        $this->command?->info('50 produk kafe bergambar tersedia pada tenant demo, di Demo Pusat dan Demo Cabang. Data lama dan stok yang sudah dipakai dipertahankan.');
    }

    private function seedStock(int $tenant, int $product, int $user, array $item, Collection $branches): void
    {
        if ($item['type'] === 'recipe') {
            return;
        }
        foreach ($branches as $branch) {
            app(ProductStock::class)->sync($tenant, $branch->id, $product, $user, [0 => (int) ($item['opening_stock'] ?? 0)], true);
            DB::table('recipe_components')->where('merchant_id', $branch->id)->where('product_id', $product)->update(['archived_at' => now()]);
            DB::table('inventory_items')->where('merchant_id', $branch->id)->where('kind', 'ingredients')->where('name', 'Air mineral botol 600 ml')->where('note', 'like', 'Fixture CF50;%')->update(['archived_at' => now()]);
        }
    }

    private function variants(int $tenant, int $product, array $item, Collection $branches, array $inventory): void
    {
        if ($item['variants']) {
            foreach ([['Reguler', false, 0, true, 'Cup M'], ['Small', true, -3000, true, 'Cup S'], ['Large', true, 5000, true, 'Cup L'], ['Extra Large', true, 10000, false, 'Cup XL']] as $i => [$name, $custom, $extra, $active, $cup]) {
                if (DB::table('product_variants')->where('tenant_id', $tenant)->where('sku', $item['code'].'-V'.($i + 1))->exists()) {
                    continue;
                }
                DB::table('products')->where('id', $product)->update(['has_variants' => true]);
                $variant = $this->record('product_variants', ['tenant_id' => $tenant, 'sku' => $item['code'].'-V'.($i + 1)], ['product_id' => $product, 'name' => $name,
                    'name_key' => mb_strtolower($name), 'custom_configuration' => $custom, 'is_active' => $active,
                    'selling_price' => $custom ? (float) $item['selling_price'] + $extra : null,
                    'cost_price' => $custom ? (float) $item['cost_price'] + $extra * 0.4 : null]);
                if ($custom) {
                    foreach ($branches as $branch) {
                        $this->packing('variant_packaging', $branch->id, 'product_variant_id', $variant, $inventory[$branch->id][$cup], false);
                        $this->packing('variant_packaging', $branch->id, 'product_variant_id', $variant, $inventory[$branch->id]['Gelas kaca'], true);
                    }
                }
            }
        }
    }

    private function image(string $code): string
    {
        return database_path('seeders/assets/cafe/'.$code.'.jpg');
    }

    private function description(array $item): string
    {
        return $item['description'] ?? match ($item['profile']) {
            'grind' => 'Layanan menggiling biji milik pelanggan per 250 gram; tanpa pemakaian stok atau kemasan.',
            'complimentary' => 'Air putih gratis untuk dine-in, disajikan dengan gelas kaca pakai ulang.',
            'breakfast' => 'Satu croissant hangat dan caffe latte, dijual sebagai satu paket siap jual.',
            'cheesecake' => 'Contoh stok habis; dapat dijual kembali setelah stok cheesecake diterima.',
            default => '',
        };
    }

    private function supplies(): array
    {
        return [
            ['Cup S', 'S', 650, 1500, false], ['Cup M', 'M', 850, 2000, false], ['Cup L', 'L', 1100, 2500, false], ['Cup XL', 'XL', 1350, 3000, false],
            ['Paper bowl', 'Bowl', 1800, 3000, false], ['Food box', 'Box', 1500, 2500, false], ['Pastry box', 'Box', 1000, 2000, false],
            ['Gelas kaca', 'Gelas', null, 0, true], ['Piring keramik', 'Piring', null, 0, true],
            ['Sedotan kertas', null, 150, 500, false], ['Hand glove plastik', null, 200, 500, false], ['Set alat makan', null, 500, 1000, false],
            ['Paper bag', 'Bag', 1200, 2000, false], ['Kantong kopi', 'Bag', 800, 1500, false],
        ];
    }

    private function packaging(array $item): array
    {
        return match ($item['category']) {
            'Kopi', 'Non-kopi' => [['Cup M', $item['profile'] === 'aren'], ['Gelas kaca', true]],
            'Makanan' => [['Paper bowl', false], ['Food box', true], ['Piring keramik', true]],
            'Kudapan' => [['Pastry box', false], ['Piring keramik', true]],
            default => match ($item['profile']) {
                'breakfast' => [['Food box', false], ['Piring keramik', true]],
                'complimentary' => [['Gelas kaca', true]],
                default => [],
            },
        };
    }

    private function packing(string $table, int $merchant, string $column, int $product, int $item, bool $included): void
    {
        $asset = (bool) DB::table('inventory_items')->where('id', $item)->value('is_asset');
        $productId = $column === 'product_id' ? $product : DB::table('product_variants')->where('id', $product)->value('product_id');
        DB::table('fulfillment_packaging')->insertOrIgnore(['merchant_id' => $merchant, 'product_id' => $productId, 'variant_key' => $column === 'product_id' ? 0 : $product, 'fulfillment' => $asset ? 'dine_in' : 'takeaway', 'inventory_item_id' => $item, 'quantity' => 1, 'price_included' => $included]);
        DB::table($table)->insertOrIgnore(['merchant_id' => $merchant, $column => $product, 'inventory_item_id' => $item,
            'quantity' => '1.0000', 'use_master_price' => true, 'price_included' => $included]);
    }

    private function inventory(int $merchant, int $user, string $name, string $kind, string $unit, int $opening, array $extra = []): int
    {
        $id = DB::table('inventory_items')->where(['merchant_id' => $merchant, 'name' => $name, 'kind' => $kind])->value('id');
        if ($id !== null) {
            return (int) $id;
        }
        $units = $opening * 10000;
        $id = $this->record('inventory_items', ['merchant_id' => $merchant, 'name' => $name, 'kind' => $kind], ['cost_price' => '0', ...$extra, 'unit' => $unit, 'stock_units' => $units, 'note' => 'Fixture CF50; saldo awal contoh kafe.']);
        if ($units > 0) {
            DB::table('inventory_movements')->insert(['inventory_item_id' => $id, 'user_id' => $user, 'request_id' => substr(hash('sha256', 'cafe50:'.$merchant.':'.$id), 0, 32),
                'delta_units' => $units, 'balance_units' => $units, 'unit' => $unit, 'note' => 'Penerimaan awal sintetis kafe', 'created_at' => now('UTC')]);
        }

        return $id;
    }

    private function addons(int $tenant, array $branches, array $inventory): array
    {
        $definitions = [
            'Kopi' => [0, 2, [['Extra shot', 5000, 'porsi', ['Biji kopi arabika' => 18, 'Air filter' => 40]], ['Tambah susu oat', 7000, 'porsi', ['Susu oat' => 120]], ['Sirup vanilla', 4000, 'porsi', ['Sirup vanilla' => 15]]]],
            'Manis' => [1, 1, [['Tanpa gula tambahan', 0, 'porsi', []], ['Gula tambahan', 2000, 'porsi', ['Gula pasir' => 10]], ['Extra gula', 2000, 'porsi', ['Gula pasir' => 20]]]],
            'Pelengkap' => [0, 2, [['Telur ekstra', 6000, 'pcs', ['Telur ayam' => 1]], ['Keju ekstra', 5000, 'porsi', ['Keju cheddar' => 20]], ['Nasi ekstra', 7000, 'porsi', ['Nasi matang' => 100]]]],
            'Pedas' => [1, 1, [['Tanpa sambal tambahan', 0, 'porsi', []], ['Sambal sedang', 0, 'porsi', ['Cabai rawit' => 5]], ['Sambal ekstra', 2000, 'porsi', ['Cabai rawit' => 10]]]],
            'Perlengkapan' => [0, 3, [['Tambah alat makan', 1000, 'pcs', ['Set alat makan' => 1]], ['Tambah hand glove', 500, 'pcs', ['Hand glove plastik' => 1]], ['Tambah sedotan', 500, 'pcs', ['Sedotan kertas' => 1]], ['Tambah paper bag', 2000, 'pcs', ['Paper bag' => 1]]]],
        ];
        $groups = [];
        foreach ($definitions as $label => [$minimum, $maximum, $options]) {
            $group = $groups[$label] = $this->record('addon_groups', ['tenant_id' => $tenant, 'name_key' => mb_strtolower($label)], ['name' => $label, 'min_selections' => $minimum, 'max_selections' => $maximum, 'is_active' => true]);
            foreach ($options as [$name, $price, $unit, $components]) {
                $option = $this->record('addon_options', ['group_id' => $group, 'name_key' => mb_strtolower($name)], ['tenant_id' => $tenant, 'name' => $name, 'price_delta' => $price, 'unit' => $unit, 'is_active' => true]);
                foreach ($branches as $branch) {
                    foreach ($components as $component => $quantity) {
                        DB::table('addon_components')->insertOrIgnore(['merchant_id' => $branch, 'addon_option_id' => $option, 'inventory_item_id' => $inventory[$branch][$component], 'quantity' => $quantity]);
                    }
                }
            }
        }

        return $groups;
    }

    private function record(string $table, array $keys, array $values): int
    {
        return (int) (DB::table($table)->where($keys)->value('id') ?? DB::table($table)->insertGetId([...$keys, ...$values, 'created_at' => now(), 'updated_at' => now()]));
    }
}
