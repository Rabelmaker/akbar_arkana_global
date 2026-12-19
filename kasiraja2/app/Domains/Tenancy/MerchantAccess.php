<?php

namespace App\Domains\Tenancy;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class MerchantAccess
{
    public const ADMIN = 'admin';

    public const STAFF = 'staff';

    public const PERMISSIONS = [
        'merchant.view',
        'merchant.settings.manage',
        'roles.manage',
        'staff.manage',
        'catalog.manage',
        'products.categories.manage',
        'pos.use',
    ];

    public static function permissions(): array
    {
        return array_values(array_unique([...self::PERMISSIONS, ...ActionPermissions::all()]));
    }

    public function provision(User $user, int $merchantId, string $roleName): void
    {
        if ($roleName === self::ADMIN) {
            $owner = \Illuminate\Support\Facades\DB::table('merchants as m')->join('tenants as t','t.id','=','m.tenant_id')->where('m.id',$merchantId)->value('t.owner_id');
            abort_unless($user->is_platform_admin || (int) $owner === $user->id, 409, 'Toko hanya memiliki satu admin pemilik.');
        }
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($merchantId);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        try {
            foreach (self::permissions() as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            foreach ([self::ADMIN => self::permissions(), self::STAFF => ['merchant.view', 'pos.use', ...ActionPermissions::legacy('pos.use'), 'loyalty.view', 'loyalty.redeem', 'customers.create', 'categories.view']] as $name => $permissions) {
                $role = Role::firstOrCreate(['merchant_id' => $merchantId, 'name' => $name, 'guard_name' => 'web']);
                if ($role->wasRecentlyCreated) {
                    $role->syncPermissions($permissions);
                }
            }

            $user->assignRole($roleName);
        } finally {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            setPermissionsTeamId($previous);
        }
    }
}
