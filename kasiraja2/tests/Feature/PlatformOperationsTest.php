<?php

use App\Domains\Tenancy\MerchantAccess;
use App\Models\User;
use Database\Seeders\KasirAjaDemoSeeder;
use Database\Seeders\KasirAjaSaasSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

test('operational reports are restricted and scoped to real tenants', function () {
    $this->seed(KasirAjaDemoSeeder::class);
    $this->seed(KasirAjaSaasSeeder::class);
    $admin = User::where('is_platform_admin', true)->firstOrFail();
    $merchant = User::where('email', 'admin@kasiraja.test')->firstOrFail();
    $tenant = DB::table('tenants')->where('is_sandbox', false)->value('id');
    $admin->forceFill(['password' => bcrypt('test-password')])->save();
    $url = "/api/v1/platform/tenants/$tenant";
    $this->actingAs($merchant)->getJson($url.'/profile')->assertForbidden();
    $this->actingAs($admin)->getJson($url.'/profile')->assertOk()->assertJsonPath('tenant.id', $tenant);
    foreach ([true, false] as $state) {
        $this->postJson($url.'/suspend', ['suspended' => $state, 'reason' => 'test', 'password' => 'test-password'], ['Origin' => 'http://localhost'])->assertOk();
        $this->getJson($url.'/profile')->assertJsonPath('suspended', $state);
    }
    $range = 'analytics?from=2026-12-01&to=2026-12-07';
    foreach (['accounts', 'health', 'sessions', 'reconciliation', $range] as $path) {
        $this->actingAs($merchant)->getJson('/api/v1/platform/'.$path)->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/platform/'.$path)->assertOk();
    }
    $this->getJson('/api/v1/platform/'.$range)->assertJsonCount(7, 'series');
    $this->getJson('/api/v1/platform/analytics?from=2026-12-02&to=2026-12-01')->assertUnprocessable();
    $this->getJson('/api/v1/platform/accounts?conflicts=1')->assertOk()->assertJsonMissingPath('data.0.password');
    $this->postJson('/api/v1/platform/accounts/assign', ['password' => 'wrong', 'previous' => null, 'merchant_id' => 1, 'user_id' => $merchant->id, 'reason' => 'fixture'], ['Origin' => 'http://localhost'])->assertStatus(410);
    $this->postJson('/api/v1/platform/sessions/revoke', ['password' => 'wrong', 'user_id' => $merchant->id, 'reason' => 'fixture'], ['Origin' => 'http://localhost'])->assertUnprocessable();
});

test('platform MFA requires a confirmed code and accepts recovery codes at sign in', function () {
    config(['fortify.platform_require_2fa' => true]);
    $admin = User::factory()->create(['is_platform_admin' => true, 'password' => bcrypt('fixture-password')]);
    $this->actingAs($admin)->getJson('/api/v1/platform/health')->assertForbidden();
    $this->postJson('/user/confirm-password', ['password' => 'fixture-password'])->assertSuccessful();
    $this->postJson('/user/two-factor-authentication')->assertSuccessful();
    $key = $this->getJson('/user/two-factor-secret-key')->assertOk()->json('secretKey');
    $this->getJson('/api/v1/platform/health')->assertForbidden();
    $code = (new Google2FA)->getCurrentOtp($key);
    $this->postJson('/user/confirmed-two-factor-authentication', ['code' => $code])->assertSuccessful();
    $codes = $this->getJson('/user/two-factor-recovery-codes')->assertOk()->json();
    $this->getJson('/api/v1/platform/health')->assertOk();
    $this->postJson('/logout');
    $this->postJson('/login', ['email' => $admin->email, 'password' => 'fixture-password'])->assertJsonPath('two_factor', true);
    $this->postJson('/two-factor-challenge', ['recovery_code' => $codes[0]])->assertSuccessful();
    $this->assertAuthenticatedAs($admin);
});

test('the old account transfer endpoint is disabled', function () {
    $admin=User::factory()->create(['is_platform_admin'=>true]);
    $this->actingAs($admin)->postJson('/api/v1/platform/accounts/assign',[],['Origin'=>'http://localhost'])->assertStatus(410);
});

test('scheduled heartbeat reaches an isolated database queue and expires', function () {
    config(['queue.default' => 'database', 'cache.default' => 'array']);
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($item) => $item->description === 'platform-heartbeat');
    expect($event)->not->toBeNull();
    $event->run(app());
    expect(cache()->has('platform.scheduler'))->toBeTrue()
        ->and(cache()->has('platform.worker'))->toBeFalse();
    $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--sleep' => 0])->assertSuccessful();
    expect(cache()->has('platform.worker'))->toBeTrue();
    $this->travel(181)->seconds();
    expect(cache()->has('platform.worker'))->toBeFalse()
        ->and(cache()->has('platform.scheduler'))->toBeFalse();
});

test('private alerts require a confirmed platform administrator and OTP login works', function () {
    config(['fortify.platform_require_2fa' => true, 'broadcasting.default' => 'pusher',
        'broadcasting.connections.pusher' => ['driver' => 'pusher', 'key' => 'fixture', 'secret' => 'fixture', 'app_id' => 'fixture', 'options' => ['cluster' => 'mt1']]]);
    // The application originally registered these callbacks on the test null driver.
    require base_path('routes/channels.php');
    $body = ['channel_name' => 'private-platform.security', 'socket_id' => '123.456'];
    $this->actingAs(User::factory()->create())->postJson('/broadcasting/auth', $body)->assertForbidden();
    $user = User::factory()->create(['is_platform_admin' => true, 'password' => bcrypt('test-password')]);
    $this->actingAs($user)->postJson('/broadcasting/auth', $body)->assertForbidden();
    $otp = new Google2FA;
    $key = $otp->generateSecretKey();
    $user->forceFill(['two_factor_secret' => encrypt($key), 'two_factor_confirmed_at' => now()])->save();
    $this->postJson('/logout');
    $this->postJson('/login', ['email' => $user->email, 'password' => 'test-password'])->assertJsonPath('two_factor', true);
    $this->postJson('/two-factor-challenge', ['code' => $otp->getCurrentOtp($key)])->assertSuccessful();
    $this->assertAuthenticatedAs($user);
    $this->postJson('/broadcasting/auth', $body)->assertOk()->assertJsonStructure(['auth']);
});

test('revocation invalidates both merchant devices and leaves other accounts intact', function () {
    config(['session.driver' => 'database']);
    $admin = User::factory()->create(['is_platform_admin' => true, 'password' => bcrypt('test-password')]);
    $user = User::factory()->create(['remember_token' => 'old-token']);
    foreach (['desktop' => $user, 'mobile' => $user, 'other' => User::factory()->create()] as $device => $owner) {
        DB::table('sessions')->insert(['id' => $device, 'user_id' => $owner->id, 'last_activity' => time(), 'payload' => base64_encode('fixture')]);
    }
    $this->actingAs($admin)->postJson('/api/v1/platform/sessions/revoke', ['password' => 'test-password', 'reason' => 'fixture', 'user_id' => $user->id], ['Origin' => 'http://localhost'])->assertOk()->assertJsonPath('count', 2);
    $this->assertDatabaseHas('users', ['id' => $user->id, 'remember_token' => null]);
    $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    $this->assertDatabaseHas('sessions', ['id' => 'other']);
});
