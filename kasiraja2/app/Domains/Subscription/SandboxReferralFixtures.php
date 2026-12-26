<?php

namespace App\Domains\Subscription;

use Illuminate\Support\Facades\DB;

class SandboxReferralFixtures
{
    /** Correct fixture classification only; never replace referral identities or financial snapshots. */
    public static function backfill(): array
    {
        return DB::transaction(function () {
            $staff = DB::table('merchant_memberships as sm')->join('tenants as st', 'st.id', '=', 'sm.tenant_id')
                ->where('st.is_sandbox', true)->whereColumn('sm.user_id', '!=', 'st.owner_id')
                ->whereNotIn('sm.user_id', DB::table('merchant_memberships as rm')->join('tenants as rt', 'rt.id', '=', 'rm.tenant_id')->where('rt.is_sandbox', false)->select('rm.user_id'))
                ->whereNotIn('sm.user_id', DB::table('tenants')->where('is_sandbox', false)->select('owner_id'))
                ->distinct()->pluck('sm.user_id');
            $users = DB::table('users')->whereIn('id', $staff)->where('is_demo_account', false)->update(['is_demo_account' => true]);
            $codes = DB::table('referral_codes')->where('is_demo', false)->whereIn('referrer_user_id', DB::table('users')->where('is_demo_account', true)->select('id'))->update(['is_demo' => true]);

            return compact('users', 'codes');
        });
    }
}
