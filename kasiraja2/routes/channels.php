<?php

use App\Domains\Tenancy\StaffDelegation;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;

Broadcast::channel('stores.{merchant}.orders', function ($user, int $merchant) {
    if (! DB::table('merchant_memberships')->join('merchants', 'merchants.id', '=', 'merchant_memberships.merchant_id')->where('merchant_id', $merchant)->where('user_id', $user->id)->whereNull('merchants.archived_at')->exists()) {
        return false;
    }

    return app(StaffDelegation::class)->withinMerchant($user, $merchant, fn () => $user->checkPermissionTo('orders.view') || $user->checkPermissionTo('kitchen.view') || $user->checkPermissionTo('pos.use'));
});

Broadcast::channel('stores.{merchant}.reservations', function ($user, int $merchant) {
    if (! DB::table('merchant_memberships')->join('merchants', 'merchants.id', '=', 'merchant_memberships.merchant_id')->where('merchant_id', $merchant)->where('user_id', $user->id)->whereNull('merchants.archived_at')->exists()) {
        return false;
    }

    return app(StaffDelegation::class)->withinMerchant($user, $merchant, fn () => $user->checkPermissionTo('reservations.view'));
});
