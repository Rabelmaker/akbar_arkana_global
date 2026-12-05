<?php

use App\Domains\Tenancy\MerchantAccess;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}
function branchAdminFixture(int $merchant): User
{
    $user = User::factory()->create(['assigned_merchant_id' => $merchant]);
    $tenant = DB::table('merchants')->where('id', $merchant)->value('tenant_id');
    DB::table('merchant_memberships')->insert(['tenant_id' => $tenant, 'merchant_id' => $merchant, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    app(MerchantAccess::class)->provision($user, $merchant, 'admin');

    return $user;
}

// Explicit fixture configuration for products that do not require packaging.
function noPackagingFixture(): array
{
    return ['packaging' => [['fulfillment' => 'dine_in', 'inventory_item_id' => null, 'quantity' => '1'], ['fulfillment' => 'takeaway', 'inventory_item_id' => null, 'quantity' => '1']]];
}

function fulfillmentFixture(?int $dine, ?int $take, bool $included = true): array
{
    return [['fulfillment' => 'dine_in', 'inventory_item_id' => $dine, 'quantity' => '1', 'price_included' => $included], ['fulfillment' => 'takeaway', 'inventory_item_id' => $take, 'quantity' => '1', 'price_included' => $included]];
}
