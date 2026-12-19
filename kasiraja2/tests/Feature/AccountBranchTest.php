<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('branch accounts cannot manage merchants or switch after their first verified assignment', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $branch = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->actingAs($owner)->withHeaders(['Origin' => 'http://localhost']);
    $this->get('/merchants')->assertRedirect('/merchant/settings');
    $this->getJson('/api/v1/tenant-merchants')->assertNotFound();
    $this->postJson('/api/v1/tenant-merchants', ['name' => 'Baru', 'timezone' => 'Asia/Jakarta'])->assertNotFound();
    $this->putJson('/api/v1/merchant-context', ['merchant_id' => $branch])->assertOk()->assertJsonCount(1, 'merchants');
    $this->putJson('/api/v1/merchant-context', ['merchant_id' => $other])->assertNotFound();
    $this->withSession(['merchant_id' => $other])->getJson('/api/v1/merchant-context')->assertOk()->assertJsonPath('active_merchant_id', $branch);
    $this->getJson('/api/v1/operations/'.$other.'/tables')->assertNotFound();
    $this->assertDatabaseHas('users', ['id' => $owner->id, 'assigned_merchant_id' => $branch]);
    $this->assertDatabaseMissing('merchant_memberships', ['user_id' => $owner->id, 'merchant_id' => $other]);
    $this->assertDatabaseCount('merchants', 2);
    $this->postJson('/api/v1/onboarding', ['tenant_name' => 'Baru', 'merchant_name' => 'Baru', 'timezone' => 'Asia/Jakarta', 'locale' => 'id'])->assertConflict();
});

test('an archived assigned branch does not silently select another legacy membership', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $branch = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->actingAs($owner)->withHeaders(['Origin' => 'http://localhost'])->withSession(['merchant_id' => $branch]);
    $this->getJson('/api/v1/merchant-context')->assertJsonPath('active_merchant_id', $branch);
    DB::table('merchants')->where('id', $branch)->update(['archived_at' => now()]);
    $this->getJson('/api/v1/merchant-context')->assertOk()->assertJsonPath('active_merchant_id', null)->assertJsonCount(0, 'merchants');
    DB::table('merchants')->where('id', $branch)->update(['archived_at' => null]);
    $this->getJson('/api/v1/merchant-context')->assertJsonPath('active_merchant_id', $branch);
});
