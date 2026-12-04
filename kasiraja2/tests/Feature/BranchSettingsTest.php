<?php

use App\Models\User;
use Database\Seeders\AdministrativeRegionSeeder;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->seed(AdministrativeRegionSeeder::class);
    $this->withHeaders(['Origin' => 'http://localhost']);
    $this->owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->branch = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $this->other = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $this->profileUrl = '/api/v1/merchant-profile/'.$this->branch;
    $this->actingAs($this->owner)->putJson('/api/v1/merchant-context', ['merchant_id' => $this->branch])->assertOk();
});

test('branch identity address contacts and complete bank account persist without losing leading zeros', function () {
    $payload = ['name' => 'Cabang Senayan', 'timezone' => 'Asia/Jakarta', 'address' => 'Jalan Sintetis 10', 'province_code' => '11', 'city_code' => '11.01', 'district_code' => '11.01.01', 'province' => 'Aceh', 'city' => 'Kabupaten Aceh Selatan', 'district' => 'Bakongan', 'postal_code' => '01234',
        'phone' => '+62 21 123456', 'whatsapp' => '+62 812 123456', 'email' => 'cabang@example.test', 'website' => 'https://example.test', 'bank_name' => 'Bank Uji', 'bank_account_number' => '001234567890', 'bank_account_name' => 'Cabang Sintetis'];
    $this->putJson($this->profileUrl, [...$payload, 'tenant_id' => 9999, 'payment_qr_key' => 'forged'])->assertOk()->assertJsonFragment($payload)->assertJsonPath('payment_qr_url', null)->assertJsonMissingPath('payment_qr_key');
    $this->getJson('/api/v1/merchant-profile')->assertOk()->assertJsonFragment($payload);
    $this->assertDatabaseHas('merchants', ['id' => $this->branch, ...$payload, 'payment_qr_key' => null]);
    $this->assertDatabaseHas('merchants', ['id' => $this->other, 'name' => 'Demo Cabang', 'bank_account_number' => null]);
    $this->putJson($this->profileUrl, [...$payload, 'bank_account_name' => null])->assertUnprocessable()->assertJsonValidationErrors('bank_account_name')->assertJsonPath('errors.bank_account_name.0', 'nama pemilik rekening wajib diisi bersama informasi rekening lainnya.');
    $this->putJson($this->profileUrl, [...$payload, 'bank_account_number' => 'javascript:123'])->assertUnprocessable()->assertJsonValidationErrors('bank_account_number');
    $this->putJson($this->profileUrl, [...$payload, 'website' => 'javascript:alert(1)'])->assertUnprocessable()->assertJsonValidationErrors('website');
    $this->putJson($this->profileUrl, [...$payload, 'bank_name' => null, 'bank_account_name' => null, 'bank_account_number' => null])->assertOk()->assertJsonPath('bank_account_number', null);
});

test('static QR upload replacement and removal are private and scoped to the assigned branch', function () {
    Storage::fake('local');
    $url = $this->profileUrl.'/payment-qr';
    $this->postJson($url, ['qr' => UploadedFile::fake()->create('unsafe.svg', 10, 'image/svg+xml')])->assertUnprocessable();
    $this->postJson($url, ['qr' => UploadedFile::fake()->image('small.png', 50, 50)])->assertUnprocessable()->assertJsonPath('errors.qr.0', 'Lebar dan tinggi gambar harus antara 128 dan 4096 piksel.');
    $this->postJson($url, ['qr' => UploadedFile::fake()->image('large.png', 256, 256)->size(3073)])->assertUnprocessable();
    $first = $this->postJson($url, ['qr' => UploadedFile::fake()->image('qr.png', 300, 300)])->assertOk()->json('payment_qr_url');
    $this->get($first)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
    $second = $this->postJson($url, ['qr' => UploadedFile::fake()->image('replacement.jpg', 400, 400)])->assertOk()->json('payment_qr_url');
    expect($second)->not->toBe($first);
    $this->get($first)->assertNotFound();
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
    $this->actingAs(User::where('email', 'staff@kasiraja.test')->firstOrFail());
    $this->get($second)->assertForbidden();
    $this->deleteJson($url)->assertForbidden();
    $this->postJson($url, ['qr' => UploadedFile::fake()->image('qr.png', 300, 300)])->assertForbidden();
    $this->actingAs(branchAdminFixture($this->other));
    $this->get($second)->assertNotFound();
    $this->deleteJson($url)->assertNotFound();
    $this->actingAs($this->owner)->deleteJson($url)->assertOk()->assertJsonPath('payment_qr_url', null);
    $this->get($second)->assertNotFound();
    expect(Storage::disk('local')->allFiles())->toHaveCount(0);
    $this->deleteJson($url)->assertOk();
    $this->app['auth']->forgetGuards();
    $this->get($second)->assertRedirect('/login');
    $this->postJson($url)->assertUnauthorized();
});

test('store logo upload replaces private media and can be read for POS receipts without settings permission', function () {
    Storage::fake('local');
    $url = $this->profileUrl.'/logo';
    $this->postJson($url, ['logo' => UploadedFile::fake()->create('unsafe.svg', 1, 'image/svg+xml')])->assertUnprocessable();
    $this->postJson($url, ['logo' => UploadedFile::fake()->image('small.png', 16, 16)])->assertUnprocessable();
    $first = $this->postJson($url, ['logo' => UploadedFile::fake()->image('logo.png', 256, 128)])->assertOk()->assertJsonMissingPath('logo_key')->json('logo_url');
    $this->get($first)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $next = $this->postJson($url, ['logo' => UploadedFile::fake()->image('replacement.png', 200, 200)])->assertOk()->json('logo_url');
    $this->get($first)->assertNotFound();
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
    $this->getJson('/api/v1/pos/'.$this->branch.'/lookups')->assertOk()->assertJsonPath('branch.logo_url', $next);
    $this->actingAs(User::where('email', 'staff@kasiraja.test')->firstOrFail());
    $this->get($next)->assertOk();
    $this->postJson($url, ['logo' => UploadedFile::fake()->image('forbidden.png')])->assertForbidden();
    $this->deleteJson($url)->assertForbidden();
    $this->actingAs($this->owner)->deleteJson('/api/v1/merchant-profile/'.$this->other.'/logo')->assertNotFound();
    $this->deleteJson($url)->assertOk()->assertJsonPath('logo_url', null);
    $this->get($next)->assertNotFound();
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});
