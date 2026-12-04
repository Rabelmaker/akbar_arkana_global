<?php

namespace App\Domains\Tenancy;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformManagementAudit
{
    public function record(Request $request, object $merchant, string $action, mixed $before, mixed $after, ?string $reason = null): void
    {
        DB::table('platform_management_events')->insert(['tenant_id' => $merchant->tenant_id, 'merchant_id' => $merchant->id,
            'actor_id' => $request->user()->id, 'actor_name' => $request->user()->name, 'action' => $action,
            'before_snapshot' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_snapshot' => json_encode($after, JSON_THROW_ON_ERROR), 'reason' => $reason, 'created_at' => now()]);
    }
}
