<?php

use App\Domains\Tenancy\StaffDelegation;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;

Broadcast::channel('stores.{merchant}.orders', function ($user, int $merchant) {
    if (! $user->is_platform_admin && ($user->assigned_merchant_id !== null ? (int) $user->assigned_merchant_id !== $merchant : DB::table('merchant_memberships')->where('user_id',$user->id)->count() !== 1)) {
        return false;
    }
    if (! DB::table('merchant_memberships')->join('merchants', 'merchants.id', '=', 'merchant_memberships.merchant_id')->where('merchant_id', $merchant)->where('user_id', $user->id)->whereNull('merchants.archived_at')->exists()) {
        return false;
    }

    return app(StaffDelegation::class)->withinMerchant($user, $merchant, fn () => $user->checkPermissionTo('orders.view') || $user->checkPermissionTo('kitchen.view') || $user->checkPermissionTo('pos.use'));
});

Broadcast::channel('stores.{merchant}.reservations', function ($user, int $merchant) {
    if (! $user->is_platform_admin && $user->assigned_merchant_id !== null && (int) $user->assigned_merchant_id !== $merchant) {
        return false;
    }
    if (! DB::table('merchant_memberships')->join('merchants', 'merchants.id', '=', 'merchant_memberships.merchant_id')->where('merchant_id', $merchant)->where('user_id', $user->id)->whereNull('merchants.archived_at')->exists()) {
        return false;
    }

    return app(StaffDelegation::class)->withinMerchant($user, $merchant, fn () => $user->checkPermissionTo('reservations.view'));
});

Broadcast::channel('platform.security', fn ($user) => (bool) $user->is_platform_admin && (! config('fortify.platform_require_2fa') || $user->hasEnabledTwoFactorAuthentication()));
