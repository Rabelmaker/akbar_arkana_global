<?php

use App\Domains\Tenancy\ActionPermissions;
use App\Domains\Tenancy\MerchantAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        foreach (MerchantAccess::permissions() as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $ids = DB::table('permissions')->where('guard_name', 'web')->pluck('id', 'name');
        foreach (DB::table('role_has_permissions')->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')->get(['role_id', 'name']) as $row) {
            foreach (ActionPermissions::legacy($row->name) as $name) {
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $row->role_id, 'permission_id' => $ids[$name]]);
            }
        }
        foreach (DB::table('roles')->where('name', 'admin')->whereNotNull('merchant_id')->get() as $role) {
            foreach (MerchantAccess::permissions() as $name) {
                DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $role->id, 'permission_id' => $ids[$name]]);
            }
        }
        foreach (DB::table('model_has_permissions')->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')->get() as $row) {
            foreach (ActionPermissions::legacy($row->name) as $name) {
                DB::table('model_has_permissions')->insertOrIgnore(['model_type' => $row->model_type, 'model_id' => $row->model_id, 'merchant_id' => $row->merchant_id, 'permission_id' => $ids[$name]]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    { /* Keep granted permissions to avoid removing store access. */
    }
};
