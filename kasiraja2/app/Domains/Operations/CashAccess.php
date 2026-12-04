<?php

namespace App\Domains\Operations;

use App\Domains\Tenancy\ActionPermissions;
use App\Domains\Tenancy\MerchantContext;
use App\Domains\Tenancy\StaffDelegation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashAccess
{
    public function __construct(private MerchantContext $context, private StaffDelegation $access) {}

    public function merchant(Request $request, int $merchant, string $permission = 'pos.use'): object
    {
        $active = $this->context->active($request);
        abort_unless($active !== null && (int) $active->id === $merchant, 404);
        abort_unless($this->access->withinMerchant($request->user(), $merchant, fn () => ActionPermissions::allows($request, $request->user(), $permission)), 403);

        return $active;
    }

    public function allows(Request $request, int $merchant, string $permission): bool
    {
        $user = $request->user();

        return $this->access->withinMerchant($user, $merchant, fn () => $user->checkPermissionTo($permission));
    }

    public function lock(Request $request, int $merchant, string $permission = 'pos.use'): object
    {
        DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();

        return $this->merchant($request, $merchant, $permission);
    }
}
