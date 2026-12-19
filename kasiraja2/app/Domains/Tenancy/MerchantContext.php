<?php

namespace App\Domains\Tenancy;

use App\Domains\Platform\PlatformSettings;
use App\Domains\Subscription\TenantEntitlements;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantContext
{
    private function memberships(Request $request): Builder
    {
        $assigned = app(AccountBranch::class)->assigned($request);

        return DB::table('merchant_memberships as membership')
            ->join('merchants', 'merchants.id', '=', 'membership.merchant_id')
            ->where('membership.user_id', $request->user()->getKey())
            ->whereNull('merchants.archived_at')
            ->when(! $request->user()->is_platform_admin, fn ($query) => $query->where('merchants.id', $assigned ?? 0))
            ->select('merchants.id', 'merchants.tenant_id', 'merchants.name', 'merchants.timezone');
    }

    public function active(Request $request): ?object
    {
        $memberships = $this->memberships($request);
        $selected = $request->session()->get('merchant_id');

        return ($selected === null ? null : (clone $memberships)->where('merchants.id', $selected)->first())
            ?? $memberships->orderBy('merchants.name')->orderBy('merchants.id')->first();
    }

    public function show(Request $request): JsonResponse
    {
        $merchants = $this->memberships($request)->orderBy('merchants.name')->orderBy('merchants.id')->get();
        $active = $merchants->firstWhere('id', $request->session()->get('merchant_id')) ?? $merchants->first();
        $user = $request->user();
        $permissions = [];

        if ($active !== null) {
            $previous = getPermissionsTeamId();
            setPermissionsTeamId($active->id);
            $user->unsetRelation('roles')->unsetRelation('permissions');
            try {
                $permissions = $user->getAllPermissions()->pluck('name')->values();
            } finally {
                $user->unsetRelation('roles')->unsetRelation('permissions');
                setPermissionsTeamId($previous);
            }
        }

        return response()->json([
            'merchants' => $merchants,
            'active_merchant_id' => $active?->id,
            'permissions' => $permissions,
            'owns_active_tenant' => $active !== null && DB::table('tenants')->where('id', $active->tenant_id)->where('owner_id', $user->id)->exists(),
            'is_platform_admin' => $user->is_platform_admin, 'account_type'=>$user->account_type,
            'sandbox_maintenance' => $active && app(PlatformSettings::class)->sandbox($active->tenant_id) && (bool) $request->session()->get('sandbox_maintenance', false),
            'sandbox' => $active ? app(PlatformSettings::class)->sandbox($active->tenant_id) : false,
            'entitlements' => $active ? app(TenantEntitlements::class)->overview($active->tenant_id) : null,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['merchant_id' => ['required', 'integer', 'min:1']]);
        // Existing accounts are pinned once; later requests cannot choose another branch.
        app(AccountBranch::class)->assigned($request, (int) $data['merchant_id']);
        $merchant = $this->memberships($request)->where('merchants.id', $data['merchant_id'])->first();
        abort_if($merchant === null, 404);
        $request->session()->put('merchant_id', $merchant->id);

        return $this->show($request);
    }
}
