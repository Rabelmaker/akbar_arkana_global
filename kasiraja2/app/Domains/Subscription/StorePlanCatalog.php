<?php

namespace App\Domains\Subscription;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class StorePlanCatalog
{
    public static function query(): Builder
    {
        return DB::table('subscription_plans')->where('published', true)->where('period_unit', 'month')->where('merchant_limit', 1)
            ->whereNull('archived_at')->whereNull('deleted_at')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('subscription_plans as newer')
                ->whereColumn('newer.code', 'subscription_plans.code')->whereColumn('newer.version', '>', 'subscription_plans.version')
                ->where('newer.published', true)->whereNull('newer.archived_at')->whereNull('newer.deleted_at'));
    }

    public static function prepareDefault(): void
    {
        DB::transaction(function () {
            $old = DB::table('subscription_plans')->where('is_default', true)->lockForUpdate()->first();
            if (! $old || ($old->period_unit === 'month' && (int) $old->merchant_limit === 1)) return;
            $replacement = (array) $old;
            unset($replacement['id']);
            $replacement = array_replace($replacement, ['code' => 'default-store', 'version' => (int) DB::table('subscription_plans')->where('code', 'default-store')->max('version') + 1,
                'merchant_limit' => 1, 'period_unit' => 'month', 'billing_days' => 30, 'is_default' => true, 'published' => true,
                'archived_at' => null, 'deleted_at' => null, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('subscription_plans')->insert($replacement);
            DB::table('subscription_plans')->where('id', $old->id)->update(['is_default' => false, 'published' => false, 'updated_at' => now()]);
        });
    }
}
