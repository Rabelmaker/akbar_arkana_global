<?php

use App\Domains\Subscription\SandboxReferralFixtures;
use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaSaasSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('referral lists ignore demo flags from old clients and sandbox members never leak', function () {
    Storage::fake('local');
    $this->seed([KasirAjaSaasSeeder::class, KasirAjaDemoSeeder::class]);
    $platform = User::where('is_platform_admin', true)->firstOrFail();
    $marketing = User::factory()->create(['account_type' => 'marketing', 'is_demo_account' => false]);
    $this->actingAs($marketing)->withHeaders(['Origin' => 'http://localhost'])->postJson('/api/v1/platform/sandbox')->assertOk();
    $tenant = DB::table('tenants')->where('owner_id', $marketing->id)->where('is_sandbox', true)->firstOrFail();
    $staffId = DB::table('merchant_memberships')->where('tenant_id', $tenant->id)->where('user_id', '!=', $marketing->id)->value('user_id');
    expect((bool) User::findOrFail($staffId)->is_demo_account)->toBeTrue();
    $staffCode = DB::table('referral_codes')->where('referrer_user_id', $staffId)->firstOrFail();
    expect((bool) $staffCode->is_demo)->toBeTrue();
    DB::table('users')->where('id', $staffId)->update(['is_demo_account' => false]);
    DB::table('referral_codes')->where('id', $staffCode->id)->update(['is_demo' => false]);
    $this->actingAs($platform)->getJson('/api/v1/platform/referrals?include_demo=1')->assertOk()->assertJsonMissing(['code' => $staffCode->code]);
    expect(SandboxReferralFixtures::backfill()['users'])->toBe(1);
    expect(SandboxReferralFixtures::backfill())->toBe(['users' => 0, 'codes' => 0]);
    expect(DB::table('referral_codes')->where('id', $staffCode->id)->value('code'))->toBe($staffCode->code);
    expect((bool) $marketing->fresh()->is_demo_account)->toBeFalse();
    $ownCode = DB::table('referral_codes')->where('referrer_user_id', $marketing->id)->value('code');
    $this->getJson('/api/v1/platform/referrals?include_demo=1')->assertOk()->assertJsonFragment(['code' => $ownCode])->assertJsonMissing(['code' => $staffCode->code]);
    $this->getJson('/api/v1/platform/referral-commissions?include_demo=1')->assertOk()->assertJsonPath('totals.pending_minor',0);
});
