<?php

use App\Models\User;

test('guest cannot onboard a tenant', function () {
    $this->postJson('/api/v1/onboarding')->assertUnauthorized();
});

test('onboarding creates the first merchant and membership atomically', function () {
    $user = User::factory()->create();
    $payload = [
        'tenant_name' => 'Kopi Uji',
        'merchant_name' => 'Cabang Uji',
        'timezone' => 'Asia/Jakarta',
        'locale' => 'id',
    ];

    $this->actingAs($user)->postJson('/api/v1/onboarding', [...$payload, 'timezone' => 'invalid'])
        ->assertUnprocessable()->assertJsonValidationErrors('timezone');
    $this->assertDatabaseCount('tenants', 0);

    $data = $this->postJson('/api/v1/onboarding', $payload)->assertCreated()->json();
    $this->assertDatabaseHas('tenants', ['id' => $data['tenant_id'], 'owner_id' => $user->id]);
    $this->assertDatabaseHas('merchants', ['id' => $data['merchant_id'], 'tenant_id' => $data['tenant_id']]);
    $this->assertDatabaseHas('merchant_memberships', [
        'merchant_id' => $data['merchant_id'],
        'tenant_id' => $data['tenant_id'],
        'user_id' => $user->id,
    ]);
    $this->postJson('/api/v1/onboarding', $payload)->assertConflict();
    $this->assertDatabaseCount('tenants', 1);

    $otherUser = User::factory()->create();
    $this->actingAs($otherUser)->postJson('/api/v1/onboarding', $payload)->assertCreated();
    $this->assertDatabaseCount('tenants', 2);
});
