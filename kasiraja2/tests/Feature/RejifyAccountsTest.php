<?php

use App\Actions\Fortify\CreateNewUser;
use App\Domains\Subscription\PersonalReferral;
use App\Domains\Tenancy\CreateMerchant;
use App\Domains\Tenancy\MerchantAccess;
use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaSaasSeeder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost']);
});

test('marketing registers without a real store and owns an isolated populated demo', function () {
    $this->seed(KasirAjaSaasSeeder::class);
    $a = app(CreateNewUser::class)->create(['name' => 'Partner', 'email' => 'partner@example.test', 'password' => 'FixturePassword123!', 'password_confirmation' => 'FixturePassword123!', 'account_type' => 'marketing']);
    $b = User::factory()->create(['account_type' => 'marketing']);
    expect(DB::table('tenants')->where('owner_id', $a->id)->exists())->toBeFalse();
    expect(app(PersonalReferral::class)->ensure($a)->id)->toBe(app(PersonalReferral::class)->ensure($a)->id);
    $this->actingAs($a)->postJson('/api/v1/platform/sandbox')->assertOk();
    $first = DB::table('tenants')->where('owner_id', $a->id)->value('id');
    expect(DB::table('products')->where('tenant_id', $first)->count())->toBeGreaterThan(0);
    $this->getJson('/api/v1/platform/stores')->assertForbidden();
    $this->actingAs($b)->postJson('/api/v1/platform/sandbox')->assertOk();
    expect(DB::table('tenants')->where('owner_id', $b->id)->value('id'))->not->toBe($first);
    $this->getJson('/api/v1/referral')->assertOk()->assertJsonPath('referred', 0);
    $this->assertDatabaseCount('referral_commissions', 0);
});
test('deleting a store owner revokes access but retains store and transaction history', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $admin = User::where('is_platform_admin', true)->first();
    $admin->forceFill(['password' => bcrypt('fixture-password')])->save();
    $owner = User::where('email', 'admin@kasiraja.test')->first();
    $shop = DB::table('merchants')->join('tenants', 'tenants.id', '=', 'merchants.tenant_id')->where('tenants.owner_id', $owner->id)->value('merchants.id');
    $this->actingAs($admin)->putJson('/api/v1/platform/users/'.$owner->id, ['action' => 'delete', 'password' => 'fixture-password', 'reason' => 'fixture'])->assertOk();
    $this->assertDatabaseHas('users', ['id' => $owner->id]);
    expect($owner->fresh()->deleted_at)->not->toBeNull();
    $this->assertDatabaseHas('merchants', ['id' => $shop]);
    $this->actingAs($owner)->getJson('/api/v1/merchant-context')->assertForbidden();
});
test('a store rejects a second owner store and another administrator', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $owner = User::where('email', 'admin@kasiraja.test')->first();
    $tenant = DB::table('tenants')->where('owner_id', $owner->id)->value('id');
    try {
        app(CreateMerchant::class)->forOwner($owner, $tenant, 'Second', 'Asia/Jakarta');
        $this->fail('Second store accepted');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(409);
    }
    $merchant = DB::table('merchants')->where('tenant_id', $tenant)->value('id');
    try {
        app(MerchantAccess::class)->provision(User::factory()->create(), $merchant, 'admin');
        $this->fail('Second admin accepted');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(409);
    }
});

test('platform may edit suspend and restore a store member without promoting a second admin',function(){
 $this->seed(KasirAjaDemoSeeder::class);
 $admin=User::where('is_platform_admin',true)->first();$admin->forceFill(['password'=>bcrypt('fixture-password')])->save();
 $staff=User::where('email','staff@kasiraja.test')->first();
 $url='/api/v1/platform/users/'.$staff->id;
 $this->actingAs($admin)->putJson($url,['action'=>'edit','name'=>'Edited member','email'=>'edited@example.test','reason'=>'fixture','password'=>'wrong'])->assertUnprocessable();
 $this->putJson($url,['action'=>'edit','name'=>'Edited member','email'=>'edited@example.test','reason'=>'fixture','password'=>'fixture-password'])->assertOk();
 $this->putJson($url,['action'=>'suspend','reason'=>'fixture','password'=>'fixture-password'])->assertOk();
 $this->actingAs($staff)->getJson('/api/v1/session')->assertForbidden();
 $this->actingAs($admin)->putJson($url,['action'=>'resume','reason'=>'fixture','password'=>'fixture-password'])->assertOk();
 expect($staff->fresh()->suspended_at)->toBeNull()->and($staff->fresh()->name)->toBe('Edited member');
});
