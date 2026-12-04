<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('product photos are optimized, tenant protected, and replaced as a pair', function () {
    Storage::fake('local');
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $headers = ['Origin' => 'http://localhost', 'Accept' => 'application/json'];
    $catalog = "/api/v1/catalog/{$merchant}";
    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $merchant], $headers)->assertOk();
    $category = $this->postJson($catalog.'/categories', [
        'name' => 'Minuman', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $headers)->assertCreated()->json('id');
    $product = $this->postJson($catalog.'/products', [
        'name' => 'Kopi', 'sku' => 'KOPI', 'category_id' => $category,
        'selling_price' => '12000.25', 'type' => 'retail', 'is_active' => true,
    ], $headers)->assertCreated()->assertJsonPath('thumbnail_url', null)->json('id');
    $path = $catalog.'/products/'.$product.'/photo';

    $this->post($path, ['photo' => UploadedFile::fake()->create('photo.svg', 4, 'image/svg+xml')], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('photo');
    $this->post($path, ['photo' => UploadedFile::fake()->image('wide.png', 3201, 30)], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('photo');
    $photo = $this->post($path, ['photo' => UploadedFile::fake()->image('photo.png', 1600, 800)], $headers)->assertOk()->json();
    $disk = Storage::disk('local');
    $files = $disk->allFiles('catalog');
    expect($files)->toHaveCount(2);
    $thumb = collect($files)->first(fn (string $file) => str_ends_with($file, '-thumb.webp'));
    $large = collect($files)->first(fn (string $file) => str_ends_with($file, '-large.webp'));
    expect(getimagesizefromstring($disk->get($thumb)))->toMatchArray([240, 120]);
    expect(getimagesizefromstring($disk->get($large)))->toMatchArray([1280, 640]);
    $this->get($photo['thumbnail_url'])->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->getJson($catalog.'/products', $headers)->assertOk()
        ->assertJsonPath('products.0.thumbnail_url', $photo['thumbnail_url'])->assertJsonMissingPath('products.0.photo_key');

    $this->actingAs($staff)->get($photo['thumbnail_url'])->assertOk();
    $this->post($path, ['photo' => UploadedFile::fake()->image('photo.png')], $headers)->assertForbidden();
    $replacement = $this->actingAs($admin)->post($path, ['photo' => UploadedFile::fake()->image('new.jpg')], $headers)->assertOk()->json();
    expect($replacement['thumbnail_url'])->not->toBe($photo['thumbnail_url']);
    $disk->assertMissing($files);
    $this->get($photo['thumbnail_url'])->assertNotFound();
    $this->deleteJson($path, [], $headers)->assertOk()->assertJsonPath('photo_url', null);
    expect($disk->allFiles('catalog'))->toBe([]);
    $this->get($replacement['photo_url'])->assertNotFound();
});

test('gallery photos can be appended and promoted while the primary thumbnail follows the gallery', function () {
    Storage::fake('local');
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $merchant = DB::table('merchants')->where('name', 'Demo Cabang')->value('id');
    $headers = ['Origin' => 'http://localhost', 'Accept' => 'application/json'];
    $catalog = "/api/v1/catalog/{$merchant}";
    $this->actingAs($admin);
    $category = $this->postJson($catalog.'/categories', [
        'name' => 'Minuman', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $headers)->assertCreated()->json('id');
    $data = [
        'name' => 'Kopi', 'sku' => 'KOPI', 'category_id' => $category,
        'selling_price' => '12000.25', 'type' => 'retail', 'is_active' => true,
    ];
    $product = $this->postJson($catalog.'/products', $data, $headers)->assertCreated()->json('id');
    $other = $this->postJson($catalog.'/products', [...$data, 'sku' => 'TEH'], $headers)->assertCreated()->json('id');
    $path = $catalog.'/products/'.$product.'/photos';
    $first = $this->post($path, ['photo' => UploadedFile::fake()->image('one.png')], $headers)
        ->assertCreated()->assertJsonPath('photos.0.is_primary', true)->json('photos.0');
    $result = $this->post($path, ['photo' => UploadedFile::fake()->image('two.png')], $headers)
        ->assertCreated()->assertJsonPath('photos.1.is_primary', false)->json();
    $second = $result['photos'][1];

    $this->get($second['thumbnail_url'])->assertOk();
    $this->putJson($catalog.'/products/'.$other.'/photos/'.$second['key'].'/primary', [], $headers)->assertNotFound();
    $this->putJson($path.'/'.$second['key'].'/primary', [], $headers)->assertOk()
        ->assertJsonPath('thumbnail_url', $second['thumbnail_url'])->assertJsonPath('photos.1.is_primary', true);
    $this->getJson($catalog.'/products/'.$product, $headers)->assertOk()->assertJsonPath('thumbnail_url', $second['thumbnail_url']);
    $this->deleteJson($path.'/'.$second['key'], [], $headers)->assertOk()
        ->assertJsonPath('thumbnail_url', $first['thumbnail_url'])->assertJsonCount(1, 'photos');
    $this->get($second['thumbnail_url'])->assertNotFound();
    $this->get($first['thumbnail_url'])->assertOk();

    for ($n = 1; $n < $result['limit']; $n++) {
        $this->post($path, ['photo' => UploadedFile::fake()->image('another.png')], $headers)->assertCreated();
    }
    $this->post($path, ['photo' => UploadedFile::fake()->image('extra.png')], $headers)
        ->assertConflict()->assertJsonPath('code', 'product_photo_limit');
    expect(Storage::disk('local')->allFiles('catalog'))->toHaveCount($result['limit'] * 2);
    $this->getJson($path, $headers)->assertOk()->assertJsonCount($result['limit'], 'photos');
});
