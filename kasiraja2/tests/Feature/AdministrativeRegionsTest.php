<?php

use App\Models\User;
use Database\Seeders\AdministrativeRegionSeeder;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('authenticated region lists come from the local database and follow their parents', function () {
    $this->seed(AdministrativeRegionSeeder::class);
    $this->seed(AdministrativeRegionSeeder::class);
    $this->assertDatabaseCount('administrative_regions', 7817);
    $this->getJson('/api/v1/regions')->assertUnauthorized();
    $this->actingAs(User::factory()->create());
    $this->getJson('/api/v1/regions')->assertOk()->assertJsonCount(38);
    $this->getJson('/api/v1/regions?parent_code=11.01')->assertOk()->assertJsonFragment(['code' => '11.01.01', 'name' => 'Bakongan', 'parent_code' => '11.01']);
    $this->getJson('/api/v1/regions?parent_code=99')->assertUnprocessable();
    $this->getJson('/api/v1/regions?parent_code=11.01.01')->assertUnprocessable();
});

test('branch settings reject invalid hierarchies and save database names rather than client labels', function () {
    $this->seed(AdministrativeRegionSeeder::class);
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $branch = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->actingAs($owner)->withHeaders(['Origin' => 'http://localhost']);
    $this->putJson('/api/v1/merchant-context', ['merchant_id' => $branch])->assertOk();
    $url = '/api/v1/merchant-profile/'.$branch;
    $data = ['name' => 'Demo Pusat', 'timezone' => 'Asia/Jakarta', 'province_code' => '11', 'city_code' => '11.01', 'district_code' => '11.01.01'];
    $this->putJson($url, [...$data, 'province_code' => '12'])->assertUnprocessable()->assertJsonValidationErrors('city_code')->assertJsonPath('errors.city_code.0', 'Pilihan kota atau kabupaten tidak valid atau tidak sesuai wilayah induknya.');
    $this->putJson($url, [...$data, 'district_code' => '11.02.01'])->assertUnprocessable()->assertJsonValidationErrors('district_code');
    $this->putJson($url, [...$data, 'province_code' => ['11']])->assertUnprocessable();
    $this->putJson($url, ['name' => 'Demo Pusat', 'timezone' => 'Asia/Jakarta', 'province' => 'Wilayah buatan'])->assertUnprocessable();
    $this->putJson($url, [...$data, 'province' => 'Nama palsu'])->assertOk()->assertJsonPath('province', 'Aceh')->assertJsonPath('district', 'Bakongan');
    $this->assertDatabaseHas('merchants', ['id' => $branch, 'province_code' => '11', 'district' => 'Bakongan']);
    DB::table('merchants')->where('id', $branch)->update(['province_code' => null, 'city_code' => null, 'district_code' => null, 'province' => 'Nama lama', 'city' => null, 'district' => null]);
    $this->putJson($url, ['name' => 'Demo Pusat', 'timezone' => 'Asia/Jakarta', 'province' => 'Nama lama', 'address' => 'Jalan Baru'])->assertOk()->assertJsonPath('province', 'Nama lama');
});

test('JSON profile updates return the saved account and cannot alter another user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $this->actingAs($user)->patchJson('/settings/profile', ['name' => 'Nama Baru', 'email' => 'new@example.test', 'id' => $other->id])->assertOk()->assertJsonPath('id', $user->id)->assertJsonPath('name', 'Nama Baru');
    expect($other->fresh()->name)->toBe($other->name);
});
