<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('security settings use the Vue shell and only platform admins can enroll in two factor', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('security.edit'))->assertOk()->assertViewIs('app');
    $this->getJson('/api/v1/platform/session')->assertForbidden();
    $this->postJson('/user/two-factor-authentication')->assertForbidden();

    auth()->forgetGuards();
    $admin = User::factory()->create(['is_platform_admin' => true]);
    $this->actingAs($admin, 'web')->get('/platform/security')->assertOk()->assertViewIs('app');
    $this->getJson('/api/v1/platform/session')->assertOk()
        ->assertJsonPath('can_manage_two_factor', true)
        ->assertJsonPath('two_factor', false);
});

test('security page renders without two factor when feature is disabled', function () {
    config(['fortify.features' => []]);
    $user = User::factory()->create(['is_platform_admin' => true]);
    $this->actingAs($user)->get(route('security.edit'))->assertOk()->assertViewIs('app');
    $this->getJson('/api/v1/platform/session')->assertOk()
        ->assertJsonPath('can_manage_two_factor', false)
        ->assertJsonMissingPath('two_factor')
        ->assertJsonMissingPath('required');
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
