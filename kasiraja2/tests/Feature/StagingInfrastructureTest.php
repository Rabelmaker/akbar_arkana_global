<?php

use App\Domains\Platform\Xendit;
use App\Models\User;
use App\Support\DemoEnvironment;
use Illuminate\Support\Facades\Route;

test('staging fixture opt in never permits production seeding or live payments', function () {
    app()->detectEnvironment(fn () => 'staging');
    config(['staging.showcase_enabled' => false]);
    expect(DemoEnvironment::allowed())->toBeFalse();
    config(['staging.showcase_enabled' => true]);
    expect(DemoEnvironment::allowed())->toBeTrue();
    config(['gateway.enabled' => true, 'gateway.mode' => 'live', 'gateway.secret' => 'xnd_production_fixture', 'gateway.business_id' => 'fixture', 'gateway.webhook_token' => 'fixture']);
    expect(app(Xendit::class)->ready())->toBeFalse();
    app()->detectEnvironment(fn () => 'production');
    expect(DemoEnvironment::allowed())->toBeFalse();
    app()->detectEnvironment(fn () => 'testing');
});

test('public realtime config can differ from private broadcaster without exposing credentials', function () {
    config(['broadcasting.connections.reverb.key' => 'public-key', 'broadcasting.connections.reverb.secret' => 'private-secret', 'broadcasting.public_reverb' => ['host' => 'rejify.akbararkana.com', 'port' => 443, 'scheme' => 'https']]);
    $this->actingAs(User::factory()->create())->getJson('/api/v1/realtime')->assertOk()->assertJsonPath('host', 'rejify.akbararkana.com')->assertJsonPath('port', 443)->assertDontSee('private-secret');
});

test('only trusted proxies can supply https host information', function () {
    config(['trustedproxy.proxies' => ['172.18.0.6']]);
    Route::get('/_uat/scheme', fn () => ['url' => request()->getSchemeAndHttpHost().'/login', 'trusted' => request()->isFromTrustedProxy()]);
    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.6'])->getJson('/_uat/scheme', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'rejify.akbararkana.com'])->assertJsonPath('url', 'https://rejify.akbararkana.com/login');
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->getJson('/_uat/scheme', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.invalid'])->assertJsonPath('trusted', false)->assertDontSee('evil.invalid');
});
