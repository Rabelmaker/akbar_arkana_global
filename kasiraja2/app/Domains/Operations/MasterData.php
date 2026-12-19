<?php

namespace App\Domains\Operations;

use App\Domains\Tenancy\ActionPermissions;
use App\Domains\Tenancy\MerchantContext;
use App\Domains\Tenancy\StaffDelegation;
use App\Support\PageSize;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MasterData
{
    public const RESOURCES = [
        'tables' => 'dining_tables',
        'customers' => 'customers',
        'ingredients' => 'inventory_items',
        'packaging' => 'inventory_items',
        'recipes' => 'recipe_components',
    ];

    public function __construct(private MerchantContext $context, private StaffDelegation $access) {}

    public function index(Request $request, int $merchant, string $resource): JsonResponse
    {
        $this->authorize($request, $merchant, $resource);
        $query = $this->query($merchant, $resource);
        if ($resource === 'tables') {
            $query->whereNull('archived_at');
        }
        if (in_array($resource, ['ingredients', 'packaging'], true) && ! $request->boolean('include_archived')) {
            $query->whereNull('archived_at');
        }
        $search = $request->validate(['search' => ['nullable', 'string', 'max:150']])['search'] ?? '';
        if ($resource === 'recipes') {
            $query->join('products', 'products.id', '=', 'recipe_components.product_id')
                ->join('inventory_items', 'inventory_items.id', '=', 'recipe_components.inventory_item_id')->whereNull('products.deleted_at')
                ->select('recipe_components.*', 'products.name as product_name', 'inventory_items.name as inventory_name');
            $query->where('products.type', 'recipe')->where('products.name', 'like', '%'.$search.'%');
        } elseif ($search !== '') {
            $query->where('name', 'like', '%'.$search.'%');
        }

        $rows = $query->orderByDesc(self::RESOURCES[$resource].'.id')->paginate(PageSize::get());
        if ($resource === 'tables') {
            $links = DB::table('public_menu_links')->where('merchant_id', $merchant)->whereIn('table_id', $rows->pluck('id'))->whereNull('revoked_at')->whereNull('deleted_at')->orderBy('id')->get()->groupBy('table_id');
            $rows->through(fn ($row) => (object) [...(array) $row, ...($links->has($row->id) ? app(TableMenus::class)->resource($links[$row->id]->first()) : [])]);
        }
        if ($resource === 'packaging') {
            $assignments = DB::table('product_packaging as p')->join('products as product', 'product.id', '=', 'p.product_id')->whereNull('product.deleted_at')->where('p.merchant_id', $merchant)->whereIn('p.inventory_item_id', $rows->pluck('id'))->get(['p.inventory_item_id', 'p.product_id', 'product.name'])->groupBy('inventory_item_id');
            $rows->through(fn ($row) => (object) [...(array) $row, 'product_ids' => $assignments->get($row->id, collect())->pluck('product_id')->all(), 'products' => $assignments->get($row->id, collect())->map(fn ($product) => ['id' => $product->product_id, 'name' => $product->name])->all()]);
        }

        return response()->json($rows);
    }

    public function options(Request $request, int $merchant): JsonResponse
    {
        $active = $this->authorize($request, $merchant, 'recipes');
        $search = $request->validate(['search' => ['nullable', 'string', 'max:150']])['search'] ?? '';

        return response()->json([
            'products' => DB::table('products')->whereNull('deleted_at')->where('tenant_id', $active->tenant_id)->where('type', 'recipe')->where('is_active', true)
                ->where('name', 'like', '%'.$search.'%')->orderBy('name')->orderBy('id')->limit(30)->get(['id', 'name']),
            'inventory' => DB::table('inventory_items')->where('merchant_id', $merchant)->whereNull('archived_at')
                ->where('kind', 'ingredients')
                ->where('name', 'like', '%'.$search.'%')->orderBy('name')->orderBy('id')->limit(30)->get(['id', 'name', 'unit', 'cost_price']),
            'units' => InventoryUnits::choices(),
        ]);
    }

    public function store(Request $request, int $merchant, string $resource): JsonResponse
    {
        return $this->save($request, $merchant, $resource);
    }

    public function update(Request $request, int $merchant, string $resource, int $record): JsonResponse
    {
        return $this->save($request, $merchant, $resource, $record);
    }

    private function save(Request $request, int $merchant, string $resource, ?int $record = null): JsonResponse
    {
        $this->authorize($request, $merchant, $resource);

        return DB::transaction(function () use ($request, $merchant, $resource, $record): JsonResponse {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $active = $this->authorize($request, $merchant, $resource);
            $query = $this->query($merchant, $resource);
            if ($record !== null) {
                $existing = (clone $query)->where('id', $record)->firstOrFail();
            }

            $name = ['required', 'string', 'max:150'];
            $data = $request->validate(match ($resource) {
                'tables' => ['name' => $name, 'capacity' => ['required', 'integer', 'between:1,999']],
                'customers' => ['name' => $name, 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'], 'phone_change_reason' => ['nullable', 'string', 'max:500']],
                'ingredients', 'packaging' => ['cost_price' => ['nullable', 'decimal:0,12', 'between:0,9999999999.99'], 'name' => $name, 'unit' => ['required', 'string', Rule::in(array_unique([...array_column(InventoryUnits::choices(), 'code'), ...DB::table('inventory_units')->pluck('code')->all(), $existing->unit ?? '']))],
                    'note' => ['nullable', 'string', 'max:1000'],
                    'minimum_stock' => ['sometimes', 'numeric', 'decimal:0,4', 'between:0,9999999999.9999'],
                    ...($resource === 'packaging' ? ['selling_price' => ['sometimes', 'required', 'decimal:0,2', 'between:0,9999999999.99'], 'cost_price' => ['nullable', 'decimal:0,12', 'between:0,9999999999.99'], 'is_asset' => ['sometimes', 'boolean'], 'size' => ['nullable', 'string', 'max:40'], 'product_ids' => ['sometimes', 'array', 'max:500'],
                        'product_ids.*' => ['integer', 'distinct', Rule::exists('products', 'id')->where('tenant_id', $active->tenant_id)->whereNull('deleted_at')]] : [])],
                'recipes' => [
                    'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('tenant_id', $active->tenant_id)->where('type', 'recipe')->whereNull('deleted_at')->where('is_active', true)],
                    'inventory_item_id' => [
                        'required', 'integer', Rule::exists('inventory_items', 'id')->where('merchant_id', $merchant)->where('kind', 'ingredients')->whereNull('archived_at'),
                        Rule::unique('recipe_components', 'inventory_item_id')->where('merchant_id', $merchant)
                            ->where('product_id', (int) $request->input('product_id'))->ignore($record),
                    ],
                    'quantity' => ['required', 'numeric', 'decimal:0,4', 'between:0.0001,9999999999.9999'],
                ],
            });
            if (in_array($resource, ['ingredients', 'packaging']) && isset($data['unit'])) {
                $data['unit'] = isset($existing) && InventoryUnits::normalize($existing->unit) === InventoryUnits::normalize($data['unit']) ? $existing->unit : InventoryUnits::normalize($data['unit']);
            }
            if (in_array($resource, ['ingredients', 'packaging']) && $record) {
                abort_if(isset($data['unit']) && $data['unit'] !== $existing->unit && ((int) $existing->stock_units !== 0 || DB::table('inventory_movements')->where('inventory_item_id', $record)->exists()), 422, 'Satuan dasar terkunci setelah memiliki stok atau riwayat.');
                if (array_key_exists('cost_price', $data) && $data['cost_price'] === null) {
                    $data['stock_value'] = null;
                    $data['valuation_source'] = 'incomplete_opening';
                }
                if (array_key_exists('cost_price', $data) && $data['cost_price'] !== null) {
                    $data['stock_value'] = (string) BigDecimal::of($data['cost_price'])->multipliedBy($existing->stock_units)->dividedBy(10000, 8, RoundingMode::HalfUp);
                    $data['valuation_source'] = 'manual_recorded_cost';
                }
            }
            if ($resource === 'customers') {
                $account = $record ? DB::table('loyalty_accounts')->where('merchant_id', $merchant)->where('customer_id', $record)->lockForUpdate()->first() : null;
                $phone = CustomerPhone::normalize($data['phone'] ?? null, $account !== null);
                if ($phone) {
                    abort_if(DB::table('customers')->where('merchant_id', $merchant)->where('phone_normalized', $phone)->when($record, fn ($q) => $q->where('id', '!=', $record))->whereNull('deleted_at')->exists(), 409, 'Nomor HP sudah digunakan pelanggan lain.');
                    abort_if(DB::table('loyalty_accounts')->where('merchant_id', $merchant)->where('phone', $phone)->when($record, fn ($q) => $q->where('customer_id', '!=', $record))->exists(), 409, 'Nomor ini memiliki akun poin. Pulihkan data pelanggan lama.');
                }
                if ($account && $account->phone !== $phone) {
                    if (empty($data['phone_change_reason'])) {
                        throw ValidationException::withMessages(['phone_change_reason' => 'Catatan perubahan nomor HP wajib diisi.']);
                    }
                    DB::table('loyalty_accounts')->where('id', $account->id)->update(['phone' => $phone, 'updated_at' => now()]);
                    app(Loyalty::class)->entry($account, 0, 'phone_change', 'phone:'.bin2hex(random_bytes(16)), $data['phone_change_reason'], $request->user()->id);
                }
                $data['phone_normalized'] = $phone;
                $pinRecord = $record ? DB::table('customers')->where('id', $record)->first() : null;
                if ($phone && (! $pinRecord || ! $pinRecord->pin_hash)) {
                    $data['pin_hash'] = Hash::make('123456');
                    $data['pin_version'] = ($pinRecord->pin_version ?? 0) + 1;
                }
                unset($data['phone_change_reason']);
            }
            if (array_key_exists('minimum_stock', $data)) {
                [$whole, $fraction] = array_pad(explode('.', (string) $data['minimum_stock'], 2), 2, '');
                $data['minimum_stock_units'] = (int) $whole * 10000 + (int) str_pad($fraction, 4, '0');
                unset($data['minimum_stock']);
            }
            $products = $data['product_ids'] ?? null;
            unset($data['product_ids']);
            if ($resource === 'packaging' && $record !== null && isset($data['is_asset']) && (bool) $data['is_asset'] !== (bool) $existing->is_asset) {
                abort_if((int) $existing->stock_units !== 0 || DB::table('inventory_movements')->where('inventory_item_id', $record)->exists()
                    || DB::table('recipe_components')->where('inventory_item_id', $record)->exists()
                    || DB::table('addon_components')->where('inventory_item_id', $record)->exists()
                    || DB::table('sales_order_lines')->where('packaging_item_id', $record)->exists(), 409, 'Jenis kemasan terkunci setelah memiliki stok atau riwayat pemakaian.');
            }

            if ($record === null) {
                $record = DB::table(self::RESOURCES[$resource])->insertGetId([
                    ...$data, ...$this->scope($merchant, $resource), 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($resource === 'ingredients' && $request->filled('opening_purchase')) {
                    $receipt = clone $request;
                    $receipt->replace($request->validate(['opening_purchase' => 'required|array'])['opening_purchase']);
                    app(IngredientReceipts::class)->receive($receipt, $merchant, $record);
                }
                if ($resource === 'tables') {
                    app(TableMenus::class)->ensure($merchant, $query->where('id', $record)->firstOrFail());
                }
                if ($products !== null) {
                    $this->assignPackaging($merchant, $record, $products);
                }

                return response()->json($query->where('id', $record)->firstOrFail(), 201);
            }

            if (isset($data['unit']) && $data['unit'] !== $existing->unit) {
                abort_if(DB::table('inventory_movements')->where('inventory_item_id', $record)->exists()
                    || DB::table('recipe_components')->where('inventory_item_id', $record)->exists()
                    || DB::table('addon_components')->where('inventory_item_id', $record)->exists(), 422,
                    'Satuan terkunci setelah persediaan dipakai pada resep, add-on atau mutasi stok.');
            }

            $query->where('id', $record)->update([...$data, ...(in_array($resource, ['ingredients', 'packaging'], true) ? ['archived_at' => null] : []), 'updated_at' => now()]);
            if ($products !== null) {
                $this->assignPackaging($merchant, $record, $products);
            }

            return response()->json($query->firstOrFail());
        }, attempts: 3);
    }

    private function assignPackaging(int $merchant, int $item, array $products): void
    {
        $quantities = DB::table('product_packaging')->where('merchant_id', $merchant)->where('inventory_item_id', $item)->get()->keyBy('product_id');
        DB::table('product_packaging')->where('merchant_id', $merchant)->where('inventory_item_id', $item)->delete();
        foreach ($products as $product) {
            DB::table('product_packaging')->insert(['merchant_id' => $merchant, 'inventory_item_id' => $item, 'product_id' => $product, 'quantity' => $quantities->get($product)?->quantity ?? '1', 'selling_price' => $quantities->get($product)?->selling_price, 'cost_price' => $quantities->get($product)?->cost_price, 'use_master_price' => $quantities->get($product)?->use_master_price ?? true, 'price_included' => $quantities->get($product)?->price_included ?? true]);
        }
    }

    public function destroy(Request $request, int $merchant, string $resource, int $record)
    {
        $this->authorize($request, $merchant, $resource);
        abort_unless(in_array($resource, ['ingredients', 'packaging', 'recipes', 'customers', 'tables'], true), 404);

        return DB::transaction(function () use ($request, $merchant, $resource, $record) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $this->authorize($request, $merchant, $resource);
            $query = $this->query($merchant, $resource)->where('id', $record);
            $entry = $query->firstOrFail();
            if ($resource === 'tables') {
                abort_if(DB::table('sales_orders')->where('merchant_id', $merchant)->where('table_id', $record)->whereNotIn('status', ['completed', 'cancelled'])->exists(), 409, 'Meja masih memiliki pesanan aktif. Selesaikan atau batalkan pesanan terlebih dahulu.');
                $query->update(['archived_at' => now(), 'updated_at' => now()]);
                DB::table('public_menu_links')->where('merchant_id', $merchant)->where('table_id', $record)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);

                return response()->noContent();
            }
            if ($resource === 'customers') {
                $query->update(['deleted_at' => now(), 'archived_at' => now(), 'updated_at' => now()]);

                return response()->noContent();
            }
            if ($resource !== 'recipes') {
                abort_if((int) $entry->stock_units !== 0 || DB::table('inventory_movements')->where('inventory_item_id', $record)->exists()
                    || DB::table('recipe_components')->where('inventory_item_id', $record)->exists()
                    || DB::table('addon_components')->where('inventory_item_id', $record)->exists()
                    || DB::table('fulfillment_packaging')->where('inventory_item_id', $record)->exists()
                    || DB::table('sales_order_lines')->where('packaging_item_id', $record)->exists(), 409, 'Data masih memiliki stok, resep, atau riwayat pemakaian dan tidak dapat dihapus.');
                DB::table('product_packaging')->where('merchant_id', $merchant)->where('inventory_item_id', $record)->delete();
                DB::table('variant_packaging')->where('merchant_id', $merchant)->where('inventory_item_id', $record)->delete();
            }
            $query->delete();

            return response()->noContent();
        }, 3);
    }

    public function archive(Request $request, int $merchant, string $resource, int $record): JsonResponse
    {
        $this->authorize($request, $merchant, $resource);
        $data = $request->validate(['archived' => ['required', 'boolean']]);

        return DB::transaction(function () use ($request, $merchant, $resource, $record, $data): JsonResponse {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $this->authorize($request, $merchant, $resource);
            $query = $this->query($merchant, $resource)->where('id', $record);
            $entry = $query->firstOrFail();
            if ($data['archived'] && in_array($resource, ['ingredients', 'packaging'], true)) {
                abort_if(DB::table('recipe_components')->where('merchant_id', $merchant)
                    ->where('inventory_item_id', $record)->whereNull('archived_at')->exists(), 422,
                    'Arsipkan komponen resep yang masih aktif terlebih dahulu.');
            }
            if (! $data['archived'] && $resource === 'recipes') {
                abort_unless(DB::table('inventory_items')->where('id', $entry->inventory_item_id)
                    ->where('merchant_id', $merchant)->whereNull('archived_at')->exists(), 422,
                    'Pulihkan bahan atau kemasan sebelum memulihkan resep.');
            }
            $query->update(['archived_at' => $data['archived'] ? now() : null, 'updated_at' => now()]);

            return response()->json($query->firstOrFail());
        }, attempts: 3);
    }

    private function authorize(Request $request, int $merchant, string $resource): object
    {
        abort_unless(isset(self::RESOURCES[$resource]), 404);
        $active = $this->context->active($request);
        abort_unless($active !== null && (int) $active->id === $merchant, 404);
        $user = $request->user();
        $permission = in_array($resource, ['tables', 'customers'], true) ? 'merchant.settings.manage' : 'catalog.manage';
        abort_unless($this->access->withinMerchant($user, $merchant, fn () => ActionPermissions::allows($request, $user, $permission)), 403);

        return $active;
    }

    private function query(int $merchant, string $resource): Builder
    {
        $table = self::RESOURCES[$resource];
        $query = DB::table($table)->when($resource === 'customers', fn ($q) => $q->select(['customers.id', 'customers.merchant_id', 'customers.name', 'customers.phone', 'customers.phone_normalized', 'customers.email', 'customers.archived_at', 'customers.deleted_at', 'customers.created_at', 'customers.updated_at'])->selectSub(DB::table('loyalty_accounts')->select('balance')->whereColumn('customer_id', 'customers.id')->whereColumn('merchant_id', 'customers.merchant_id'), 'loyalty_balance'))->when($resource === 'customers', fn ($q) => request()->isMethod('get') && request()->boolean('trashed') ? $q->whereNotNull('deleted_at') : $q->whereNull('deleted_at'));
        foreach ($this->scope($merchant, $resource) as $column => $value) {
            $query->where($table.'.'.$column, $value);
        }

        return $query;
    }

    private function scope(int $merchant, string $resource): array
    {
        return in_array($resource, ['ingredients', 'packaging'], true)
            ? ['merchant_id' => $merchant, 'kind' => $resource]
            : ['merchant_id' => $merchant];
    }
}
