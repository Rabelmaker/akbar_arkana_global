<?php

namespace App\Domains\Ai;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AiSettings
{
    public function show(Request $r, int $merchant)
    {
        abort_unless($r->user()?->is_platform_admin, 403);
        $q = app(Qwen::class);

        return response()->json([...$q->settings($merchant), 'configured' => $q->configured(), 'enabled' => (bool) config('ai.enabled'), 'model' => config('ai.model'), 'daily_max' => max(1, (int) config('ai.daily_limit')), 'used_today' => DB::table('ai_calls')->where('merchant_id', $merchant)->where('created_at', '>=', $q->start($merchant))->count()]);
    }

    public function save(Request $r, int $merchant)
    {
        abort_unless($r->user()?->is_platform_admin, 403);
        $data = $r->validate(['waiter_enabled' => ['required', 'boolean'], 'translations_enabled' => ['required', 'boolean'], 'daily_limit' => ['required', 'integer', 'min:1', 'max:'.max(1, (int) config('ai.daily_limit'))]]);
        DB::transaction(function () use ($r, $merchant, $data) {
            abort_unless($r->user()?->is_platform_admin, 403);
            DB::table('merchant_ai_settings')->updateOrInsert(['merchant_id' => $merchant], [...$data, 'created_at' => now(), 'updated_at' => now()]);
        });

        return $this->show($r, $merchant);
    }
}
