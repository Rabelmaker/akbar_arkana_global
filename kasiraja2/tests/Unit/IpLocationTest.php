<?php

use App\Domains\Platform\IpLocation;

test('local IP estimates ignore private addresses, missing records and invalid coordinates', function () {
    $fixture = fn () => ['city' => 'Fixture', 'latitude' => -6.2, 'longitude' => 106.8];
    foreach (['127.0.0.1', '::1', '10.0.0.1', '192.0.2.55', 'invalid'] as $ip) {
        expect(IpLocation::lookup($ip, $fixture))->toBeNull();
    }
    expect(IpLocation::lookup('1.1.1.1', $fixture))->toBe(['city' => 'Fixture', 'country' => '—', 'lat' => -6.2, 'lng' => 106.8])
        ->and(IpLocation::lookup('1.1.1.1', fn () => false))->toBeNull()
        ->and(IpLocation::lookup('1.1.1.1', fn () => ['latitude' => 100, 'longitude' => 0]))->toBeNull();
});
