<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

test('member changes affect only the selected merchant', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $center = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $branch = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $otherRole = Role::query()->where('merchant_id', $branch)->where('name', 'staff')->firstOrFail();
    $headers = ['Origin' => 'http://localhost'];
    $url = '/api/v1/merchant-members';

    $this->actingAs($staff)->getJson($url, $headers)->assertForbidden();
    $this->actingAs(branchAdminFixture($branch))->putJson('/api/v1/merchant-context', ['merchant_id' => $branch], $headers)->assertOk();
    $this->deleteJson($url.'/'.$staff->id, [], $headers)->assertNotFound();
    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $center], $headers)->assertOk();
    $this->getJson($url, $headers)->assertOk()->assertJsonCount(2, 'members')
        ->assertJsonFragment(['id' => $admin->id, 'editable' => false])
        ->assertJsonFragment(['id' => $staff->id, 'editable' => true]);
    $this->deleteJson($url.'/'.$admin->id, [], $headers)->assertForbidden();
    $this->putJson($url.'/'.$staff->id, ['role_id' => $otherRole->id], $headers)->assertNotFound();
    $adminRole = Role::query()->where('merchant_id', $center)->where('name', 'admin')->firstOrFail();
    $this->putJson($url.'/'.$staff->id, ['role_id' => $adminRole->id], $headers)->assertForbidden();
    $role = $this->postJson('/api/v1/merchant-roles', ['name' => 'Viewer', 'permissions' => ['merchant.view']], $headers)->assertCreated()->json('id');
    $this->putJson($url.'/'.$staff->id, ['role_id' => $role], $headers)->assertNoContent();
    $this->assertDatabaseHas('model_has_roles', ['merchant_id' => $center, 'model_id' => $staff->id, 'role_id' => $role]);

    $this->actingAs($staff)->getJson('/api/v1/merchant-context', $headers)
        ->assertJsonPath('permissions', ['merchant.view']);
    $this->actingAs($admin)->deleteJson($url.'/'.$staff->id, [], $headers)->assertNoContent();
    $this->assertDatabaseMissing('model_has_roles', ['merchant_id' => $center, 'model_id' => $staff->id]);
    $this->assertDatabaseHas('users', ['id' => $staff->id]);
    $this->actingAs($staff)->getJson('/api/v1/merchant-context', $headers)->assertJsonCount(0, 'merchants');
});
