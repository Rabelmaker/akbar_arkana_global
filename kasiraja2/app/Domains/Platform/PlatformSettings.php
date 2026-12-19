<?php

namespace App\Domains\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformSettings
{
    public const DEFAULTS = [
        'trial' => ['enabled' => true, 'days' => 14, 'plan_code' => 'pro'],
        'ai' => ['enabled' => true, 'waiter_enabled' => true, 'translations_enabled' => true, 'model' => 'qwen4-max', 'translation_daily_limit' => 500, 'global_daily_limit' => 10000, 'tenant_daily_limit' => 200, 'store_daily_limit' => 200],
        'seo' => ['title' => 'rejify — Kasir dan pengelolaan toko', 'description' => 'Kelola kasir, pesanan, stok, pelanggan, dan laporan toko dalam satu aplikasi.', 'canonical_url' => '', 'organization' => 'rejify', 'social_image' => '', 'favicon' => ''],
        'maintenance' => ['enabled' => false, 'title' => 'Pemeliharaan sistem', 'message' => 'Kami sedang meningkatkan layanan. Transaksi baru tersedia kembali setelah pemeliharaan selesai.', 'starts_at' => null, 'ends_at' => null],
    ];

    public function get(string $key): array
    {
        $value = DB::table('platform_settings')->where('key', $key)->value('value');

        $settings = array_replace(self::DEFAULTS[$key] ?? [], $value ? json_decode($value, true) : []);
        if ($key === 'seo') {
            $settings = array_replace($settings,config('rejify.seo',[]));
            foreach (['title', 'description', 'organization'] as $field) {
                $settings[$field] = str_replace('KasirAja', 'rejify', $settings[$field] ?? '');
            }
        }

        return $settings;
    }

    public function set(string $key, array $value): void
    {
        DB::table('platform_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function audit(?int $user, string $action, array $details = []): void
    {
        DB::table('platform_audits')->insert(['user_id' => $user, 'action' => $action, 'details' => json_encode($details), 'created_at' => now()]);
    }

    public function authorize(Request $r): void
    {
        abort_unless($r->user()?->is_platform_admin, 403);
    }

    public function maintaining(): bool
    {
        $s = $this->get('maintenance');

        return $s['enabled'] && (! $s['starts_at'] || now()->gte($s['starts_at'])) && (! $s['ends_at'] || now()->lt($s['ends_at']));
    }

    public function sandbox(?int $tenant): bool
    {
        return $tenant && DB::table('tenants')->where('id', $tenant)->where('is_sandbox', true)->exists();
    }
}
