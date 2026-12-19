<?php

namespace App\Domains\Platform;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeleteRecord
{
    public function __invoke(Request $r, string $resource, int $record): array
    {
        app(PlatformSettings::class)->authorize($r);
        $d = $r->validate(['reason' => 'required|string|max:300', 'password' => 'required|current_password']);
        $table = match ($resource) {
            'plans' => 'subscription_plans','announcements' => 'platform_announcements','referrals' => 'referral_codes',default => abort(404)
        };

        return DB::transaction(function () use ($r, $resource, $record, $table, $d) {
            $row = DB::table($table)->where('id', $record)->lockForUpdate()->firstOrFail();
            abort_if($resource === 'plans' && $row->is_default, 409, 'Ganti paket default terlebih dahulu.');
            $values = ['deleted_at' => now(), 'updated_at' => now()];
            if ($resource === 'announcements') {
                $values['enabled'] = false;
            } else {
                $values['archived_at'] = now();
            }
            if ($resource === 'plans') {
                $values['published'] = false;
            }
            DB::table($table)->where('id', $record)->update($values);
            app(PlatformSettings::class)->audit($r->user()->id, $resource.'.deleted', ['id' => $record, 'reason' => $d['reason']]);

            return ['ok' => true];
        });
    }
}
