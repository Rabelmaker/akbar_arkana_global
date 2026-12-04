<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

test('add-on groups and options can be reused and stay scoped to their tenant', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::query()->where('email', 'admin@kasiraja.test')->firstOrFail();
    $staff = User::query()->where('email', 'staff@kasiraja.test')->firstOrFail();
    $outsider = User::factory()->create();
    $merchant = DB::table('merchants')->where('name', 'Demo Pusat')->value('id');
    $headers = ['Origin' => 'http://localhost'];
    $url = "/api/v1/catalog/{$merchant}";
    $groups = $url.'/addon-groups';
    $groupPayload = [
        'name' => 'Topping', 'min_selections' => 1, 'max_selections' => 2, 'is_active' => true,
        'options' => [
            ['name' => 'Keju', 'price_delta' => '1500.25', 'is_active' => true],
            ['name' => 'Madu', 'price_delta' => '2500.00', 'is_active' => true],
        ],
    ];

    $this->actingAs($admin)->putJson('/api/v1/merchant-context', ['merchant_id' => $merchant], $headers)->assertOk();
    $this->postJson($groups, [...$groupPayload, 'min_selections' => 3], $headers)->assertUnprocessable();
    $this->postJson($groups, [...$groupPayload, 'max_selections' => 3], $headers)->assertUnprocessable();
    $group = $this->postJson($groups, $groupPayload, $headers)->assertCreated()
        ->assertJsonPath('options.0.price_delta', '1500.25')->json();
    $opts = $group['options'];
    $this->putJson($groups.'/'.$group['id'], [...$groupPayload, 'options' => [$opts[0]]], $headers)
        ->assertUnprocessable()->assertJsonValidationErrors('options');
    $this->postJson($groups, $groupPayload, $headers)->assertUnprocessable()->assertJsonValidationErrors('name');

    $category = $this->postJson($url.'/categories', [
        'name' => 'Minuman', 'parent_id' => null, 'sort_order' => 0, 'archived' => false,
    ], $headers)->assertCreated()->json('id');
    $productData = [
        'name' => 'Kopi Uji', 'sku' => 'KOPI', 'category_id' => $category,
        'selling_price' => '12000', 'type' => 'retail', 'is_active' => true,
    ];
    $first = $this->postJson($url.'/products', $productData, $headers)->assertCreated()->json('id');
    $second = $this->postJson($url.'/products', [...$productData, 'sku' => 'TEH'], $headers)->assertCreated()->json('id');
    $firstAssignment = $url.'/products/'.$first.'/addon-groups';
    $secondAssignment = $url.'/products/'.$second.'/addon-groups';

    $selection = ['group_ids' => [$group['id']]];
    $this->putJson($firstAssignment, $selection, $headers)->assertOk();
    $this->putJson($secondAssignment, $selection, $headers)->assertOk();
    $this->putJson($firstAssignment, $selection, $headers)->assertOk();
    $this->assertDatabaseCount('product_addon_groups', 2);

    $swapped = [[...$opts[0], 'name' => 'Madu'], [...$opts[1], 'name' => 'Keju']];
    $this->putJson($groups.'/'.$group['id'], [...$groupPayload, 'options' => $swapped, 'is_active' => false], $headers)
        ->assertOk()->assertJsonPath('options.0.id', $opts[0]['id'])->assertJsonPath('options.0.name', 'Madu');
    $this->getJson($secondAssignment, $headers)->assertOk()->assertJson($selection);
    $this->putJson($firstAssignment, ['group_ids' => []], $headers)->assertOk();
    $this->putJson($firstAssignment, $selection, $headers)->assertUnprocessable();

    $this->actingAs($staff)->getJson($groups, $headers)->assertForbidden();
    $foreign = $this->actingAs($outsider)->postJson('/api/v1/onboarding', [
        'tenant_name' => 'Tenant Luar', 'merchant_name' => 'Merchant Luar', 'timezone' => 'Asia/Jakarta', 'locale' => 'id',
    ], $headers)->assertCreated()->json('merchant_id');
    $foreignGroup = "/api/v1/catalog/{$foreign}/addon-groups";
    $this->getJson($foreignGroup, $headers)->assertOk()->assertJsonCount(0, 'groups');
    $this->putJson($foreignGroup.'/'.$group['id'], $groupPayload, $headers)->assertNotFound();
    $this->putJson("/api/v1/catalog/{$foreign}/products/{$first}/addon-groups", $selection, $headers)->assertNotFound();
});
