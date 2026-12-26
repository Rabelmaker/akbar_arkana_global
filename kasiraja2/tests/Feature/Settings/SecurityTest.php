<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('account security status is private and optional for every authenticated account', function () {
    $this->getJson('/api/v1/account/security')->assertUnauthorized();
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('security.edit'))->assertOk()->assertViewIs('app');
    $this->getJson('/api/v1/account/security')->assertOk()->assertExactJson(['available' => true, 'enabled' => false, 'pending' => false])->assertHeader('Cache-Control', 'no-store, private');
    $this->getJson('/api/v1/platform/session')->assertForbidden();
    $this->postJson('/user/two-factor-authentication')->assertStatus(423);
});

test('account profile remains available when two factor feature is disabled', function () {
    config(['fortify.features' => []]);
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertViewIs('app');
    $this->getJson('/api/v1/account/security')->assertOk()->assertExactJson(['available' => false, 'enabled' => false, 'pending' => false]);
});

test('password can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

test('correct password must be provided to update password', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

    $response
        ->assertSessionHasErrors('current_password')
        ->assertRedirect(route('security.edit'));
});
