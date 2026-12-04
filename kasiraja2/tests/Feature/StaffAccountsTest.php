<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

function staffAccountFixture($test): array
{
    $test->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $merchant = (int) DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $test->actingAs($owner)->withSession(['merchant_id' => $merchant]);

    return compact('owner', 'merchant', 'headers');
}
test('owner creates staff with hashed password assigned role and store without an invitation', function () {
    extract(staffAccountFixture($this));
    $role = $this->postJson('/api/v1/merchant-roles', ['name' => 'Pembaca produk', 'permissions' => ['merchant.view', 'products.view']], $headers)->assertCreated()->json('id');
    $body = ['name' => 'Staf Baru', 'email' => 'new.staff@example.test', 'password' => 'Synthetic-password-592!', 'password_confirmation' => 'Synthetic-password-592!', 'role_id' => $role];
    $id = $this->postJson('/api/v1/staff-accounts', $body, $headers)->assertCreated()->assertJsonMissingPath('password')->json('id');
    expect(Hash::check($body['password'], User::find($id)->password))->toBeTrue();
    $this->assertDatabaseHas('users', ['id' => $id, 'assigned_merchant_id' => $merchant]);
    $this->assertDatabaseHas('merchant_memberships', ['user_id' => $id, 'merchant_id' => $merchant]);
    $this->assertDatabaseCount('merchant_invitations', 0);
    $this->postJson('/api/v1/staff-accounts', $body, $headers)->assertConflict();
    $this->actingAs(User::find($id))->getJson('/api/v1/catalog/'.$merchant.'/products', $headers)->assertOk();
    $this->postJson('/api/v1/catalog/'.$merchant.'/products', [], $headers)->assertForbidden();
    $this->deleteJson('/api/v1/catalog/'.$merchant.'/products/999', [], $headers)->assertForbidden();
    $this->postJson('/api/v1/staff-accounts', [...$body, 'email' => 'another@example.test'], $headers)->assertForbidden();
    $other = (int) DB::table('merchants')->where('id', '!=', $merchant)->value('id');
    $this->getJson('/api/v1/catalog/'.$other.'/products', $headers)->assertNotFound();
});
test('granular product creation does not grant deletion or other modules and delegation cannot exceed actor rights', function () {
    extract(staffAccountFixture($this));
    $role = $this->postJson('/api/v1/merchant-roles', ['name' => 'Petugas katalog', 'permissions' => ['merchant.view', 'products.view', 'products.create', 'categories.view']], $headers)->assertCreated()->json('id');
    $body = ['name' => 'Operator', 'email' => 'operator@example.test', 'password' => 'Synthetic-password-592!', 'password_confirmation' => 'Synthetic-password-592!', 'role_id' => $role];
    $id = $this->postJson('/api/v1/staff-accounts', $body, $headers)->assertCreated()->json('id');
    $this->actingAs(User::find($id))->getJson('/api/v1/catalog/'.$merchant.'/categories', $headers)->assertOk();
    $this->getJson('/api/v1/operations/'.$merchant.'/customers', $headers)->assertForbidden();
    $this->getJson('/api/v1/insights/'.$merchant.'/reports', $headers)->assertForbidden();
    $this->actingAs($owner);
    $delegator = $this->postJson('/api/v1/merchant-roles', ['name' => 'Pembuat akun terbatas', 'permissions' => ['merchant.view', 'staff.view', 'staff.create', 'roles.view']], $headers)->assertCreated()->json('id');
    $person = $this->postJson('/api/v1/staff-accounts', [...$body, 'email' => 'delegator@example.test', 'role_id' => $delegator], $headers)->assertCreated()->json('id');
    $this->actingAs(User::find($person))->postJson('/api/v1/staff-accounts', [...$body, 'email' => 'escalate@example.test'], $headers)->assertForbidden();
    $this->postJson('/api/v1/merchant-roles', ['name' => 'Escalate', 'permissions' => ['products.delete']], $headers)->assertForbidden();
});
test('staff creation rejects cross store roles invalid passwords and preserves subscription quota', function () {
    extract(staffAccountFixture($this));
    $other = (int) DB::table('merchants')->where('id', '!=', $merchant)->value('id');
    $role = DB::table('roles')->where('merchant_id', $other)->value('id');
    $body = ['name' => 'Test', 'email' => 'bad@example.test', 'password' => 'Synthetic-password-592!', 'password_confirmation' => 'Synthetic-password-592!', 'role_id' => $role];
    $this->postJson('/api/v1/staff-accounts', $body, $headers)->assertNotFound();
    $this->postJson('/api/v1/staff-accounts', [...$body, 'password_confirmation' => 'different'], $headers)->assertUnprocessable();
});

test('staff identity password and role can be edited only by an authorized manager and deletion revokes store access', function () {
    extract(staffAccountFixture($this));
    $role = $this->postJson('/api/v1/merchant-roles', ['name' => 'Baca saja', 'permissions' => ['merchant.view', 'products.view']], $headers)->assertCreated()->json('id');
    $body = ['name' => 'Awal', 'email' => 'edit.staff@example.test', 'password' => 'Synthetic-password-592!', 'password_confirmation' => 'Synthetic-password-592!', 'role_id' => $role];
    $id = $this->postJson('/api/v1/staff-accounts', $body, $headers)->assertCreated()->json('id');
    $this->putJson('/api/v1/merchant-members/'.$id, ['role_id' => $role, 'name' => 'Staf Diperbarui', 'email' => 'edited.staff@example.test', 'password' => 'New-synthetic-password-592!', 'password_confirmation' => 'New-synthetic-password-592!'], $headers)->assertNoContent();
    expect(Hash::check('New-synthetic-password-592!', User::find($id)->password))->toBeTrue();
    $this->assertDatabaseHas('users', ['id' => $id, 'name' => 'Staf Diperbarui', 'email' => 'edited.staff@example.test']);
    $this->putJson('/api/v1/merchant-members/'.$owner->id, ['role_id' => $role, 'name' => 'Tidak boleh'], $headers)->assertForbidden();
    $this->deleteJson('/api/v1/merchant-members/'.$id, [], $headers)->assertNoContent();
    $this->actingAs(User::find($id))->getJson('/api/v1/catalog/'.$merchant.'/products', $headers)->assertNotFound();
});
test('a full subscription user quota rejects direct staff creation without partial accounts', function () {
    extract(staffAccountFixture($this));
    $tenant = DB::table('merchants')->where('id', $merchant)->value('tenant_id');
    $plan = DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->value('subscription_plan_id');
    DB::table('subscription_plans')->where('id', $plan)->update(['user_limit' => 1]);
    $role = DB::table('roles')->where('merchant_id', $merchant)->where('name', 'staff')->value('id');
    $this->postJson('/api/v1/staff-accounts',['name' => 'Quota', 'email' => 'quota.staff@example.test', 'password' => 'Synthetic-password-592!', 'password_confirmation' => 'Synthetic-password-592!', 'role_id' => $role],$headers)->assertConflict()->assertJsonPath('code','tenant_user_quota_reached');
    $this->assertDatabaseMissing('users',['email' => 'quota.staff@example.test']);
});
