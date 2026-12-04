<?php

namespace App\Domains\Tenancy;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantProfile
{
    private const FIELDS = [
        'id', 'name', 'timezone', 'address', 'province', 'city', 'district',
        'postal_code', 'phone', 'whatsapp', 'email', 'website',
        'bank_name', 'bank_account_name', 'bank_account_number',
        'province_code', 'city_code', 'district_code',
    ];

    public function __construct(private MerchantContext $context, private StaffDelegation $access, private MerchantLifecycle $lifecycle) {}

    public function show(Request $request): JsonResponse
    {
        $merchant = $this->context->active($request);
        abort_if($merchant === null, 403);
        $this->authorize($request, $merchant->id);

        return $this->profile($merchant->id);
    }

    public function update(MerchantProfileRequest $request, int $merchant): JsonResponse
    {
        $active = $this->context->active($request);
        abort_if($active === null || (int) $active->id !== $merchant, 404);

        return DB::transaction(function () use ($request, $merchant): JsonResponse {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $this->authorize($request, $merchant);
            $current = DB::table('merchants')->where('id', $merchant)->firstOrFail();
            abort_if($current->archived_at !== null, 404);
            $this->lifecycle->checkTimezone($current, $request->validated('timezone', $current->timezone));

            DB::table('merchants')->where('id', $merchant)->update([
                ...$request->validated(),
                'updated_at' => now(),
            ]);

            return $this->profile($merchant);
        }, attempts: 3);
    }

    public function authorize(Request $request, int $merchant): void
    {
        $user = $request->user();
        abort_unless(DB::table('merchant_memberships')->where('merchant_id', $merchant)->where('user_id', $user->id)->exists(), 403);
        $allowed = $this->access->withinMerchant($user, $merchant, fn () => ActionPermissions::allows($request, $user, 'merchant.settings.manage'));
        abort_unless($allowed, 403);
    }

    private function profile(int $merchant): JsonResponse
    {
        $profile = DB::table('merchants')->where('id', $merchant)->firstOrFail([...self::FIELDS, 'payment_qr_key', 'logo_key']);
        $profile->payment_qr_url = $profile->payment_qr_key ? '/branch-payment-qr/'.$merchant.'/'.$profile->payment_qr_key : null;
        $profile->logo_url = $profile->logo_key ? '/branch-logo/'.$merchant.'/'.$profile->logo_key : null;
        unset($profile->payment_qr_key, $profile->logo_key);

        return response()->json($profile)->header('Cache-Control', 'no-store');
    }
}
