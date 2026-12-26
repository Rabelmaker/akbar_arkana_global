<?php

namespace App\Domains\Platform;

use Illuminate\Support\Facades\Http;

class Xendit
{
    public function ready(): bool
    {
        if (app()->environment('staging') && config('gateway.mode') !== 'test') {
            return false;
        }
        if (! in_array(config('gateway.mode'), ['test', 'live'], true)) {
            return false;
        }
        if (! app()->environment('testing') && ! str_starts_with((string) config('gateway.secret'), config('gateway.mode') === 'test' ? 'xnd_development_' : 'xnd_production_')) {
            return false;
        }

        return (bool) (config('gateway.enabled') && config('gateway.secret') && config('gateway.webhook_token') && config('gateway.business_id'));
    }

    public function request(string $method, string $path, array $body = [], ?string $account = null, string $key = ''): array
    {
        abort_unless($this->ready(), 503, 'Xendit belum dikonfigurasi oleh administrator.');
        $http = Http::acceptJson()->asJson()->withBasicAuth(config('gateway.secret'), '')->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false]);
        if (str_starts_with($path, '/v3/refunds/')) {
            $http = $http->withHeaders(['api-version' => '2024-11-11']);
        }
        if ($account) {
            $http = $http->withHeaders(['for-user-id' => $account]);
        }if ($key) {
            $http = $http->withHeaders(['idempotency-key' => $key]);
        }
        $response = $http->send($method, config('gateway.base_url').$path, $method === 'GET' ? ['query' => $body] : ['json' => $body]);
        abort_unless($response->successful(), 503, 'Layanan pembayaran belum merespons. Coba lagi dengan tagihan yang sama.');

        return $response->json();
    }

    public function checkoutUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }$host = parse_url($url, PHP_URL_HOST);
        abort_unless(parse_url($url, PHP_URL_SCHEME) === 'https' && ($host === 'xen.to' || (config('gateway.mode') === 'test' && $host === 'dev.xen.to') || $host === 'xendit.co' || str_ends_with($host ?? '', '.xendit.co')), 502, 'URL pembayaran tidak valid.');

        return $url;
    }
}
