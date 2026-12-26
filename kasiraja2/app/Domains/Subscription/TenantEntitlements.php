<?php

namespace App\Domains\Subscription;

use App\Domains\Platform\PlatformSettings;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class TenantEntitlements
{
    public function startTrial(int $tenant): void
    {
        if (DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->exists()) {
            return;
        }
        StorePlanCatalog::prepareDefault();
        $trial = app(PlatformSettings::class)->get('trial');
        $plan = StorePlanCatalog::query()->where('code', $trial['plan_code'])->orderByDesc('version')->first()
            ?? StorePlanCatalog::query()->where('is_default', true)->orderBy('id')->firstOrFail();
        $now = now();
        DB::table('tenant_subscriptions')->insert([
            'tenant_id' => $tenant,
            'subscription_plan_id' => $plan->id,
            'status' => $trial['enabled'] ? 'trial' : 'inactive',
            'ends_at' => $now->copy()->addDays($plan->code ? ($trial['enabled'] ? $trial['days'] : 0) : $plan->trial_days),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function staffQuota(int $tenant): array
    {
        $subscription = $this->subscription($tenant);
        $active = $this->isActive($subscription);
        $used = DB::table('merchant_memberships')->where('tenant_id', $tenant)
            ->whereIn('merchant_id', DB::table('merchants')->where('tenant_id', $tenant)->whereNull('archived_at')->select('id'))->distinct()->count('user_id');

        return [
            'plan' => $subscription?->name,
            'status' => $active ? $subscription->status : 'inactive',
            'enabled' => $active && (bool) $subscription->staff_invitations,
            'limit' => $subscription?->user_limit,
            'used' => $used,
        ];
    }

    public function authorizeInvitation(int $tenant, string $email): void
    {
        $quota = $this->staffQuota($tenant);
        if (! $quota['enabled']) {
            throw new HttpResponseException(response()->json(['code' => 'staff_invitation_unavailable'], 403));
        }

        $existingMember = DB::table('merchant_memberships as membership')
            ->join('users', 'users.id', '=', 'membership.user_id')
            ->where('membership.tenant_id', $tenant)->where('users.email', $email)->exists();

        if (! $existingMember && $quota['used'] >= $quota['limit']) {
            throw new HttpResponseException(response()->json(['code' => 'tenant_user_quota_reached'], 409));
        }
    }

    public function merchantQuota(int $tenant): array
    {
        $subscription = $this->subscription($tenant);

        return [
            'plan' => $subscription?->name,
            'enabled' => $this->isActive($subscription),
            'limit' => $subscription?->merchant_limit,
            'used' => DB::table('merchants')->where('tenant_id', $tenant)->whereNull('archived_at')->count(),
        ];
    }

    public function catalogWritable(int $tenant): bool
    {
        return $this->isActive($this->subscription($tenant));
    }

    public function productQuota(int $tenant): array
    {
        $subscription = $this->subscription($tenant);

        return [
            'enabled' => $this->isActive($subscription),
            'limit' => $subscription?->product_limit,
            'used' => DB::table('products')->whereNull('deleted_at')->where('tenant_id', $tenant)->count(),
        ];
    }

    public function subscription(int $tenant): ?object
    {
        DB::table('tenant_subscriptions')->where('tenant_id', $tenant)->whereNotNull('next_plan_id')->where('ends_at', '<=', now())->update(['subscription_plan_id' => DB::raw('next_plan_id'), 'next_plan_id' => null, 'status' => 'inactive', 'updated_at' => now()]);

        return DB::table('tenant_subscriptions as subscription')
            ->join('subscription_plans as plan', 'plan.id', '=', 'subscription.subscription_plan_id')
            ->where('subscription.tenant_id', $tenant)
            ->first(['subscription.status', 'subscription.ends_at', 'plan.user_limit', 'plan.merchant_limit', 'plan.product_limit', 'plan.name', 'plan.staff_invitations', 'plan.features', 'plan.ai_daily_limit', 'plan.code', 'plan.price_minor', 'plan.billing_days', 'plan.id as plan_id']);
    }

    public function feature(int $tenant, string $feature): bool
    {
        $s = $this->subscription($tenant);

        return $s !== null && ($s->features === null || in_array($feature, json_decode($s->features, true) ?? [], true));
    }

    public function overview(int $tenant): array
    {
        $s = $this->subscription($tenant);

        $remaining = $s?->ends_at && $this->isActive($s)
            ? (int) now('Asia/Jakarta')->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($s->ends_at)->timezone('Asia/Jakarta')->startOfDay(), false)
            : null;

        return ['reminder_days' => in_array($remaining, [7, 3, 1], true) ? $remaining : null, 'subscription' => $s, 'active' => $this->isActive($s), 'features' => $s?->features === null ? ['recipes', 'promotions', 'loyalty', 'advanced_reports', 'ai'] : json_decode($s->features, true), 'stores' => $this->merchantQuota($tenant), 'users' => $this->staffQuota($tenant), 'products' => $this->productQuota($tenant)];
    }

    private function isActive(?object $subscription): bool
    {
        return $subscription !== null
            && in_array($subscription->status, ['trial', 'active'], true)
            && ($subscription->ends_at === null || now()->lt($subscription->ends_at));
    }
}
