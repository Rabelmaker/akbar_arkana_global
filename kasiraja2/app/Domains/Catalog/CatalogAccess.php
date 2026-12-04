<?php

namespace App\Domains\Catalog;

use App\Domains\Tenancy\ActionPermissions;
use App\Domains\Tenancy\MerchantContext;
use App\Domains\Tenancy\StaffDelegation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogAccess
{
    public function __construct(private MerchantContext $context, private StaffDelegation $access) {}

    public function tenant(Request $request, int $merchant): int
    {
        $active = $this->context->active($request);
        abort_if($active === null || (int) $active->id !== $merchant, 404);
        $user = $request->user();
        $allowed = $this->access->withinMerchant($user, $merchant, fn () => ActionPermissions::allows($request, $user, 'catalog.manage'));
        abort_unless($allowed, 403);

        return $active->tenant_id;
    }

    public function lockTenant(Request $request, int $merchant, int $tenant): void
    {
        DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
        DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
        abort_unless($this->tenant($request, $merchant) === $tenant, 404);
    }

    public function mediaTenant(Request $request, int $merchant): int
    {
        $active = $this->context->active($request);
        abort_if($active === null || (int) $active->id !== $merchant, 404);
        $user = $request->user();
        abort_unless($this->access->withinMerchant($user, $merchant,
            fn () => ActionPermissions::allows($request, $user, 'catalog.manage') || $user->checkPermissionTo('pos.use')), 403);

        return $active->tenant_id;
    }
}
