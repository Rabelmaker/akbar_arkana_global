<?php

namespace App\Domains\Tenancy;

use App\Domains\Operations\UniversalMenu;
use App\Domains\Subscription\ReferralProgram;
use App\Domains\Subscription\TenantEntitlements;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class OnboardTenant
{
    public function __invoke(OnboardTenantRequest $request, CreateMerchant $merchants, TenantEntitlements $entitlements): JsonResponse
    {
        $userId = $request->user()->getKey();
        $data = $request->validated();

        [$tenant, $merchant] = DB::transaction(function () use ($userId, $data, $merchants, $entitlements): array {
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            abort_if($user->account_type === 'marketing', 403, 'Akun marketing menggunakan sandbox demo.');

            abort_if(DB::table('tenants')->where('owner_id', $userId)->exists(), 409);
            abort_if($user->assigned_merchant_id !== null || DB::table('merchant_memberships')->where('user_id', $userId)->exists(), 409, 'Akun sudah terikat ke toko.');

            $now = now();
            $tenant = DB::table('tenants')->insertGetId([
                'owner_id' => $userId,
                'name' => $data['tenant_name'],
                'locale' => $data['locale'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $entitlements->startTrial($tenant);
            app(ReferralProgram::class)->attribute($tenant, $user, $data['referral_code'] ?? null);

            $merchant = $merchants->forOwner($user, $tenant, $data['merchant_name'], $data['timezone']);
            DB::table('users')->where('id', $userId)->update(['assigned_merchant_id' => $merchant]);

            app(UniversalMenu::class)->ensure($merchant);

            return [$tenant, $merchant];
        }, attempts: 3);

        return response()->json(['tenant_id' => $tenant, 'merchant_id' => $merchant], 201);
    }
}
