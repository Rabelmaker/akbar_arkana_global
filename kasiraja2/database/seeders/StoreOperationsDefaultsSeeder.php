<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class StoreOperationsDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['reservations.view', 'reservations.create', 'reservations.manage', 'reservations.settings', 'kitchen.view', 'kitchen.update', 'kitchen.print', 'assets.view', 'assets.create', 'assets.update', 'assets.delete'] as $name) {
            $p = Permission::findOrCreate($name, 'web');
            foreach (DB::table('roles')->where('name', 'admin')->where('guard_name', 'web')->pluck('id') as $role) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $p->id, 'role_id' => $role]);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('customers')->whereNull('pin_hash')->whereNotNull('phone_normalized')->whereNull('archived_at')->whereNull('deleted_at')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $c) {
                if (DB::table('customers')->where('merchant_id', $c->merchant_id)->where('phone_normalized', $c->phone_normalized)->whereNull('deleted_at')->count() !== 1) {
                    continue;
                }DB::table('customers')->where('id', $c->id)->whereNull('pin_hash')->update(['pin_hash' => Hash::make('123456'), 'pin_version' => ($c->pin_version ?? 0) + 1, 'updated_at' => now()]);
            }
        });
    }
}
