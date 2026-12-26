<?php

use App\Domains\Catalog\AddonGroups;
use App\Domains\Catalog\InventoryChoices;
use App\Domains\Catalog\MerchantProducts;
use App\Domains\Catalog\ProductCategories;
use App\Domains\Catalog\ProductPhotos;
use App\Domains\Catalog\Products;
use App\Domains\Catalog\ProductStock;
use App\Domains\Catalog\ProductTransfer;
use App\Domains\Catalog\ProductVariants;
use App\Domains\Catalog\VariantPhoto;
use App\Domains\Operations\CashAccess;
use App\Domains\Operations\CashEntries;
use App\Domains\Operations\CashShifts;
use App\Domains\Operations\CheckoutSettings;
use App\Domains\Operations\CustomerAccess;
use App\Domains\Operations\CustomerOrders;
use App\Domains\Operations\IngredientReceipts;
use App\Domains\Operations\InventoryMovements;
use App\Domains\Operations\Kitchen;
use App\Domains\Operations\LoyaltyApi;
use App\Domains\Operations\MasterData;
use App\Domains\Operations\OrderNotifications;
use App\Domains\Operations\PosSales;
use App\Domains\Operations\ProductSalesReport;
use App\Domains\Operations\Promotions;
use App\Domains\Operations\PublicMenus;
use App\Domains\Operations\QrisPayments;
use App\Domains\Operations\RecipeBooks;
use App\Domains\Operations\Reservations;
use App\Domains\Operations\SalesReports;
use App\Domains\Operations\SplitPayments;
use App\Domains\Operations\StoreAssets;
use App\Domains\Operations\StoreGuide;
use App\Domains\Operations\TableMenus;
use App\Domains\Operations\UniversalMenu;
use App\Domains\Platform\Billing;
use App\Domains\Platform\DeleteRecord;
use App\Domains\Platform\GatewayPayments;
use App\Domains\Platform\PlatformControl;
use App\Domains\Platform\PlatformOperations;
use App\Domains\Platform\Sandbox;
use App\Domains\Platform\SecurityCenter;
use App\Domains\Platform\StoreAccounts;
use App\Domains\Subscription\PersonalReferral;
use App\Domains\Subscription\PlatformCashflow;
use App\Domains\Subscription\PlatformReferrals;
use App\Domains\Subscription\PlatformSubscriptionReports;
use App\Domains\Subscription\PlatformSubscriptions;
use App\Domains\Subscription\SubscriptionPreview;
use App\Domains\Subscription\SubscriptionReversals;
use App\Domains\Tenancy\AdministrativeRegions;
use App\Domains\Tenancy\BranchLogo;
use App\Domains\Tenancy\BranchPaymentQr;
use App\Domains\Tenancy\MerchantContext;
use App\Domains\Tenancy\MerchantInvitations;
use App\Domains\Tenancy\MerchantMembers;
use App\Domains\Tenancy\MerchantProfile;
use App\Domains\Tenancy\MerchantRoles;
use App\Domains\Tenancy\OnboardTenant;
use App\Domains\Tenancy\PlatformBranchAdmins;
use App\Domains\Tenancy\PlatformBranches;
use App\Domains\Tenancy\StaffAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

Route::get('/v1/session', fn (Request $request) => $request->user()->only('id', 'name', 'email', 'account_type', 'is_platform_admin'))
    ->middleware('auth:sanctum');

Route::get('/v1/account/security', function (Request $request) {
    $available = Features::enabled(Features::twoFactorAuthentication());
    $user = $request->user();

    return response()->json([
        'available' => $available,
        'enabled' => $available && $user->hasEnabledTwoFactorAuthentication(),
        'pending' => $available && ! $user->hasEnabledTwoFactorAuthentication() && filled($user->two_factor_secret),
    ])->header('Cache-Control', 'private, no-store');
})->middleware('auth:sanctum');

Route::get('/v1/platform/tenants/{tenant}/preview', [SubscriptionPreview::class, 'show'])->middleware('auth:sanctum')->whereNumber('tenant');
Route::delete('/v1/platform/records/{resource}/{record}', DeleteRecord::class)->middleware('auth:sanctum')->whereNumber('record');
Route::get('/v1/platform/stores', [StoreAccounts::class, 'index'])->middleware('auth:sanctum');
Route::put('/v1/platform/users/{user}', [StoreAccounts::class, 'update'])->middleware('auth:sanctum')->whereNumber('user');
Route::get('/v1/referral', [PersonalReferral::class, 'show'])->middleware('auth:sanctum');
Route::post('/v1/onboarding', OnboardTenant::class)->middleware('auth:sanctum');
Route::get('/v1/menu/{token}', [PublicMenus::class, 'show'])->where('token', '[a-f0-9]{64}')->middleware('throttle:120,1,public-menu:');
Route::post('/v1/menu/{token}/orders', [CustomerOrders::class, 'submit'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1,customer-order-submit:');
Route::get('/v1/customer-order-status/{token}', [CustomerOrders::class, 'track'])->where('token', '[a-f0-9]{64}')->middleware('throttle:120,1,customer-order-status:');
Route::get('/v1/menu/{token}/photos/{product}', [PublicMenus::class, 'photo'])->where('token', '[a-f0-9]{64}')->whereNumber('product')->middleware('throttle:240,1,public-photo:');

Route::post('/v1/customer-order-status/{token}/qris', [QrisPayments::class, 'begin'])->where('token', '[a-f0-9]{64}')->middleware('throttle:20,1,legacy-qris-begin:');
Route::post('/v1/customer-order-status/{token}/proof', [QrisPayments::class, 'upload'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1,legacy-qris-proof:');
Route::get('/v1/customer-order-status/{token}/qr', [QrisPayments::class, 'qr'])->where('token', '[a-f0-9]{64}')->middleware('throttle:120,1,legacy-qris-image:');
Route::middleware(['auth:sanctum'])->group(function (): void {
    Route::prefix('/v1/customer-orders/{merchant}')->whereNumber('merchant')->group(function (): void {
        Route::get('/', [CustomerOrders::class, 'index']);
        Route::get('/{customerOrder}', [CustomerOrders::class, 'show'])->whereNumber('customerOrder');
        Route::post('/{customerOrder}/accept', [CustomerOrders::class, 'accept'])->whereNumber('customerOrder');
        Route::post('/{customerOrder}/reject', [CustomerOrders::class, 'reject'])->whereNumber('customerOrder');
    });
    Route::post('/v1/table-menus/{merchant}', [TableMenus::class, 'provision'])->whereNumber('merchant');
    Route::post('/v1/menu-links/{merchant}/universal', [UniversalMenu::class, 'provision'])->whereNumber('merchant');
    Route::get('/v1/menu-links/{merchant}', [PublicMenus::class, 'index'])->whereNumber('merchant');
    Route::post('/v1/menu-links/{merchant}', [PublicMenus::class, 'store'])->whereNumber('merchant');
    Route::delete('/v1/menu-links/{merchant}/{link}', [PublicMenus::class, 'destroy'])->whereNumber(['merchant', 'link']);
    Route::post('/v1/menu-links/{merchant}/{link}/revoke', [PublicMenus::class, 'revoke'])->whereNumber(['merchant', 'link']);
    Route::get('/v1/menu-links/{merchant}/{link}/qr', [PublicMenus::class, 'qr'])->whereNumber(['merchant', 'link']);
    Route::prefix('/v1/loyalty/{merchant}')->whereNumber('merchant')->group(function () {
        Route::match(['get', 'put'], '/settings', [LoyaltyApi::class, 'settings']);
        Route::get('/lookup', [LoyaltyApi::class, 'lookup'])->middleware('throttle:120,1,loyalty-phone-lookup:');
        Route::post('/customers', [LoyaltyApi::class, 'register']);
        Route::get('/rewards', [LoyaltyApi::class, 'rewards']);
        Route::get('/customers/{customer}', [LoyaltyApi::class, 'show'])->whereNumber('customer');
        Route::get('/customers/{customer}/entries', [LoyaltyApi::class, 'entries'])->whereNumber('customer');
        Route::post('/customers/{customer}/redemptions', [LoyaltyApi::class, 'redeem'])->whereNumber('customer');
        Route::post('/customers/{customer}/adjustments', [LoyaltyApi::class, 'adjust'])->whereNumber('customer');
        Route::post('/customers/{customer}/restore', [LoyaltyApi::class, 'restore'])->whereNumber('customer');
        Route::post('/vouchers/{voucher}/revoke', [LoyaltyApi::class, 'revoke'])->whereNumber('voucher');
        Route::post('/orders/{order}/customer', [LoyaltyApi::class, 'attach'])->whereNumber('order');
    });
    Route::get('/v1/insights/{merchant}/dashboard', [SalesReports::class, 'dashboard'])->whereNumber('merchant');
    Route::get('/v1/insights/{merchant}/taxes', [SalesReports::class, 'taxes'])->whereNumber('merchant');
    Route::get('/v1/insights/{merchant}/reports', [SalesReports::class, 'index'])->whereNumber('merchant');
    Route::prefix('/v1/promotions/{merchant}/{kind}')->whereNumber('merchant')->whereIn('kind', ['discounts', 'vouchers'])->group(function (): void {
        Route::get('/', [Promotions::class, 'index']);
        Route::get('/products', [Promotions::class, 'products']);
        Route::delete('/{promotion}', [Promotions::class, 'destroy'])->whereNumber('promotion');
        Route::post('/', [Promotions::class, 'store']);
        Route::put('/{promotion}', [Promotions::class, 'update'])->whereNumber('promotion');
        Route::patch('/{promotion}/archive', [Promotions::class, 'archive'])->whereNumber('promotion');
    });
    Route::prefix('/v1/pos/{merchant}')->whereNumber('merchant')->group(function (): void {
        Route::get('/catalog', [PosSales::class, 'catalog']);
        Route::get('/lookups', [PosSales::class, 'lookups']);
        Route::post('/checkout', [PosSales::class, 'checkout']);
        Route::post('/quote', [PosSales::class, 'quote']);
        Route::get('/orders', [PosSales::class, 'index']);
        Route::get('/orders/{order}/proof', [QrisPayments::class, 'proof'])->whereNumber('order');
        Route::post('/orders/{order}/proof-review', [QrisPayments::class, 'review'])->whereNumber('order');
        Route::post('/orders/{order}/split', [SplitPayments::class, 'splitStaff'])->whereNumber('order');
        Route::post('/orders/{order}/parts/{part}/pay', [SplitPayments::class, 'pay'])->whereNumber(['order', 'part']);
        Route::get('/orders/{order}/parts/{part}/proof', [SplitPayments::class, 'proof'])->whereNumber(['order', 'part']);
        Route::get('/orders/{order}', [PosSales::class, 'show'])->whereNumber('order');
        Route::post('/orders/{order}/pay', [PosSales::class, 'pay'])->whereNumber('order');
        Route::post('/orders/{order}/status', [PosSales::class, 'status'])->whereNumber('order');
        Route::post('/orders/{order}/reverse', [PosSales::class, 'reverse'])->whereNumber('order');
    });
    Route::prefix('/v1/cash/{merchant}')->whereNumber('merchant')->group(function (): void {
        Route::get('/shifts', [CashShifts::class, 'index']);
        Route::post('/shifts', [CashShifts::class, 'store']);
        Route::get('/shifts/{shift}', [CashShifts::class, 'show'])->whereNumber('shift');
        Route::post('/shifts/{shift}/close', [CashShifts::class, 'close'])->whereNumber('shift');
        Route::get('/entries', [CashEntries::class, 'index']);
        Route::post('/entries', [CashEntries::class, 'store']);
        Route::put('/entries/{entry}', [CashEntries::class, 'update'])->whereNumber('entry');
        Route::post('/entries/{entry}/void', [CashEntries::class, 'void'])->whereNumber('entry');
    });
    Route::prefix('/v1/operations/{merchant}')->whereNumber('merchant')->group(function (): void {
        Route::get('/inventory/{item}/movements', [InventoryMovements::class, 'index'])->whereNumber('item');
        Route::post('/inventory/{item}/movements', [InventoryMovements::class, 'store'])->whereNumber('item');
        Route::get('/recipe-options', [MasterData::class, 'options']);
        Route::post('/recipe-preview', [RecipeBooks::class, 'preview']);
        Route::get('/recipe-books', [RecipeBooks::class, 'index']);
        Route::get('/recipe-books/{product}', [RecipeBooks::class, 'show'])->whereNumber('product');
        Route::put('/recipe-books/{product}', [RecipeBooks::class, 'save'])->whereNumber('product');
        Route::get('/{resource}', [MasterData::class, 'index']);
        Route::post('/{resource}', [MasterData::class, 'store']);
        Route::delete('/{resource}/{record}', [MasterData::class, 'destroy'])->whereNumber('record');
        Route::put('/{resource}/{record}', [MasterData::class, 'update'])->whereNumber('record');
        Route::patch('/{resource}/{record}/archive', [MasterData::class, 'archive'])->whereNumber('record');
    });
    Route::get('/v1/catalog/{merchant}/product-csv/template', [ProductTransfer::class, 'template'])->whereNumber('merchant');
    Route::get('/v1/catalog/{merchant}/product-csv/export', [ProductTransfer::class, 'export'])->whereNumber('merchant');
    Route::post('/v1/catalog/{merchant}/product-csv/preview', [ProductTransfer::class, 'preview'])->whereNumber('merchant')->middleware('throttle:20,1');
    Route::post('/v1/catalog/{merchant}/product-csv/import', [ProductTransfer::class, 'import'])->whereNumber('merchant')->middleware('throttle:10,1');
    Route::get('/v1/catalog/{merchant}/inventory-options', InventoryChoices::class)->whereNumber('merchant');
    Route::get('/v1/catalog/{merchant}/products', [Products::class, 'index'])->whereNumber('merchant');
    Route::post('/v1/catalog/{merchant}/products', [Products::class, 'store'])->whereNumber('merchant');
    Route::get('/v1/catalog/{merchant}/products/{product}', [Products::class, 'show'])->whereNumber(['merchant', 'product']);
    Route::delete('/v1/catalog/{merchant}/products/{product}', [Products::class, 'destroy'])->whereNumber(['merchant', 'product']);
    Route::put('/v1/catalog/{merchant}/products/{product}', [Products::class, 'update'])->whereNumber(['merchant', 'product']);
    Route::get('/v1/catalog/{merchant}/products/{product}/stock', [ProductStock::class, 'show'])->whereNumber(['merchant', 'product']);
    Route::put('/v1/catalog/{merchant}/products/{product}/stock/minimum', [ProductStock::class, 'minimum'])->whereNumber(['merchant', 'product']);
    Route::post('/v1/catalog/{merchant}/products/{product}/stock', [ProductStock::class, 'adjust'])->whereNumber(['merchant', 'product']);
    Route::get('/v1/catalog/{merchant}/products/{product}/photos', [ProductPhotos::class, 'index'])->whereNumber(['merchant', 'product']);
    Route::post('/v1/catalog/{merchant}/products/{product}/photos', [ProductPhotos::class, 'append'])
        ->whereNumber(['merchant', 'product'])->middleware('throttle:20,1');
    Route::put('/v1/catalog/{merchant}/products/{product}/photos/{key}/primary', [ProductPhotos::class, 'setPrimary'])
        ->whereNumber(['merchant', 'product'])->whereUuid('key');
    Route::delete('/v1/catalog/{merchant}/products/{product}/photos/{key}', [ProductPhotos::class, 'destroy'])
        ->whereNumber(['merchant', 'product'])->whereUuid('key');
    Route::post('/v1/catalog/{merchant}/products/{product}/photo', [ProductPhotos::class, 'store'])->whereNumber(['merchant', 'product'])->middleware('throttle:20,1');
    Route::delete('/v1/catalog/{merchant}/products/{product}/photo', [ProductPhotos::class, 'destroy'])->whereNumber(['merchant', 'product']);
    Route::get('/v1/catalog/{merchant}/products/{product}/variants', [ProductVariants::class, 'index'])->whereNumber(['merchant', 'product']);
    Route::post('/v1/catalog/{merchant}/products/{product}/variants', [ProductVariants::class, 'store'])->whereNumber(['merchant', 'product']);
    Route::put('/v1/catalog/{merchant}/products/{product}/variants/{variant}', [ProductVariants::class, 'update'])->whereNumber(['merchant', 'product', 'variant']);
    Route::put('/v1/catalog/{merchant}/products/{product}/branch', [MerchantProducts::class, 'update'])->whereNumber(['merchant', 'product']);
    Route::get('/v1/catalog/{merchant}/addon-groups', [AddonGroups::class, 'index'])->whereNumber('merchant');
    Route::post('/v1/catalog/{merchant}/addon-groups', [AddonGroups::class, 'store'])->whereNumber('merchant');
    Route::delete('/v1/catalog/{merchant}/addon-groups/{group}', [AddonGroups::class, 'destroy'])->whereNumber(['merchant', 'group']);
    Route::delete('/v1/catalog/{merchant}/addon-groups/{group}/options/{option}', [AddonGroups::class, 'destroy'])->whereNumber(['merchant', 'group', 'option']);
    Route::put('/v1/catalog/{merchant}/addon-groups/{group}', [AddonGroups::class, 'update'])->whereNumber(['merchant', 'group']);
    Route::get('/v1/catalog/{merchant}/products/{product}/addon-groups', [AddonGroups::class, 'assigned'])->whereNumber(['merchant', 'product']);
    Route::put('/v1/catalog/{merchant}/products/{product}/addon-groups', [AddonGroups::class, 'assign'])->whereNumber(['merchant', 'product']);
    Route::get('/v1/catalog/{merchant}/categories', [ProductCategories::class, 'index'])->whereNumber('merchant');
    Route::post('/v1/catalog/{merchant}/categories', [ProductCategories::class, 'store'])->whereNumber('merchant');
    Route::put('/v1/catalog/{merchant}/categories/{category}', [ProductCategories::class, 'update'])->whereNumber(['merchant', 'category']);
    Route::delete('/v1/catalog/{merchant}/categories/{category}', [ProductCategories::class, 'destroy'])->whereNumber(['merchant', 'category']);
    Route::match(['get', 'put'], '/v1/checkout-settings/{merchant}', CheckoutSettings::class)->whereNumber('merchant');
    Route::post('/v1/loyalty/{merchant}/customers/{customer}/pin-activation', [CustomerAccess::class, 'activation'])->whereNumber(['merchant', 'customer'])->middleware('throttle:10,1,customer-pin-invitation:');
    Route::get('/v1/merchant-profile', [MerchantProfile::class, 'show']);
    Route::get('/v1/regions', AdministrativeRegions::class);
    Route::post('/v1/merchant-profile/{merchant}/logo', [BranchLogo::class, 'store'])->whereNumber('merchant')->middleware('throttle:20,1');
    Route::delete('/v1/merchant-profile/{merchant}/logo', [BranchLogo::class, 'destroy'])->whereNumber('merchant');
    Route::post('/v1/merchant-profile/{merchant}/payment-qr', [BranchPaymentQr::class, 'store'])->whereNumber('merchant')->middleware('throttle:20,1');
    Route::delete('/v1/merchant-profile/{merchant}/payment-qr', [BranchPaymentQr::class, 'destroy'])->whereNumber('merchant');
    Route::put('/v1/merchant-profile/{merchant}', [MerchantProfile::class, 'update'])->whereNumber('merchant');
    Route::get('/v1/merchant-context', [MerchantContext::class, 'show']);
    Route::put('/v1/merchant-context', [MerchantContext::class, 'update']);
    Route::get('/v1/merchant-roles', [MerchantRoles::class, 'index']);
    Route::post('/v1/merchant-roles', [MerchantRoles::class, 'store']);
    Route::put('/v1/merchant-roles/{role}', [MerchantRoles::class, 'update'])->whereNumber('role');
    Route::delete('/v1/merchant-roles/{role}', [MerchantRoles::class, 'destroy'])->whereNumber('role');
    Route::get('/v1/merchant-members', [MerchantMembers::class, 'index']);
    Route::put('/v1/merchant-members/{member}', [MerchantMembers::class, 'update'])->whereNumber('member');
    Route::delete('/v1/merchant-members/{member}', [MerchantMembers::class, 'destroy'])->whereNumber('member');
    Route::get('/v1/merchant-invitations', [MerchantInvitations::class, 'index']);
    Route::post('/v1/staff-accounts', [StaffAccounts::class, 'store'])->middleware('throttle:20,1,staff-create:');
    Route::post('/v1/merchant-invitations', [MerchantInvitations::class, 'store'])->middleware('throttle:20,1');
    Route::post('/v1/merchant-invitations/accept', [MerchantInvitations::class, 'accept'])->middleware('throttle:20,1');
    Route::post('/v1/platform/security/search', [SecurityCenter::class, 'index']);
    Route::get('/v1/platform/security', [SecurityCenter::class, 'index']);
    Route::get('/v1/platform/security/{event}', [SecurityCenter::class, 'detail'])->whereNumber('event');
    Route::post('/v1/platform/security/{event}', [SecurityCenter::class, 'act'])->whereNumber('event');
    Route::get('/v1/platform/session', function (Request $request) {
        abort_unless($request->user()->is_platform_admin, 403);

        $available = Features::enabled(Features::twoFactorAuthentication());

        return [
            ...$request->user()->only('id', 'name', 'email', 'account_type'),
            'can_manage_two_factor' => $available,
            ...($available ? ['two_factor' => $request->user()->hasEnabledTwoFactorAuthentication(), 'required' => false] : []),
        ];
    });
    Route::get('/v1/platform/plans', [PlatformSubscriptions::class, 'plans']);
    Route::post('/v1/platform/plans', [PlatformSubscriptions::class, 'savePlan']);
    Route::put('/v1/platform/plans/{plan}', [PlatformSubscriptions::class, 'savePlan'])->whereNumber('plan');
    Route::post('/v1/platform/plans/{plan}/archive', [PlatformSubscriptions::class, 'archivePlan'])->whereNumber('plan');
    Route::get('/v1/platform/tenants', [PlatformSubscriptions::class, 'tenants']);
    Route::post('/v1/platform/tenants/{tenant}/activate', [PlatformSubscriptions::class, 'activate'])->whereNumber('tenant')->middleware('throttle:30,1');
    Route::get('/v1/platform/subscription-history', [PlatformSubscriptions::class, 'history']);
    Route::get('/v1/platform/subscription-payments/{payment}/reversal-preview', [SubscriptionReversals::class, 'preview'])->whereNumber('payment');
    Route::post('/v1/platform/subscription-payments/{payment}/reverse', [SubscriptionReversals::class, 'reverse'])->whereNumber('payment')->middleware('throttle:30,1');
    Route::get('/v1/platform/referrals', [PlatformReferrals::class, 'codes']);
    Route::post('/v1/platform/referrals', [PlatformReferrals::class, 'save']);
    Route::put('/v1/platform/referrals/{code}', [PlatformReferrals::class, 'save'])->whereNumber('code');
    Route::post('/v1/platform/referrals/{code}/archive', [PlatformReferrals::class, 'archive'])->whereNumber('code');
    Route::get('/v1/platform/referrals/{code}/detail', [PlatformReferrals::class, 'detail'])->whereNumber('code');
    Route::get('/v1/platform/referral-commissions', [PlatformReferrals::class, 'commissions']);
    Route::post('/v1/platform/referral-commissions/{commission}/payout', [PlatformReferrals::class, 'payout'])->whereNumber('commission')->middleware('throttle:30,1');
    Route::post('/v1/platform/referral-commissions/{commission}/void', [PlatformReferrals::class, 'void'])->whereNumber('commission');
    Route::get('/v1/platform/branches', [PlatformBranches::class, 'index']);
    Route::post('/v1/platform/branches', [PlatformBranches::class, 'save']);
    Route::put('/v1/platform/branches/{branch}', [PlatformBranches::class, 'save'])->whereNumber('branch');
    Route::post('/v1/platform/branches/{branch}/archive', [PlatformBranches::class, 'archive'])->whereNumber('branch');
    Route::get('/v1/platform/branches/{branch}/history', [PlatformBranches::class, 'history'])->whereNumber('branch');
    Route::get('/v1/platform/branches/{branch}/admins', [PlatformBranchAdmins::class, 'index'])->whereNumber('branch');
    Route::put('/v1/platform/branches/{branch}/admins/{user}', fn () => abort(410, 'Kelola anggota melalui profil toko.'))->whereNumber(['branch', 'user']);
    Route::post('/v1/platform/branches/{branch}/admin-invitations', fn () => abort(410, 'Undangan admin tidak tersedia. Buat anggota toko.'))->whereNumber('branch')->middleware('throttle:30,1');
    Route::post('/v1/platform/branches/{branch}/admin-invitations/{invitation}/revoke', [PlatformBranchAdmins::class, 'revoke'])->whereNumber(['branch', 'invitation']);
    Route::get('/v1/platform/cashflow', [PlatformCashflow::class, 'index']);
    Route::post('/v1/platform/cashflow/entries', [PlatformCashflow::class, 'store']);
    Route::get('/v1/platform/cashflow/entries/{entry}', [PlatformCashflow::class, 'show'])->whereNumber('entry');
    Route::put('/v1/platform/cashflow/entries/{entry}', [PlatformCashflow::class, 'store'])->whereNumber('entry');
    Route::post('/v1/platform/cashflow/entries/{entry}/void', [PlatformCashflow::class, 'void'])->whereNumber('entry');
    Route::get('/v1/platform/subscription-report', [PlatformSubscriptionReports::class, 'show'])->middleware('throttle:60,1');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/v1/order-notifications/{merchant}', [OrderNotifications::class, 'index'])->whereNumber('merchant');
    Route::post('/v1/order-notifications/{merchant}/read', [OrderNotifications::class, 'read'])->whereNumber('merchant');
    Route::get('/v1/store-guide/{merchant}', [StoreGuide::class, 'show'])->whereNumber('merchant');
    Route::put('/v1/store-guide/{merchant}', [StoreGuide::class, 'save'])->whereNumber('merchant');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/v1/catalog/{merchant}/products/{product}/variants/{variant}/photo', [VariantPhoto::class, 'save'])->whereNumber(['merchant', 'product', 'variant']);
    Route::delete('/v1/catalog/{merchant}/products/{product}/variants/{variant}/photo', [VariantPhoto::class, 'destroy'])->whereNumber(['merchant', 'product', 'variant']);
});

Route::get('/v1/public/notices', [PlatformControl::class, 'notices']);
Route::get('/v1/gateway/qr/{payment}', [\App\Domains\Platform\IPaymu::class, 'qr'])->whereUuid('payment')->middleware('throttle:60,1');
Route::post('/v1/gateway/ipaymu', [\App\Domains\Platform\IPaymu::class, 'callback'])->middleware('throttle:240,1');
Route::post('/v1/gateway/webhook', [GatewayPayments::class, 'webhook'])->middleware('throttle:240,1');
Route::post('/v1/gateway/orders/{token}', [GatewayPayments::class, 'order'])->where('token', '[a-f0-9]{64}')->middleware('throttle:30,1');
Route::middleware('auth:sanctum')->group(function () {
    $control = PlatformControl::class;
    $operations = PlatformOperations::class;
    Route::get('/v1/platform/tenants/{tenant}/profile', [$operations, 'profile'])->whereNumber('tenant');
    Route::post('/v1/platform/tenants/{tenant}/suspend', [$operations, 'suspend'])->whereNumber('tenant')->middleware('throttle:10,1');
    foreach (['health', 'sessions', 'accounts', 'reconciliation', 'analytics'] as $resource) {
        Route::get('/v1/platform/'.$resource, [$operations, $resource]);
    }
    Route::post('/v1/platform/sessions/revoke', [$operations, 'revoke'])->middleware('throttle:10,1');
    Route::post('/v1/platform/accounts/assign', fn () => abort(410, 'Akun terikat pada satu toko.'))->middleware('throttle:10,1');
    Route::get('/v1/platform/dashboard', [$control, 'dashboard']);
    Route::get('/v1/platform/settings/{key}', [$control, 'show']);
    Route::put('/v1/platform/settings/{key}', [$control, 'save']);
    Route::get('/v1/platform/announcements', [$control, 'announcements']);
    Route::post('/v1/platform/announcements', [$control, 'saveAnnouncement']);
    Route::put('/v1/platform/announcements/{announcement}', [$control, 'saveAnnouncement'])->whereNumber('announcement');
    Route::get('/v1/platform/audit', [$control, 'audits']);
    Route::get('/v1/platform/ai-usage', [$control, 'usage']);
    Route::match(['GET', 'PUT'], '/v1/platform/ai-tenants/{tenant}', [$control, 'tenantAi'])->whereNumber('tenant');
    Route::put('/v1/platform/ai-overrides/{merchant}', [$control, 'override'])->whereNumber('merchant');
    Route::get('/v1/platform/payments', [Billing::class, 'payments']);
    Route::post('/v1/platform/payments/{payment}/reconcile', [Billing::class, 'reconcile'])->whereUuid('payment');
    foreach (['show' => 'get', 'create' => 'post'] as $action => $verb) {
        Route::$verb('/v1/platform/sandbox', [Sandbox::class, $action]);
    }
    foreach (['enter', 'reset', 'simulate'] as $action) {
        Route::post('/v1/platform/sandbox/'.$action, [Sandbox::class, $action]);
    }
    Route::get('/v1/billing', [Billing::class, 'show']);
    Route::post('/v1/billing/invoices', [Billing::class, 'buy'])->middleware('throttle:20,1');
    Route::post('/v1/billing/renewal-requests', [Billing::class, 'requestRenewal'])->middleware('throttle:5,1');
    Route::post('/v1/billing/account', [Billing::class, 'connect'])->middleware('throttle:5,1');
    Route::post('/v1/billing/account/refresh', [Billing::class, 'refreshAccount']);
    Route::post('/v1/billing/payments/{payment}/reconcile', [Billing::class, 'reconcile'])->whereUuid('payment');
});

Route::post('/v1/customer/{token}/pin', [CustomerAccess::class, 'changePin'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/v1/ingredients/{merchant}/{item}/valuation', [IngredientReceipts::class, 'show'])->whereNumber(['merchant', 'item']);
    Route::post('/v1/ingredients/{merchant}/{item}/conversions/preview', [IngredientReceipts::class, 'previewConversions'])->whereNumber(['merchant', 'item']);
    Route::put('/v1/ingredients/{merchant}/{item}/conversions', [IngredientReceipts::class, 'conversions'])->whereNumber(['merchant', 'item']);
    Route::post('/v1/ingredients/{merchant}/{item}/preview', [IngredientReceipts::class, 'preview'])->whereNumber(['merchant', 'item']);
    Route::post('/v1/ingredients/{merchant}/{item}/opening-value', [IngredientReceipts::class, 'openingValue'])->whereNumber(['merchant', 'item']);
    Route::post('/v1/ingredients/{merchant}/{item}/receipts', [IngredientReceipts::class, 'receive'])->whereNumber(['merchant', 'item']);
    Route::get('/v1/reservations/{merchant}/slots', [Reservations::class, 'staffAvailability'])->whereNumber('merchant');
    Route::get('/v1/reservations/{merchant}', [Reservations::class, 'index'])->whereNumber('merchant');
    Route::post('/v1/reservations/{merchant}', [Reservations::class, 'create'])->whereNumber('merchant');
    Route::get('/v1/reservations/{merchant}/settings', [Reservations::class, 'settings'])->whereNumber('merchant');
    Route::put('/v1/reservations/{merchant}/settings', [Reservations::class, 'settings'])->whereNumber('merchant');
    Route::get('/v1/reservations/{merchant}/{reservation}', [Reservations::class, 'detail'])->whereNumber(['merchant', 'reservation']);
    Route::put('/v1/reservations/{merchant}/{reservation}', [Reservations::class, 'update'])->whereNumber(['merchant', 'reservation']);
    Route::get('/v1/catalog-translations/{merchant}', function (Request $r, int $merchant) {
        $m = app(CashAccess::class)->merchant($r, $merchant, 'merchant.view');

        return response()->json(['texts' => DB::table('catalog_translations')->where('tenant_id', $m->tenant_id)->where('status', 'success')->pluck('translated_text', 'source_text')])->header('Cache-Control', 'private,no-store');
    })->whereNumber('merchant');
    Route::get('/v1/kitchen/{merchant}', [Kitchen::class, 'index'])->whereNumber('merchant');
    Route::put('/v1/kitchen/{merchant}/orders/{order}/lines/{line}/progress', [Kitchen::class, 'progress'])->whereNumber(['merchant', 'order', 'line']);
    Route::put('/v1/kitchen/{merchant}/orders/{order}/complete', [Kitchen::class, 'complete'])->whereNumber(['merchant', 'order']);
});

Route::get('/v1/realtime', function () {
    return ['key' => config('broadcasting.connections.reverb.key'), 'host' => config('broadcasting.public_reverb.host') ?? config('broadcasting.connections.reverb.options.host'), 'port' => config('broadcasting.public_reverb.port') ?? config('broadcasting.connections.reverb.options.port'), 'scheme' => config('broadcasting.public_reverb.scheme') ?? config('broadcasting.connections.reverb.options.scheme')];
})->middleware('auth:sanctum');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/v1/assets/{merchant}', [StoreAssets::class, 'index'])->whereNumber('merchant');
    Route::post('/v1/assets/{merchant}', [StoreAssets::class, 'save'])->whereNumber('merchant');
    Route::put('/v1/assets/{merchant}/{asset}', [StoreAssets::class, 'save'])->whereNumber(['merchant', 'asset']);
    Route::post('/v1/assets/{merchant}/{asset}/audit', [StoreAssets::class, 'audit'])->whereNumber(['merchant', 'asset']);
    Route::get('/v1/assets/{merchant}/{asset}/history', [StoreAssets::class, 'history'])->whereNumber(['merchant', 'asset']);
    Route::delete('/v1/assets/{merchant}/{asset}', [StoreAssets::class, 'destroy'])->whereNumber(['merchant', 'asset']);
});

Route::get('/v1/reports/{merchant}/products', [ProductSalesReport::class, 'index'])->middleware('auth:sanctum')->whereNumber('merchant');

Route::get('/v1/customer/{token}/reservation-availability', [Reservations::class, 'availability'])->middleware('throttle:60,1');
Route::match(['GET', 'POST'], '/v1/customer/{token}/reservations', [Reservations::class, 'customer'])->middleware('throttle:30,1');
Route::put('/v1/customer/{token}/reservations/{reservation}', [Reservations::class, 'cancel'])->whereNumber('reservation')->middleware('throttle:30,1');
