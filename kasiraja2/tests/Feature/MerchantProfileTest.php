<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('merchant profile is persisted only for the authorized active merchant', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $outsider = User::factory()->create();
    $headers = ['Origin' => 'http://localhost'];
    $foreign = $this->actingAs($outsider)->postJson('/api/v1/onboarding', [
        'tenant_name' => 'Tenant Lain',
        'merchant_name' => 'Merchant Lain',
        'timezone' => 'Asia/Jakarta',
        'locale' => 'id',
    ], $headers)->assertCreated()->json('merchant_id');

    $url = '/api/v1/merchant-profile';
    $center = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $branch = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $payload = ['name' => 'Demo Cabang Baru', 'timezone' => 'Asia/Makassar', 'address' => 'Jalan Uji 1', 'email' => 'branch@example.test'];

    $this->actingAs($staff)->getJson($url, $headers)->assertForbidden();
    $this->putJson($url.'/'.$center, $payload, $headers)->assertForbidden();
    $this->actingAs($owner)->putJson('/api/v1/merchant-context', ['merchant_id' => $foreign], $headers)->assertNotFound();
    $this->putJson('/api/v1/merchant-context', ['merchant_id' => $branch], $headers)->assertOk();
    $this->putJson($url.'/'.$foreign, $payload, $headers)->assertNotFound();
    $this->putJson($url.'/'.$center, $payload, $headers)->assertNotFound();
    $this->putJson($url.'/'.$branch, [...$payload, 'website' => 'ftp://example.test'], $headers)->assertUnprocessable();
    $this->putJson($url.'/'.$branch, [...$payload, 'tenant_id' => $foreign], $headers)->assertOk()
        ->assertJsonPath('name', $payload['name']);
    $this->getJson($url, $headers)->assertOk()->assertJsonFragment($payload);
    $this->assertDatabaseHas('merchants', ['id' => $center, 'name' => 'Demo Pusat']);
    $this->assertDatabaseHas('merchants', ['id' => $foreign, 'name' => 'Merchant Lain']);
    $this->actingAs($outsider)->getJson($url, $headers)->assertOk()
        ->assertJsonPath('name', 'Merchant Lain')->assertJsonPath('address', null);
    $this->putJson($url.'/'.$branch, $payload, $headers)->assertNotFound();
});
