<?php

namespace App\Domains\Subscription;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReferralProgram
{
    public function attribute(int $tenant, User $user, ?string $code): void
    {
        if (! $code) {
            return;
        }
        $record = DB::table('referral_codes')->where('code', strtoupper($code))->whereNull('archived_at')->lockForUpdate()->first();
        if (! $record || (int) $record->referrer_user_id === $user->id || (bool) $record->is_demo !== (bool) $user->is_demo_account) {
            throw ValidationException::withMessages(['referral_code' => 'Kode referral tidak tersedia, merujuk akun sendiri, atau berbeda cakupan demo.']);
        }
        DB::table('tenant_referrals')->insert(['tenant_id' => $tenant, 'referral_code_id' => $record->id, 'code_snapshot' => $record->code, 'rate_bps' => $record->rate_bps, 'is_demo' => $record->is_demo, 'created_at' => now()]);
        DB::table('referral_events')->insert(['referral_code_id' => $record->id, 'actor_id' => $user->id, 'actor_name' => $user->name, 'action' => 'tenant_referred', 'after_snapshot' => json_encode(['tenant_id' => $tenant, 'rate_bps' => $record->rate_bps], JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    public function accrue(int $event): void
    {
        $payment = DB::table('platform_subscription_events')->where('id', $event)->firstOrFail();
        if ($payment->kind !== 'payment_verified' || $payment->amount_minor <= 0) {
            return;
        }
        $attribution = DB::table('tenant_referrals')->where('tenant_id', $payment->tenant_id)->first();
        if (! $attribution || DB::table('referral_commissions')->where('tenant_referral_id', $attribution->id)->exists()
            || DB::table('platform_subscription_events')->where('tenant_id', $payment->tenant_id)->where('kind', 'payment_verified')->where('amount_minor', '>', 0)->where('id', '!=', $event)->exists()) {
            return;
        }
        $amount = intdiv((int) $payment->amount_minor * $attribution->rate_bps, 10000);
        $id = DB::table('referral_commissions')->insertGetId(['tenant_referral_id' => $attribution->id, 'platform_subscription_event_id' => $event, 'source_amount_minor' => $payment->amount_minor,
            'amount_minor' => $amount, 'status' => $amount ? 'pending' : 'zero', 'is_demo' => $attribution->is_demo, 'created_at' => now()]);
        DB::table('referral_events')->insert(['referral_code_id' => $attribution->referral_code_id, 'commission_id' => $id, 'actor_id' => $payment->actor_id, 'actor_name' => $payment->actor_name,
            'action' => 'commission_accrued', 'after_snapshot' => json_encode(['event_id' => $event, 'amount_minor' => $amount, 'rate_bps' => $attribution->rate_bps], JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
