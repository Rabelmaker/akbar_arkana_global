<?php

namespace App\Domains\Tenancy;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class StaffDelegation
{
    public function permissions(User $actor, int $merchant): array
    {
        $assigned = DB::table('users')->where('id', $actor->id)->value('assigned_merchant_id');
        abort_if(! $actor->is_platform_admin && $assigned !== null && (int) $assigned !== $merchant, 403);
        abort_unless(DB::table('merchant_memberships')->join('merchants', 'merchants.id', '=', 'merchant_memberships.merchant_id')->where('merchant_id', $merchant)->where('user_id', $actor->id)->whereNull('merchants.archived_at')->exists(), 403);

        return $this->withinMerchant($actor, $merchant, function () use ($actor): array {
            $names = $actor->getAllPermissions()->pluck('name')->all();
            abort_unless(ActionPermissions::allows(request(), $actor, 'staff.manage'), 403);
            foreach ($names as $name) {
                if ($name === 'pos.use') {
                    continue;
                }
                $names = [...$names, ...ActionPermissions::legacy($name)];
            }
            $names = array_values(array_unique($names));

            return $names;
        });
    }

    public function allows(Role $role, array $granted): bool
    {
        return $role->name !== MerchantAccess::ADMIN && $role->permissions->pluck('name')->diff($granted)->isEmpty();
    }

    public function withinMerchant(User $user, int $merchant, Closure $operation): mixed
    {
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($merchant);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $operation();
        } finally {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            setPermissionsTeamId($previous);
        }
    }
}
