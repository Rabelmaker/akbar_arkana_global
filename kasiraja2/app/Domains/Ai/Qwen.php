<?php

namespace App\Domains\Ai;

use App\Domains\Platform\PlatformSettings;
use App\Domains\Subscription\TenantEntitlements;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class Qwen
{
    public function configured(): bool
    {
        return app(PlatformSettings::class)->get('ai')['enabled'] && config('ai.enabled') && is_string(config('ai.api_key')) && trim(config('ai.api_key')) !== '';
    }

    public function settings(int $merchant): array
    {
        $r = DB::table('merchant_ai_settings')->where('merchant_id', $merchant)->first();
        $platform = app(PlatformSettings::class)->get('ai');
        $tenant = (int) DB::table('merchants')->where('id', $merchant)->value('tenant_id');
        $entitlements = app(TenantEntitlements::class);
        $override = app(PlatformSettings::class)->get('ai-tenant-'.$tenant);
        $plan = $entitlements->subscription($tenant);
        $allowed = $entitlements->catalogWritable($tenant) && $entitlements->feature($tenant, 'ai') && ($override['enabled'] ?? true);

        return ['waiter_enabled' => $allowed && $platform['enabled'] && $platform['waiter_enabled'] && ($override['waiter_enabled'] ?? true) && (bool) config('ai.waiter') && (bool) ($r->waiter_enabled ?? true),
            'translations_enabled' => $allowed && $platform['enabled'] && $platform['translations_enabled'] && ($override['translations_enabled'] ?? true) && (bool) config('ai.translations') && (bool) ($r->translations_enabled ?? true),
            'daily_limit' => min((int) $platform['store_daily_limit'], (int) ($r->daily_limit ?? config('ai.daily_limit'))),
            'tenant_daily_limit' => min((int) ($override['daily_limit'] ?? $platform['tenant_daily_limit']), (int) $platform['tenant_daily_limit'], $plan?->features === null ? (int) config('ai.daily_limit') : (int) $plan->ai_daily_limit), 'global_daily_limit' => (int) $platform['global_daily_limit']];
    }

    public function start(int $merchant): CarbonImmutable
    {
        $zone = DB::table('merchants')->where('id', $merchant)->value('timezone') ?? 'Asia/Jakarta';

        return CarbonImmutable::now($zone)->startOfDay()->utc();
    }

    public function unavailable(string $message = 'Asisten AI belum tersedia. Silakan coba lagi atau minta bantuan staf.'): never
    {
        throw new HttpResponseException(response()->json(['message' => $message, 'code' => 'AI_UNAVAILABLE'], 503));
    }

    public function json(int $merchant, string $purpose, string $system, array $messages, int $tokens = 1200): array
    {
        $tenant = (int) DB::table('merchants')->where('id', $merchant)->value('tenant_id');
        if (app(PlatformSettings::class)->sandbox($tenant)) {
            if (! $this->settings($merchant)[$purpose === 'waiter' ? 'waiter_enabled' : 'translations_enabled']) {
                $this->unavailable('Fitur AI terkunci pada paket simulasi ini.');
            }
            if ($purpose !== 'waiter') {
                return [];
            }
            $ids = DB::table('products')->where('tenant_id', $tenant)->where('is_active', true)->whereNull('deleted_at')->limit(3)->pluck('id')->all();

            return ['reply' => 'Ini rekomendasi menu dari toko sandbox. Anda dapat mencoba pilihan produk dan checkout tanpa pembayaran nyata.', 'product_ids' => $ids];
        }
        if (! $this->configured()) {
            $this->unavailable();
        }
        $settings = $this->settings($merchant);
        $catalog = $purpose === 'catalog_translation';
        if ($catalog) {
            $platform = app(PlatformSettings::class)->get('ai');
            $settings['translations_enabled'] = (bool) $platform['translations_enabled'];
            $settings['global_daily_limit'] = (int) ($platform['translation_daily_limit'] ?? 500);
            $settings['daily_limit'] = $settings['tenant_daily_limit'] = PHP_INT_MAX;
        }

        if (! $settings[$purpose === 'waiter' ? 'waiter_enabled' : 'translations_enabled']) {
            $this->unavailable('Layanan AI ini sedang dinonaktifkan oleh toko.');
        }
        $base = rtrim((string) config('ai.base_url'), '/');
        if (! str_starts_with($base, 'https://') || str_contains($base, '{')) {
            $this->unavailable();
        }
        $start = $this->start($merchant);
        $id = DB::transaction(function () use ($merchant, $purpose, $settings, $start, $catalog) {
            DB::table('platform_settings')->where('key', 'ai')->lockForUpdate()->first();
            $tenant = DB::table('merchants')->where('id', $merchant)->value('tenant_id');
            DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $day = CarbonImmutable::now(config('platform.timezone'))->startOfDay()->utc();
            $budget = DB::table('ai_calls')->where('created_at', '>=', $day)->where('purpose', $catalog ? '=' : '!=', 'catalog_translation');
            $tenantUsed = DB::table('ai_calls as a')->where('a.purpose', '!=', 'catalog_translation')->join('merchants as m', 'm.id', '=', 'a.merchant_id')->where('m.tenant_id', $tenant)->where('a.created_at', '>=', $day)->count();
            if ($tenantUsed >= $settings['tenant_daily_limit'] || $budget->count() >= $settings['global_daily_limit']) {
                throw new HttpResponseException(response()->json(['code' => 'AI_DAILY_LIMIT', 'message' => 'Kuota AI hari ini sudah tercapai. Silakan pilih menu langsung.'], 429));
            }
            if (DB::table('ai_calls')->where('purpose', '!=', 'catalog_translation')->where('merchant_id', $merchant)->where('created_at', '>=', $start)->count() >= $settings['daily_limit']) {
                throw new HttpResponseException(response()->json(['message' => 'Batas layanan AI toko hari ini sudah tercapai. Silakan pilih menu langsung.', 'code' => 'AI_DAILY_LIMIT'], 429));
            }

            return DB::table('ai_calls')->insertGetId(['merchant_id' => $merchant, 'purpose' => $purpose, 'model' => app(PlatformSettings::class)->get('ai')['model'], 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
        try {
            $response = Http::acceptJson()->asJson()->withToken(config('ai.api_key'))->connectTimeout(5)->timeout(min(60, max(5, (int) config('ai.timeout'))))->withOptions(['allow_redirects' => false])->post($base.'/chat/completions', ['model' => app(PlatformSettings::class)->get('ai')['model'], 'messages' => [['role' => 'system', 'content' => $system], ...$messages], 'response_format' => ['type' => 'json_object'], 'max_completion_tokens' => min(4096, max(200, $tokens))]);
            if (! $response->successful()) {
                DB::table('ai_calls')->where('id', $id)->update(['status' => 'error', 'error_code' => 'http_'.$response->status(), 'updated_at' => now()]);
                $this->unavailable();
            }
            $content = $response->json('choices.0.message.content');
            if (! is_string($content) || strlen($content) > 64000) {
                throw new \UnexpectedValueException;
            }
            $decoded = json_decode(trim($content), true, 32, JSON_THROW_ON_ERROR);
            if (! is_array($decoded)) {
                throw new \UnexpectedValueException;
            }
            DB::table('ai_calls')->where('id', $id)->update(['status' => 'success', 'input_tokens' => min(1000000, max(0, (int) $response->json('usage.prompt_tokens', 0))), 'output_tokens' => min(1000000, max(0, (int) $response->json('usage.completion_tokens', 0))), 'updated_at' => now()]);

            return $decoded;
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (Throwable) {
            DB::table('ai_calls')->where('id', $id)->update(['status' => 'error', 'error_code' => 'provider_unavailable', 'updated_at' => now()]);
            $this->unavailable();
        }
    }
}
