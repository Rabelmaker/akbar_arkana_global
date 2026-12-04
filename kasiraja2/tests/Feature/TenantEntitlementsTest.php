<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('staff quota counts unique tenant users and is checked again on acceptance', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $recipient = User::factory()->create();
    $role = DB::table('roles')->join('merchants', 'merchants.id', '=', 'roles.merchant_id')
        ->where('merchants.name', 'Demo Cabang')->where('roles.name', 'staff')->value('roles.id');
    $headers = ['Origin' => 'http://localhost'];
    $url = '/api/v1/merchant-invitations';

    $this->actingAs($admin)->getJson($url, $headers)->assertOk()
        ->assertJsonPath('quota.status', 'trial')->assertJsonPath('quota.used', 2);
    $path = $this->postJson($url, ['email' => $recipient->email, 'role_id' => $role], $headers)->assertCreated()->json('path');

    DB::table('subscription_plans')->where('is_default', true)->update(['user_limit' => 2]);
    $this->postJson($url, ['email' => $recipient->email, 'role_id' => $role], $headers)
        ->assertConflict()->assertJsonPath('code', 'tenant_user_quota_reached');
    $this->actingAs($recipient)->postJson($url.'/accept', ['token' => substr($path, 8)], $headers)
        ->assertConflict()->assertJsonPath('code', 'tenant_user_quota_reached');

    $existing = $this->actingAs($admin)->postJson($url, ['email' => $staff->email, 'role_id' => $role], $headers)
        ->assertCreated()->json('path');
    $this->actingAs($staff)->postJson($url.'/accept', ['token' => substr($existing, 8)], $headers)->assertConflict();

    DB::table('tenant_subscriptions')->update(['ends_at' => now()->subMinute()]);
    $this->actingAs($admin)->getJson($url, $headers)->assertOk()
        ->assertJsonPath('quota.used', 2)->assertJsonPath('quota.enabled', false);
    $this->postJson($url, ['email' => $recipient->email, 'role_id' => $role], $headers)
        ->assertForbidden()->assertJsonPath('code', 'staff_invitation_unavailable');
    $this->getJson('/api/v1/merchant-members', $headers)->assertOk();
});
