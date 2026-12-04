<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('invitation assigns the selected role only to the invited email and merchant', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $headers = ['Origin' => 'http://localhost'];
    $url = '/api/v1/merchant-invitations';
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $recipient = User::factory()->create();
    $merchant = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $other = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $role = DB::table('roles')->where('merchant_id', $merchant)->where('name', 'staff')->value('id');
    $otherRole = DB::table('roles')->where('merchant_id', $other)->where('name', 'staff')->value('id');

    $this->actingAs($staff)->postJson($url, ['email' => $recipient->email, 'role_id' => $otherRole], $headers)->assertForbidden();
    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $merchant], $headers)->assertOk();
    $this->postJson($url, ['email' => $recipient->email, 'role_id' => $otherRole], $headers)->assertNotFound();
    $payload = ['email' => $recipient->email, 'role_id' => $role];
    $original = $this->postJson($url, $payload, $headers)->assertCreated()->json('path');
    $replacement = $this->postJson($url, $payload, $headers)->assertCreated()->json('path');
    $token = substr($replacement, strlen('/invite#'));

    $this->assertDatabaseHas('merchant_invitations', ['token_hash' => hash('sha256', $token)]);
    $this->actingAs($staff)->postJson($url.'/accept', ['token' => $token], $headers)->assertNotFound();
    $this->actingAs($recipient)->postJson($url.'/accept', ['token' => substr($original, strlen('/invite#'))], $headers)->assertGone();
    $this->postJson($url.'/accept', ['token' => $token], $headers)->assertOk()->assertJsonPath('merchant_id', $merchant);
    $this->postJson($url.'/accept', ['token' => $token], $headers)->assertGone();
    $this->getJson('/api/v1/merchant-context', $headers)->assertOk()
        ->assertJsonCount(1, 'merchants')->assertJsonPath('active_merchant_id', $merchant)
        ->assertJsonPath('permissions', ['merchant.view', 'pos.use', 'categories.view', 'customers.create', 'orders.view', 'orders.pay', 'orders.update', 'orders.cancel', 'orders.split', 'orders.verify', 'customer_orders.view', 'customer_orders.accept', 'customer_orders.reject', 'shifts.view', 'shifts.create', 'shifts.close', 'loyalty.view', 'loyalty.redeem']);
});
