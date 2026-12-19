<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('demo access is scoped by merchant and platform', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->seed(KasirAjaDemoSeeder::class);

    $this->assertDatabaseCount('users', 4);
    $this->assertDatabaseCount('merchants', 2);
    $admin = User::query()->where('email', 'admin-kedua@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $platform = User::query()->where('email', 'superadmin@kasiraja.test')->firstOrFail();
    $branch = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');

    $headers = ['Origin' => 'http://localhost'];
    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $branch], $headers)
        ->assertOk()->assertJsonPath('active_merchant_id', $branch)->assertJsonFragment(['roles.manage']);
    $this->getJson('/api/v1/merchant-context', $headers)->assertJsonPath('active_merchant_id', $branch);
    $this->getJson('/api/v1/platform/session')->assertForbidden();

    $this->actingAs($staff)->putJson('/api/v1/merchant-context', ['merchant_id' => $branch], $headers)->assertNotFound();
    $this->getJson('/api/v1/merchant-context', $headers)->assertOk()
        ->assertJsonCount(1, 'merchants')->assertJsonPath('permissions', ['merchant.view', 'pos.use', 'categories.view', 'customers.create', 'orders.view', 'orders.pay', 'orders.update', 'orders.cancel', 'orders.split', 'orders.verify', 'customer_orders.view', 'customer_orders.accept', 'customer_orders.reject', 'shifts.view', 'shifts.create', 'shifts.close', 'loyalty.view', 'loyalty.redeem']);

    $this->actingAs($platform)->getJson('/api/v1/platform/session')->assertOk();
    $this->getJson('/api/v1/merchant-context', $headers)->assertOk()
        ->assertJsonCount(0, 'merchants')->assertJsonPath('is_platform_admin', true);
});

test('admins manage only custom roles of the active merchant', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $headers = ['Origin' => 'http://localhost'];
    $url = '/api/v1/merchant-roles';
    $branch = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $center = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');

    $this->postJson($url)->assertUnauthorized();
    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $branch], $headers)->assertOk();
    $this->postJson($url, ['name' => 'Kasir sore', 'permissions' => ['platform.admin']], $headers)->assertUnprocessable();
    $role = $this->postJson($url, ['name' => 'Kasir sore', 'permissions' => ['pos.use']], $headers)
        ->assertCreated()->assertJsonPath('permissions.0', 'pos.use')->json('id');
    $this->postJson($url, ['name' => 'Kasir sore', 'permissions' => []], $headers)->assertUnprocessable();
    $this->putJson($url.'/'.$role, ['name' => 'Kasir malam', 'permissions' => []], $headers)
        ->assertOk()->assertJsonPath('name', 'Kasir malam');

    $default = DB::table('roles')->where('merchant_id', $branch)->where('name', 'admin')->value('id');
    $this->deleteJson($url.'/'.$default, [], $headers)->assertForbidden();
    $this->putJson('/api/v1/merchant-context', ['merchant_id' => $center], $headers)->assertNotFound();
    $this->actingAs(branchAdminFixture($center));
    $this->deleteJson($url.'/'.$role, [], $headers)->assertNotFound();
    $this->putJson($url.'/'.$role, ['name' => 'Lain', 'permissions' => []], $headers)->assertNotFound();
    $this->actingAs($staff)->getJson($url, $headers)->assertForbidden();
    $this->postJson($url, ['name' => 'Coba', 'permissions' => []], $headers)->assertForbidden();

    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $branch], $headers)->assertOk();
    $this->deleteJson($url.'/'.$role, [], $headers)->assertNoContent();
    $this->assertDatabaseMissing('roles', ['id' => $role]);
});
