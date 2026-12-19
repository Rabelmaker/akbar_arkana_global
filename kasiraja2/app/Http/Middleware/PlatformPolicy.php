<?php

namespace App\Http\Middleware;

use App\Domains\Operations\CashShifts;
use App\Domains\Platform\PlatformSettings;
use App\Domains\Subscription\TenantEntitlements;
use App\Domains\Tenancy\MerchantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformPolicy
{
    public function handle(Request $r, Closure $next)
    {
        $accountState = $r->user() ? DB::table('users')->where('id',$r->user()->id)->first(['suspended_at','deleted_at']) : null;
        if ($accountState && ($accountState->suspended_at || $accountState->deleted_at)) {
            if ($r->hasSession()) {
                \Illuminate\Support\Facades\Auth::guard('web')->logout();
                $r->session()->invalidate();
                $r->session()->regenerateToken();
            }
            return $r->expectsJson() ? response()->json(['message'=>'Akun dinonaktifkan. Hubungi pengelola.'],403) : redirect('/login');
        }
        if ($r->is('user/*two-factor*') && $r->user()) {
            abort_unless($r->user()->is_platform_admin, 403);
            abort_if($r->isMethod('delete') && config('fortify.platform_require_2fa'), 403);
        }
        if ($r->is('api/v1/platform/*') && ! $r->is('api/v1/platform/session')
            && config('fortify.platform_require_2fa') && $r->user()?->is_platform_admin
            && ! $r->user()->hasEnabledTwoFactorAuthentication()) {
            return response()->json(['message' => 'Aktifkan autentikasi dua faktor.', 'code' => 'MFA_REQUIRED'], 403);
        }
        if (! $r->is('api/v1/*') || $r->is('api/v1/platform/*', 'api/v1/billing/*', 'api/v1/gateway/*', 'api/v1/public/*')) {
            return $next($r);
        }
        $settings = app(PlatformSettings::class);
        $business = $r->is('api/v1/reservations/*', 'api/v1/ingredients/*', 'api/v1/kitchen/*', 'api/v1/assets/*', 'api/v1/catalog/*', 'api/v1/operations/*', 'api/v1/pos/*', 'api/v1/cash/*', 'api/v1/promotions/*', 'api/v1/loyalty/*', 'api/v1/merchant-profile*', 'api/v1/staff*', 'api/v1/merchant-roles*', 'api/v1/merchant-members*');
        $active = $business && $r->user() && $r->hasSession() ? app(MerchantContext::class)->active($r) : null;
        $sandbox = $settings->sandbox($active?->tenant_id);
        if (! $sandbox && $r->route('token') && $r->is('api/v1/menu/*', 'api/v1/customer/*')) {
            $sandbox = DB::table('public_menu_links as l')->join('merchants as m', 'm.id', '=', 'l.merchant_id')->join('tenants as t', 't.id', '=', 'm.tenant_id')->where('l.token_hash', hash('sha256', (string) $r->route('token')))->whereNull('l.revoked_at')->whereNull('l.deleted_at')->whereNull('m.archived_at')->where('t.is_sandbox', true)->exists();
        }
        $read = $r->isMethod('GET') || $r->isMethod('HEAD') || $r->is('*/quote', '*/ai/translations', '*/ai/waiter');
        $operational = $r->is('api/v1/kitchen/*', 'api/v1/pos/*/orders/*/*', 'api/v1/cash/*/shifts/*/close', 'api/v1/self-order/*/cancel', 'api/v1/payment-parts/*/*', 'api/v1/pay-part/*/*', 'api/v1/self-order/*/split', 'api/v1/customer/*/login', 'api/v1/customer/*/logout', 'api/v1/order-notifications/*/read', 'api/v1/merchant-context', 'api/v1/session', 'api/v1/store-guide/*');
        $operational = $operational || ($r->route('reservation') !== null && $r->isMethod('PUT') && $r->is('api/v1/reservations/*/*', 'api/v1/customer/*/reservations/*') && in_array($r->input('status'), ['arrived', 'completed', 'cancelled', 'rejected', 'no_show'], true));
        $operational = $operational || ($active && $r->isMethod('POST') && $r->is('api/v1/cash/*/shifts') && app(CashShifts::class)->hasGatewayAwaiting($active->id));
        if (! $read && ! $operational && ($sandbox ? (bool) $r->session()->get('sandbox_maintenance', false) : $settings->maintaining())) {
            return response()->json(['code' => 'PLATFORM_MAINTENANCE', 'message' => $settings->get('maintenance')['message'], 'ends_at' => $settings->get('maintenance')['ends_at']], 503)->header('Retry-After', '300');
        }
        $tenantId = $active?->tenant_id;
        if (! $read && ! $operational && $r->route('token') && $r->is('api/v1/menu/*','api/v1/customer/*')) {
            $tenantId = DB::table('public_menu_links as l')->join('merchants as m','m.id','=','l.merchant_id')
                ->where('l.token_hash',hash('sha256',(string)$r->route('token')))->value('m.tenant_id');
        }
        if ($tenantId && ! $read && ! $operational && \Illuminate\Support\Facades\Schema::hasColumn('tenants', 'suspended_at')
            && DB::table('tenants')->where('id',$tenantId)->whereNotNull('suspended_at')->exists()) {
            return response()->json(['code'=>'TENANT_SUSPENDED','message'=>'Operasional toko ditangguhkan. Hubungi pengelola platform.'],403);
        }
        if ($active) {
            $entitlements = app(TenantEntitlements::class);
            $feature = match (true) {
                ! $read && $r->input('type') === 'recipe' => 'recipes',$r->is('api/v1/ingredients/*', 'api/v1/operations/*/ingredients*', 'api/v1/operations/*/recipe*') => 'recipes',$r->is('api/v1/promotions/*') => 'promotions',$r->is('api/v1/loyalty/*') => 'loyalty',default => null
            };
            if ($feature && ! $entitlements->feature($active->tenant_id, $feature)) {
                return response()->json(['code' => 'PLAN_FEATURE_LOCKED', 'feature' => $feature, 'message' => 'Fitur ini memerlukan paket Growth atau Pro.'], 403);
            }
            if (! $read && ! $operational && ! $entitlements->catalogWritable($active->tenant_id)) {
                return response()->json(['code' => $r->is('api/v1/catalog/*') ? 'product_catalog_inactive' : 'SUBSCRIPTION_INACTIVE', 'message' => 'Langganan berakhir. Perpanjang untuk melanjutkan transaksi baru.'], 403);
            }
        }

        return $next($r);
    }
}
