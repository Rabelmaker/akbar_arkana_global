<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('security login logs are private and do not store credentials', function () {
    $this->postJson('/login', ['email' => 'unknown@example.test', 'password' => 'secret-test-value', 'share_location' => true, 'lat' => -6.2, 'lng' => 106.8, 'accuracy' => 100])->assertUnprocessable();
    $event = DB::table('security_events')->where('kind', 'login_failed')->first();
    expect($event)->not->toBeNull();
    foreach (['secret-test-value', 'unknown@example.test', '106.8', '127.0.0.1'] as $secret) {
        $this->assertStringNotContainsString($secret, json_encode($event));
    }
    $this->actingAs(User::factory()->create())->getJson('/api/v1/platform/security')->assertForbidden();
    $this->actingAs(User::factory()->create(['is_platform_admin' => true]))->getJson('/api/v1/platform/security/'.$event->id)->assertOk()->assertJsonPath('location.lng', 106.8);
    $this->getJson('/api/v1/platform/security?tab=incidents')->assertOk()->assertJsonPath('data.0.kind', 'access_denied');
    $id = DB::table('security_incidents')->value('event_id');
    $this->postJson('/api/v1/platform/security/'.$id, ['action' => 'reviewed', 'note' => 'QA'])->assertOk();
    expect(DB::table('security_incidents')->value('state'))->toBe('reviewed');
});
test('temporary IP block prevents login until expiry', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55'])->postJson('/login', ['email' => 'block@example.test', 'password' => 'unmatched'])->assertUnprocessable();
    $id = DB::table('security_events')->value('id');
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.88'])->actingAs(User::factory()->create(['is_platform_admin' => true]))->postJson('/api/v1/platform/security/'.$id, ['action' => 'block', 'minutes' => 15, 'note' => 'QA'])->assertOk();
    auth('web')->logout();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55'])->postJson('/login', ['email' => 'block@example.test', 'password' => 'unmatched'])->assertStatus(429);
    $this->travel(16)->minutes();
    $this->postJson('/login', ['email' => 'block@example.test', 'password' => 'unmatched'])->assertUnprocessable();
});
