<?php

namespace App\Domains\Catalog;

use App\Domains\Tenancy\ActionPermissions;
use App\Domains\Tenancy\MerchantContext;
use App\Domains\Tenancy\StaffDelegation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductCategories
{
    private const MANAGE = 'products.categories.manage';

    private const FIELDS = [
        'id', 'parent_id', 'menu_kind', 'code', 'name', 'name_en', 'sort_order', 'archived_at',
    ];

    public function __construct(private MerchantContext $context, private StaffDelegation $access) {}

    public function index(Request $request, int $merchant): JsonResponse
    {
        $active = $this->active($request, $merchant);
        [$canRead, $canManage] = $this->permissions($request, $merchant);
        abort_unless($canRead, 403);

        $includeArchived = $request->boolean('include_archived') && $canManage;
        $query = DB::table('product_categories')->where('tenant_id', $active->tenant_id);
        if (! $includeArchived) {
            $query->whereNull('archived_at')->where(function ($query) use ($active): void {
                $query->whereNull('parent_id')->orWhereIn('parent_id', DB::table('product_categories')
                    ->select('id')->where('tenant_id', $active->tenant_id)->whereNull('archived_at'));
            });
        }

        return response()->json([
            'categories' => $query->orderBy('name')->orderBy('id')->get(self::FIELDS),
            'can_manage' => $canManage,
        ]);
    }

    public function store(Request $request, int $merchant): JsonResponse
    {
        return $this->save($request, $merchant);
    }

    public function update(Request $request, int $merchant, int $category): JsonResponse
    {
        return $this->save($request, $merchant, $category);
    }

    public function destroy(Request $request, int $merchant, int $category)
    {
        $active = $this->active($request, $merchant);
        abort_unless($this->permissions($request, $merchant)[1], 403);

        return DB::transaction(function () use ($request, $merchant, $category, $active) {
            DB::table('tenants')->where('id', $active->tenant_id)->lockForUpdate()->firstOrFail();
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $this->active($request, $merchant);
            abort_unless($this->permissions($request, $merchant)[1], 403);
            $scope = DB::table('product_categories')->where('tenant_id', $active->tenant_id);
            (clone $scope)->where('id', $category)->firstOrFail();
            abort_if((clone $scope)->where('parent_id', $category)->exists(), 409, 'Kategori masih memiliki subkategori. Hapus atau pindahkan subkategorinya terlebih dahulu.');
            // Products reference their leaf classification through category_id.
            abort_if(DB::table('products')->where('tenant_id', $active->tenant_id)->where('category_id', $category)->exists(), 409, 'Kategori atau subkategori masih digunakan produk. Ubah kategori produk terlebih dahulu.');
            (clone $scope)->where('id', $category)->delete();

            return response()->noContent();
        }, 3);
    }

    private function save(Request $request, int $merchant, ?int $category = null): JsonResponse
    {
        $active = $this->active($request, $merchant);
        abort_unless($this->permissions($request, $merchant)[1], 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'], 'menu_kind' => ['sometimes', 'in:food,beverage,other'],
            'parent_id' => ['present', 'nullable', 'integer', 'min:1'],
            'sort_order' => ['sometimes', 'integer', 'between:0,999999'],
            'archived' => ['sometimes', 'boolean'],
        ]);
        $tenant = $active->tenant_id;

        try {
            return DB::transaction(function () use ($request, $merchant, $tenant, $category, $data): JsonResponse {
                DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
                DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
                $this->active($request, $merchant);
                abort_unless($this->permissions($request, $merchant)[1], 403);
                $scope = DB::table('product_categories')->where('tenant_id', $tenant);
                $current = $category === null ? null : (clone $scope)->where('id', $category)->firstOrFail();
                $parentId = $data['parent_id'] === null ? null : (int) $data['parent_id'];

                if ($parentId !== null) {
                    $parent = (clone $scope)->where('id', $parentId)->first();
                    if ($parent === null || $parent->parent_id !== null || $parentId === $category
                        || ($parent->archived_at !== null && ($current === null || (int) $current->parent_id !== $parentId))
                        || ($category !== null && (clone $scope)->where('parent_id', $category)->exists())) {
                        throw ValidationException::withMessages(['parent_id' => __('Pilih kategori utama dari tenant ini.')]);
                    }
                }

                $values = [
                    'menu_kind' => $parentId !== null ? $parent->menu_kind : ($data['menu_kind'] ?? $current?->menu_kind ?? 'other'), 'parent_id' => $parentId,
                    'name' => $data['name'],
                    'name_key' => Str::lower($data['name']),
                    'name_en' => array_key_exists('name_en', $data) ? $data['name_en'] : ($current && $current->name === $data['name'] ? $current->name_en : null),
                    'sort_order' => $data['sort_order'] ?? $current?->sort_order ?? 0,
                    'archived_at' => ($data['archived'] ?? false) ? ($current?->archived_at ?? now()) : null,
                    'updated_at' => now(),
                ];

                if ($category === null) {
                    $id = DB::table('product_categories')->insertGetId([
                        ...$values,
                        'tenant_id' => $tenant,
                        'code' => (string) Str::ulid(),
                        'created_at' => now(),
                    ]);
                } else {
                    $id = $category;
                    (clone $scope)->where('id', $id)->update($values);
                }

                return response()->json((clone $scope)->where('id', $id)->firstOrFail(self::FIELDS), $category === null ? 201 : 200);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->getMessage(), 'product_categories_sibling_name_unique')
                && ! str_contains($exception->getMessage(), 'product_categories.parent_scope')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => __('Nama sudah digunakan pada tingkat ini.')]);
        }
    }

    private function active(Request $request, int $merchant): object
    {
        $active = $this->context->active($request);
        abort_if($active === null || (int) $active->id !== $merchant, 404);

        return $active;
    }

    private function permissions(Request $request, int $merchant): array
    {
        $user = $request->user();
        abort_unless(DB::table('merchant_memberships')->where('merchant_id', $merchant)->where('user_id', $user->id)->exists(), 403);

        return $this->access->withinMerchant($user, $merchant, function () use ($user, $request): array {
            $allowed = ActionPermissions::allows($request, $user, self::MANAGE);
            $manage = $request->isMethod('GET') ? ($user->checkPermissionTo(self::MANAGE) || $user->checkPermissionTo('catalog.manage') || $user->checkPermissionTo('categories.create') || $user->checkPermissionTo('categories.update') || $user->checkPermissionTo('categories.delete')) : $allowed;

            return [$allowed || ($request->isMethod('GET') && ($user->checkPermissionTo('products.view') || $user->checkPermissionTo('products.create') || $user->checkPermissionTo('products.update'))) || $user->checkPermissionTo('catalog.manage') || $user->checkPermissionTo('pos.use'), $manage];
        });
    }
}
