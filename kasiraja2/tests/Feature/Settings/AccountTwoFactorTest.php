<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

test('each account can opt into confirmed two factor manage recovery codes and disable it', function (bool $platform) {
    $password = 'Optional-2fa-fixture!';
    $user = User::factory()->create(['is_platform_admin' => $platform, 'password' => $password]);
    $other = User::factory()->create(['two_factor_secret' => encrypt('other-account-key')]);
    $this->actingAs($user, 'web')->withHeaders(['Origin' => 'http://localhost']);
    foreach (['/user/two-factor-secret-key', '/user/two-factor-recovery-codes'] as $path) {
        $this->getJson($path)->assertStatus(423);
    }
    $this->postJson('/user/two-factor-authentication')->assertStatus(423);
    $this->deleteJson('/user/two-factor-authentication')->assertStatus(423);
    $this->postJson('/user/confirm-password', ['password' => 'incorrect'])->assertUnprocessable();
    $this->postJson('/user/confirm-password', ['password' => $password])->assertSuccessful();
    $this->postJson('/user/two-factor-authentication')->assertSuccessful();
    $key = $this->getJson('/user/two-factor-secret-key')->assertOk()->json('secretKey');
    $this->getJson('/user/two-factor-qr-code')->assertOk()->assertJsonStructure(['svg', 'url']);
    $this->getJson('/api/v1/account/security')->assertJsonPath('enabled', false)->assertJsonPath('pending', true)->assertDontSee($key);
    $this->getJson('/api/v1/session')->assertDontSee($key)->assertJsonMissingPath('two_factor_secret')->assertJsonMissingPath('two_factor_recovery_codes');
    $this->postJson('/user/confirmed-two-factor-authentication', ['code' => 'invalid'])->assertUnprocessable();
    $this->postJson('/user/confirmed-two-factor-authentication', ['code' => (new Google2FA)->getCurrentOtp($key)])->assertSuccessful();
    $this->getJson('/api/v1/account/security')->assertJsonPath('enabled', true)->assertJsonPath('pending', false);
    $codes = $this->getJson('/user/two-factor-recovery-codes')->assertOk()->json();
    expect($codes)->toHaveCount(8);
    $this->postJson('/user/two-factor-recovery-codes')->assertSuccessful();
    $newCodes = $this->getJson('/user/two-factor-recovery-codes')->assertOk()->json();
    expect($newCodes)->not->toBe($codes);
    $this->postJson('/logout');
    auth()->forgetGuards();
    $this->postJson('/login', ['email' => $user->email, 'password' => $password])->assertJsonPath('two_factor', true);
    $this->assertGuest();
    $this->getJson('/api/v1/account/security')->assertUnauthorized();
    $this->postJson('/two-factor-challenge', ['recovery_code' => $codes[0]])->assertUnprocessable();
    $this->postJson('/two-factor-challenge', ['recovery_code' => $newCodes[0]])->assertSuccessful();
    $this->assertAuthenticatedAs($user);
    $this->postJson('/logout');
    auth()->forgetGuards();
    $this->postJson('/login', ['email' => $user->email, 'password' => $password])->assertJsonPath('two_factor', true);
    $this->postJson('/two-factor-challenge', ['recovery_code' => $newCodes[0]])->assertUnprocessable();
    $this->assertGuest();
    // Resume as the same account only to test password-gated self-management.
    $this->actingAs($user, 'web')->withSession(['auth.password_confirmed_at' => now()->subHours(4)->timestamp]);
    $this->deleteJson('/user/two-factor-authentication')->assertStatus(423);
    $this->postJson('/user/confirm-password', ['password' => $password])->assertSuccessful();
    $this->deleteJson('/user/two-factor-authentication', ['user_id' => $other->id])->assertSuccessful();
    expect($user->fresh()->two_factor_secret)->toBeNull()->and($other->fresh()->two_factor_secret)->not->toBeNull();
    $this->getJson('/api/v1/account/security')->assertJsonPath('enabled', false)->assertJsonPath('pending', false);
    $this->postJson('/logout');
    auth()->forgetGuards();
    $this->postJson('/login', ['email' => $user->email, 'password' => $password])->assertSuccessful()->assertJsonPath('two_factor', false);
    $this->assertAuthenticatedAs($user);
})->with(['ordinary account' => false, 'super administrator' => true]);

test('an admin-created store member can manage only their own optional two factor', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $shop = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $password = 'Member-2fa-fixture!';
    $role = DB::table('roles')->where('merchant_id', $shop)->where('name', 'staff')->value('id');
    $this->actingAs($owner)->withSession(['merchant_id' => $shop]);
    $memberId = $this->postJson('/api/v1/staff-accounts', ['name' => 'Nina anggota', 'email' => 'nina.member@fixture.test', 'password' => $password, 'password_confirmation' => $password, 'role_id' => $role], ['Origin' => 'http://localhost'])->assertCreated()->json('id');
    $member = User::findOrFail($memberId);
    auth()->forgetGuards();
    $this->actingAs($member, 'web')->postJson('/user/confirm-password', ['password' => $password])->assertSuccessful();
    $this->postJson('/user/two-factor-authentication', ['user_id' => $owner->id])->assertSuccessful();
    expect($member->fresh()->two_factor_secret)->not->toBeNull()->and($owner->fresh()->two_factor_secret)->toBeNull();
    $this->getJson('/api/v1/account/security')->assertJsonPath('pending', true);
    $this->deleteJson('/user/two-factor-authentication')->assertSuccessful();
    $this->getJson('/api/v1/account/security')->assertJsonPath('pending', false);
});
