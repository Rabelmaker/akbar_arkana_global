<?php

namespace App\Domains\Platform;

final class IpLocation
{
    public static function lookup(string $ip, ?callable $reader = null): ?array
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return null;
        }
        if ($reader === null && ! function_exists('geoip_record_by_name')) {
            return null;
        }
        $record = $reader ? $reader($ip) : @geoip_record_by_name($ip);
        $lat = $record['latitude'] ?? null;
        $lng = $record['longitude'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lng) || ! is_finite((float) $lat) || ! is_finite((float) $lng)
            || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        return ['city' => $record['city'] ?? '—', 'country' => $record['country_name'] ?? '—',
            'lat' => (float) $lat, 'lng' => (float) $lng];
    }
}
