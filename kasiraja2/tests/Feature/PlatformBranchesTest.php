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

test('platform branch management refuses branch accounts and guests', function () {
    $this->getJson($this->url)->assertUnauthorized();
    $this->actingAs($this->owner);
    $this->getJson($this->url)->assertForbidden();
    $this->postJson($this->url)->assertForbidden();
    $this->putJson($this->url.'/'.$this->branch)->assertForbidden();
    foreach (['admins', 'history'] as $path) {
        $this->getJson($this->url.'/'.$this->branch.'/'.$path)->assertForbidden();
    }
    $this->postJson($this->url.'/'.$this->branch.'/archive')->assertForbidden();
    $this->putJson($this->url.'/'.$this->branch.'/admins/'.$this->staff->id)->assertForbidden();
    $this->postJson($this->url.'/'.$this->branch.'/admin-invitations')->assertForbidden();
    $this->postJson($this->url.'/'.$this->branch.'/admin-invitations/1/revoke')->assertForbidden();
    $this->get('/platform/branches')->assertForbidden();
});

test('platform creates and updates branches within quota preserving tenant and owner membership', function () {
    $this->actingAs($this->platform);
    $data = ['tenant_id' => $this->tenant, 'name' => 'Cabang QA', 'timezone' => 'Asia/Jakarta'];
    $id = $this->postJson($this->url, $data)->assertCreated()->json('id');
    $this->assertDatabaseHas('merchant_memberships', ['merchant_id' => $id, 'tenant_id' => $this->tenant, 'user_id' => $this->owner->id]);
    $this->postJson($this->url, [...$data, 'name' => 'Cabang keempat'])->assertConflict();
    $this->putJson($this->url.'/'.$id, ['name' => 'Cabang Baru', 'timezone' => 'Asia/Makassar', 'reason' => 'Koreksi profil'])->assertOk();
    $this->putJson($this->url.'/'.$id, [...$data, 'tenant_id' => 99999, 'reason' => 'Pindahkan'])->assertUnprocessable();
    $this->getJson($this->url.'?search=Cabang%20Baru')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson($this->url.'/'.$id.'/history')->assertOk()->assertJsonCount(2, 'data');
});

test('archive blocks branch context and public menu but keeps data and prevents deleting the last active branch', function () {
    $this->actingAs($this->platform);
    $token = str_repeat('a', 64);
    DB::table('public_menu_links')->insert(['merchant_id' => $this->branch, 'label' => 'QR QA', 'token_hash' => hash('sha256', $token), 'token_ciphertext' => encrypt($token), 'created_at' => now()]);
    $this->getJson('/api/v1/menu/'.$token)->assertOk();
    $this->postJson($this->url.'/'.$this->branch.'/archive', ['archived' => true, 'reason' => 'Tutup sementara'])->assertOk();
    $this->actingAs($this->owner)->putJson('/api/v1/merchant-context', ['merchant_id' => $this->branch])->assertNotFound();
    $this->getJson('/api/v1/menu/'.$token)->assertNotFound();
    $this->assertDatabaseHas('merchant_memberships', ['merchant_id' => $this->branch, 'user_id' => $this->owner->id]);
    $this->actingAs($this->platform);
    $other = DB::table('merchants')->where('id', '!=', $this->branch)->value('id');
    $this->postJson($this->url.'/'.$other.'/archive', ['archived' => true, 'reason' => 'Terakhir'])->assertConflict();
    $this->postJson($this->url.'/'.$this->branch.'/archive', ['archived' => false, 'reason' => 'Buka kembali'])->assertOk();
    $this->actingAs($this->owner)->putJson('/api/v1/merchant-context', ['merchant_id' => $this->branch])->assertOk();
    $this->getJson('/api/v1/menu/'.$token)->assertOk();
});

test('admin assignments are scoped to branch and owner access remains protected', function () {
    $this->actingAs($this->platform);
    $path = $this->url.'/'.$this->branch.'/admins/';
    $data = ['granted' => true, 'reason' => 'Penanggung jawab baru'];
    $this->putJson($path.$this->staff->id, $data)->assertOk();
    $this->getJson($this->url.'/'.$this->branch.'/admins')->assertOk()->assertJsonFragment(['id' => $this->staff->id, 'is_admin' => true]);
    $this->putJson($path.$this->owner->id, ['granted' => false, 'reason' => 'Cabut'])->assertForbidden();
    $alien = User::factory()->create();
    $this->putJson($path.$alien->id, $data)->assertNotFound();
    $this->putJson($path.$this->staff->id, ['granted' => false, 'reason' => 'Kembali sebagai staf'])->assertOk();
    $this->getJson($this->url.'/'.$this->branch.'/admins')->assertJsonFragment(['id' => $this->staff->id, 'is_admin' => false]);
    $this->assertDatabaseHas('merchant_memberships', ['merchant_id' => $this->branch, 'user_id' => $this->staff->id]);
});

test('platform admin invitations require matching recipient and current platform authority', function () {
    $this->actingAs($this->platform);
    $target = User::factory()->create();
    $path = $this->postJson($this->url.'/'.$this->branch.'/admin-invitations', ['email' => $target->email])->assertCreated()->json('path');
    $token = explode('#', $path)[1];
    $this->actingAs($this->staff)->postJson('/api/v1/merchant-invitations/accept', ['token' => $token])->assertNotFound();
    $this->actingAs($target)->postJson('/api/v1/merchant-invitations/accept', ['token' => $token])->assertOk();
    $this->getJson('/api/v1/platform/session')->assertForbidden();
    $this->assertDatabaseHas('merchant_memberships', ['merchant_id' => $this->branch, 'tenant_id' => $this->tenant, 'user_id' => $target->id]);
    $this->postJson('/api/v1/merchant-invitations/accept', ['token' => $token])->assertGone();
    $this->actingAs($this->platform)->getJson($this->url.'/'.$this->branch.'/admins')->assertJsonFragment(['id' => $target->id, 'is_admin' => true]);
    $another = User::factory()->create();
    $path = $this->postJson($this->url.'/'.$this->branch.'/admin-invitations', ['email' => $another->email])->assertCreated()->json('path');
    $this->platform->forceFill(['is_platform_admin' => false])->save();
    $this->actingAs($another)->postJson('/api/v1/merchant-invitations/accept', ['token' => explode('#', $path)[1]])->assertForbidden();
});

test('active shifts block archiving and timezone changes through both profile APIs', function () {
    $this->actingAs($this->owner)->withSession(['merchant_id' => $this->branch]);
    $this->postJson('/api/v1/cash/'.$this->branch.'/shifts', ['request_id' => str_repeat('a', 32), 'name' => 'QA', 'opening_amount' => '0'])->assertCreated();
    $this->putJson('/api/v1/merchant-profile/'.$this->branch, ['name' => 'Demo Pusat', 'timezone' => 'Asia/Makassar'])->assertConflict();
    $this->actingAs($this->platform)->postJson($this->url.'/'.$this->branch.'/archive', ['archived' => true, 'reason' => 'Coba tutup'])->assertConflict();
    $this->putJson($this->url.'/'.$this->branch, ['name' => 'Profil QA', 'timezone' => 'Asia/Makassar', 'reason' => 'Ganti zona'])->assertConflict();
});

test('revoked invitations cannot be accepted and archiving revokes outstanding admin invitations', function () {
    $this->actingAs($this->platform);
    $target = User::factory()->create();
    $invite = $this->postJson($this->url.'/'.$this->branch.'/admin-invitations', ['email' => $target->email])->assertCreated()->json('path');
    $id = DB::table('merchant_invitations')->where('email', $target->email)->value('id');
    $other = DB::table('merchants')->where('id', '!=', $this->branch)->value('id');
    $this->postJson($this->url.'/'.$other.'/admin-invitations/'.$id.'/revoke', ['reason' => 'Salah cabang'])->assertNotFound();
    $this->postJson($this->url.'/'.$this->branch.'/archive', ['archived' => true, 'reason' => 'Tutup'])->assertOk();
    $this->postJson($this->url.'/'.$this->branch.'/archive', ['archived' => false, 'reason' => 'Pulihkan'])->assertOk();
    $this->actingAs($target)->postJson('/api/v1/merchant-invitations/accept', ['token' => explode('#', $invite)[1]])->assertGone();
});

test('outstanding customer requests prevent archiving a branch', function () {
    $this->actingAs($this->platform);
    $link = DB::table('public_menu_links')->insertGetId(['merchant_id' => $this->branch, 'label' => 'QA', 'token_hash' => str_repeat('a', 64), 'token_ciphertext' => 'QA', 'created_at' => now()]);
    $request = DB::table('customer_order_requests')->insertGetId(['merchant_id' => $this->branch, 'public_menu_link_id' => $link, 'customer_name' => 'Pemesan sintetis',
        'items' => '[]', 'lines' => '[]', 'total_minor' => 0, 'request_id' => str_repeat('a', 32), 'request_hash' => str_repeat('b', 64), 'tracking_hash' => str_repeat('c', 64), 'created_at' => now()]);
    $this->postJson($this->url.'/'.$this->branch.'/archive', ['archived' => true, 'reason' => 'Tutup'])->assertConflict();
    DB::table('customer_order_requests')->where('id', $request)->update(['status' => 'rejected', 'rejection_reason' => 'Dibatalkan QA']);
    $this->postJson($this->url.'/'.$this->branch.'/archive', ['archived' => true, 'reason' => 'Selesai'])->assertOk();
});

test('admin invitation creation obeys subscription entitlement and explicit revocation blocks acceptance', function () {
    $this->actingAs($this->platform);
    $target = User::factory()->create();
    $path = $this->postJson($this->url.'/'.$this->branch.'/admin-invitations', ['email' => $target->email])->assertCreated()->json('path');
    $id = DB::table('merchant_invitations')->where('email', $target->email)->value('id');
    $this->postJson($this->url.'/'.$this->branch.'/admin-invitations/'.$id.'/revoke', ['reason' => 'Ganti calon admin'])->assertOk();
    $this->actingAs($target)->postJson('/api/v1/merchant-invitations/accept', ['token' => explode('#', $path)[1]])->assertGone();
    DB::table('tenant_subscriptions')->where('tenant_id', $this->tenant)->update(['ends_at' => now()->subDay()]);
    $this->actingAs($this->platform)->postJson($this->url.'/'.$this->branch.'/admin-invitations', ['email' => 'calon-qa@example.test'])->assertForbidden();
});
