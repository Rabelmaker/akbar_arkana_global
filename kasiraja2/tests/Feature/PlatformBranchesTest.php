<?php

use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withHeaders(['Origin' => 'http://localhost']);
    $this->seed(KasirAjaDemoSeeder::class);
    $this->platform = User::where('email', 'superadmin@kasiraja.test')->firstOrFail();
    $this->owner = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $this->staff = User::where('email', 'staff@kasiraja.test')->firstOrFail();
    $this->tenant = DB::table('tenants')->value('id');
    $this->branch = DB::table('merchant_memberships')->where('user_id', $this->staff->id)->value('merchant_id');
    $this->url = '/api/v1/platform/branches';
});

test('store management rejects guests and store administrators',function(){
 $this->getJson('/api/v1/platform/stores')->assertUnauthorized();
 $this->actingAs($this->owner)->getJson('/api/v1/platform/stores')->assertForbidden();
});
test('platform cannot create a second store for an existing owner',function(){
 $this->actingAs($this->platform)->postJson($this->url,['tenant_id'=>$this->tenant,'name'=>'Second','timezone'=>'Asia/Jakarta'])->assertConflict();
 $this->assertDatabaseCount('merchants',2);
});
test('legacy administrator invitations and reassignment are retired',function(){
 $this->actingAs($this->platform)->postJson($this->url.'/'.$this->branch.'/admin-invitations',['email'=>'fixture@example.test'])->assertStatus(410);
 $this->putJson($this->url.'/'.$this->branch.'/admins/'.$this->staff->id,['granted'=>true,'reason'=>'fixture'])->assertStatus(410);
});
test('the owner and members are visible through a paginated store profile',function(){
 $this->actingAs($this->platform)->getJson('/api/v1/platform/tenants/'.$this->tenant.'/profile')->assertOk()->assertJsonPath('tenant.owner_id',$this->owner->id);
 $this->getJson('/api/v1/platform/stores?per_page=10')->assertOk()->assertJsonPath('per_page',10)->assertJsonCount(2,'data');
 $this->getJson('/api/v1/platform/stores?per_page=11')->assertUnprocessable();
});
