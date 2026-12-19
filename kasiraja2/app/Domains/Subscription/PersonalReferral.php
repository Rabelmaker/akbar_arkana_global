<?php

namespace App\Domains\Subscription;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PersonalReferral
{
    public function ensure(User $user): object
    {
        return DB::transaction(function () use ($user) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('referral_codes')->where('referrer_user_id', $user->id)->orderBy('id')->first();
            if ($existing) {
                return $existing;
            }
            do {
                $code = 'RJ'.Str::upper(Str::random(12));
            } while (DB::table('referral_codes')->where('code', $code)->exists());
            $id = DB::table('referral_codes')->insertGetId([
                'code' => $code, 'name' => 'Referral '.$user->name, 'referrer_user_id' => $user->id,
                'referrer_tenant_id' => null, 'rate_bps' => 1000, 'is_demo' => (bool) $user->is_demo_account,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('referral_codes')->find($id);
        });
    }

    public function show(Request $request): array
    {
        $code = $this->ensure($request->user());

        return ['code' => $code->code, 'url' => url('/register').'?ref='.$code->code,
            'referred' => DB::table('tenant_referrals')->where('referral_code_id', $code->id)->count(),
            'commissions' => DB::table('referral_commissions as c')->join('tenant_referrals as r', 'r.id', '=', 'c.tenant_referral_id')
                ->where('r.referral_code_id', $code->id)->select('c.status')->selectRaw('SUM(c.amount_minor) as amount_minor')->groupBy('c.status')->get()];
    }
}
