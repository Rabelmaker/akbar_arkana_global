<?php

use App\Domains\Ai\AiSettings;
use App\Domains\Ai\Translations;
use App\Domains\Ai\Waiter;
use App\Domains\Catalog\ProductPhotos;
use App\Domains\Operations\CustomerAccess;
use App\Domains\Operations\Kitchen;
use App\Domains\Operations\ProductGallery;
use App\Domains\Operations\SaleBill;
use App\Domains\Operations\SelfCheckout;
use App\Domains\Operations\SplitPayments;
use App\Domains\Platform\GatewayPayments;
use App\Domains\Platform\PublicSite;
use App\Domains\Tenancy\BranchLogo;
use App\Domains\Tenancy\BranchPaymentQr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/session/csrf', fn (Request $request) => response()->json(['csrf_token' => $request->session()->token()])->header('Cache-Control', 'private, no-store'))->middleware('throttle:120,1');

Route::get('/', [PublicSite::class, 'page'])->name('home');
Route::get('/pricing', [PublicSite::class, 'page']);
Route::get('/sitemap.xml', [PublicSite::class, 'sitemap']);
Route::get('/robots.txt', [PublicSite::class, 'robots']);
Route::get('/payment-result/{payment}', [GatewayPayments::class, 'result'])->whereUuid('payment');
foreach (['faq','refund','syarat-ketentuan','kontak'] as $infoPage) {
    Route::view('/'.$infoPage, 'public-info', ['page'=>$infoPage]);
}

Route::view('/subscription', 'app')->middleware('auth');
Route::get('/menu/{token}', fn () => response()->view('app')->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex, nofollow'))->where('token', '[a-f0-9]{64}');
Route::get('/order-status/{token}', fn () => response()->view('app')->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex, nofollow'))->where('token', '[a-f0-9]{64}');
Route::view('/customer-orders', 'app')->middleware('auth');
Route::view('/customer-menu', 'app')->middleware('auth');

Route::middleware(app()->isLocal() ? [] : ['auth'])->group(function () {
    Route::view('/dashboard', 'app')->name('dashboard');
    Route::view('/{path}', 'app')->where('path', 'products(?:/new|/import|/[0-9]+/edit)?|categories|subcategories|add-ons|roles|merchant/settings|pos|orders|tables|ingredients|recipes|packaging|customers|shifts|cashflow|discounts|vouchers|reports');
});
require __DIR__.'/settings.php';
Route::get('/onboarding', function (Request $request) {
    if ($request->user()->account_type === 'marketing') return redirect('/marketing');
    $hasMerchant = DB::table('merchant_memberships')->where('user_id', $request->user()->getKey())->exists();

    if ($request->user()->is_platform_admin) {
        return to_route('platform.home');
    }

    return $hasMerchant ? to_route('dashboard') : view('app');
})->middleware('auth')->name('onboarding');

Route::view('/marketing', 'app')->middleware('auth');
Route::get('/platform', function (Request $request) {
    abort_unless($request->user()->is_platform_admin, 403);

    return view('app');
})->middleware('auth')->name('platform.home');
Route::get('/platform/{section}', function (Request $request) {
    abort_unless($request->user()->is_platform_admin, 403);

    return view('app');
})->whereIn('section', ['stores','health','accounts','sessions','reconciliation','tenants', 'plans', 'history', 'reports', 'cashflow', 'branches', 'referrals', 'overview', 'security', 'ai', 'seo', 'trial', 'maintenance', 'announcements', 'audit', 'sandbox', 'payments'])->middleware('auth');
Route::get('/platform/branches/{branch}/admins', function (Request $request) {
    abort_unless($request->user()->is_platform_admin, 403);

    return view('app');
})->whereNumber('branch')->middleware('auth');

Route::view('/staff', 'app')->middleware('auth');
Route::view('/invite', 'app');

Route::redirect('/merchants', '/merchant/settings')->middleware('auth');
Route::get('/branch-payment-qr/{merchant}/{key}', [BranchPaymentQr::class, 'show'])->whereNumber('merchant')->whereUuid('key')->middleware('auth');

Route::get('/catalog-media/{merchant}/{product}/{key}/{size}', [ProductPhotos::class, 'show'])
    ->whereNumber(['merchant', 'product'])->whereUuid('key')->whereIn('size', ['large', 'thumb'])->middleware('auth');

Route::get('/branch-logo/{merchant}/{key}', [BranchLogo::class, 'show'])->whereNumber('merchant')->whereUuid('key')->middleware('auth');

Route::get('/bills/{merchant}/{order}', [SaleBill::class, 'show'])->whereNumber(['merchant', 'order'])->middleware('auth');
Route::get('/customer-bill/{token}', [SaleBill::class, 'publicShow'])->where('token', '[a-f0-9]{64}');

Route::prefix('/api/v1/customer/{token}')->where(['token' => '[a-f0-9]{64}'])->group(function () {
    Route::get('/session', [CustomerAccess::class, 'session']);
    Route::post('/register', [CustomerAccess::class, 'register'])->middleware('throttle:10,1,customer-register:');
    Route::post('/login', [CustomerAccess::class, 'login'])->middleware('throttle:30,1,customer-pin-login:');
    Route::post('/logout', [CustomerAccess::class, 'logout']);
    Route::get('/wallet', [CustomerAccess::class, 'wallet']);
    Route::post('/redeem', [CustomerAccess::class, 'redeem'])->middleware('throttle:20,1,customer-redeem:');
});
Route::view('/customer-access/{token}', 'app')->where('token', '[a-f0-9]{64}');
Route::post('/api/v1/customer-access/{token}', [CustomerAccess::class, 'activate'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1,customer-pin-activate:');

Route::view('/self-order/{token}', 'app')->where('token', '[a-f0-9]{64}');
Route::view('/pay-part/{token}', 'app')->where('token', '[a-f0-9]{64}');
Route::post('/api/v1/menu/{token}/quote', [SelfCheckout::class, 'quote'])->where('token', '[a-f0-9]{64}')->middleware('throttle:60,1,customer-quote:');
Route::post('/api/v1/menu/{token}/checkout', [SelfCheckout::class, 'checkout'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1,customer-checkout:');
Route::get('/api/v1/customer/{token}/orders', [SelfCheckout::class, 'mine'])->where('token', '[a-f0-9]{64}');
Route::get('/api/v1/self-order/{token}', [SplitPayments::class, 'track'])->where('token', '[a-f0-9]{64}')->middleware('throttle:120,1,self-order-status:');
Route::post('/api/v1/self-order/{token}/split', [SplitPayments::class, 'splitPublic'])->where('token', '[a-f0-9]{64}')->middleware('throttle:20,1,customer-split:');
Route::get('/api/v1/pay-part/{token}', [SplitPayments::class, 'part'])->where('token', '[a-f0-9]{64}');
Route::post('/api/v1/pay-part/{token}/begin', [SplitPayments::class, 'begin'])->where('token', '[a-f0-9]{64}')->middleware('throttle:20,1,customer-qris-begin:');
Route::post('/api/v1/pay-part/{token}/proof', [SplitPayments::class, 'upload'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1,customer-qris-proof:');
Route::get('/api/v1/pay-part/{token}/qr', [SplitPayments::class, 'image'])->where('token', '[a-f0-9]{64}');

Route::get('/self-bill/{token}', [SaleBill::class, 'selfShow'])->where('token', '[a-f0-9]{64}');

Route::view('/customer-order/{token}/{order}', 'app')->where('token', '[a-f0-9]{64}')->whereNumber('order');
Route::get('/api/v1/customer/{token}/orders/{order}', [SelfCheckout::class, 'detail'])->where('token', '[a-f0-9]{64}')->whereNumber('order');
Route::get('/customer-receipt/{token}/{order}', [SaleBill::class, 'accountShow'])->where('token', '[a-f0-9]{64}')->whereNumber('order');

Route::get('/api/v1/menu/{token}/ai', [Waiter::class, 'status'])->where('token', '[a-f0-9]{64}');
Route::post('/api/v1/menu/{token}/ai/waiter', [Waiter::class, 'chat'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1,ai-waiter:');
Route::get('/api/v1/ai/{merchant}/settings', [AiSettings::class, 'show'])->whereNumber('merchant')->middleware('auth');
Route::put('/api/v1/ai/{merchant}/settings', [AiSettings::class, 'save'])->whereNumber('merchant')->middleware('auth');

Route::post('/api/v1/menu/{token}/ai/translations', [Translations::class, 'translate'])->where('token', '[a-f0-9]{64}')->middleware('throttle:10,1,ai-translations:');

foreach ([
    '/api/v1/menu/{token}/gallery/{product}' => 'menu',
    '/api/v1/self-order/{token}/gallery/{product}' => 'tracking',
    '/api/v1/customer/{token}/orders/{order}/gallery/{product}' => 'account',
] as $path => $method) {
    Route::get($path, [ProductGallery::class, $method])->where('token', '[a-f0-9]{64}')->whereNumber(['product', 'order']);
    Route::get($path.'/media/{key}/{size}', [ProductGallery::class, $method])->where('token', '[a-f0-9]{64}')->whereUuid('key')->whereIn('size', ['large', 'thumb'])->whereNumber(['product', 'order']);
}

Route::middleware('auth')->group(function () {
    foreach (['/api/v1/product-gallery/{merchant}/{product}' => 'staff', '/api/v1/orders/{merchant}/{order}/gallery/{product}' => 'order'] as $path => $method) {
        Route::get($path, [ProductGallery::class, $method])->whereNumber(['merchant', 'product', 'order']);
        Route::get($path.'/media/{key}/{size}', [ProductGallery::class, $method])->whereNumber(['merchant', 'product', 'order'])->whereUuid('key')->whereIn('size', ['large', 'thumb']);
    }
});

Route::get('/kitchen-ticket/{merchant}/{order}', [Kitchen::class, 'ticket'])->middleware('auth')->whereNumber(['merchant', 'order']);
Route::view('/kitchen', 'app')->middleware('auth');
Route::view('/assets', 'app')->middleware('auth');

Route::view('/reservations', 'app')->middleware('auth');
