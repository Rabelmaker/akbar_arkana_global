<?php

namespace App\Domains\Tenancy;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActionPermissions
{
    public static function all(): array
    {
        $out = ['merchant.view', 'pos.use'];
        foreach (config('merchant_permissions') as $key => $module) {
            foreach ($module['actions'] as $action) {
                $out[] = $key.'.'.$action;
            }
        }

        return $out;
    }

    public static function legacy(string $name): array
    {
        $all = self::all();
        $prefixes = match ($name) {
            'catalog.manage' => ['products', 'product_stock', 'addons', 'ingredients', 'packaging', 'recipes', 'inventory', 'categories'],'products.categories.manage' => ['categories'],'staff.manage' => ['staff'],'roles.manage' => ['roles'],'merchant.settings.manage' => ['settings', 'ai', 'tables', 'customers', 'discounts', 'vouchers', 'cashflow', 'reports', 'loyalty'],'pos.use' => ['orders', 'customer_orders', 'shifts'],default => []
        };

        return array_values(array_filter($all, fn ($p) => in_array(explode('.', $p)[0], $prefixes, true) && ! ($name === 'pos.use' && $p === 'orders.refund')));
    }

    public static function required(Request $r): ?string
    {
        $route = $r->route();
        if (! $route) {
            return null;
        }
        $action = $route->getActionName();
        if (! str_starts_with($action, 'App\\Domains\\')) {
            return null;
        }
        $class = class_basename(explode('@', $action)[0]);
        $method = explode('@', $action)[1] ?? '__invoke';
        $read = $r->isMethod('GET') || $r->isMethod('HEAD');
        $crud = match ($method) {
            'index','show','assigned','options','qr','photo','proof','publicShow','selfShow','accountShow' => 'view','store','append','provision' => 'create','destroy','revoke','archive' => 'delete',default => 'update'
        };
        if ($class === 'Reservations') {
            return 'reservations.'.($method === 'settings' && ! $read ? 'settings' : ($read ? 'view' : ($method === 'create' ? 'create' : 'manage')));
        }
        if ($class === 'IngredientReceipts') {
            return $method === 'receive' ? 'inventory.create' : 'ingredients.'.($read ? 'view' : 'update');
        }
        if ($class === 'ProductSalesReport') {
            return $r->query('format') === 'csv' ? 'reports.export' : 'reports.view';
        }
        if ($class === 'Kitchen') {
            return 'kitchen.'.($method === 'ticket' ? 'print' : ($read ? 'view' : 'update'));
        }
        if ($class === 'StoreAssets') {
            return 'assets.'.($method === 'history' ? 'view' : ($method === 'save' ? ($route->parameter('asset') ? 'update' : 'create') : $crud));
        }
        if ($class === 'MasterData') {
            return ($route->parameter('resource') ?? 'recipes').'.'.$crud;
        }
        if ($class === 'ProductTransfer') {
            return 'products.'.match ($method) {
                'export' => 'export','template' => 'view',default => 'import'
            };
        }
        if ($class === 'ProductStock') {
            return 'product_stock.'.($read ? 'view' : 'update');
        }
        if ($class === 'Products') {
            return 'products.'.$crud;
        }
        if (in_array($class, ['ProductPhotos', 'ProductVariants', 'MerchantProducts'], true)) {
            return 'products.'.($read ? 'view' : 'update');
        }
        if ($class === 'AddonGroups') {
            return 'addons.'.$crud;
        }
        if ($class === 'ProductGallery') {
            return $method === 'order' ? 'orders.view' : 'products.view';
        }
        if ($class === 'VariantPhoto') {
            return 'products.update';
        }
        if ($class === 'ProductCategories') {
            return 'categories.'.($method === 'update' && $r->boolean('archived') ? 'delete' : $crud);
        }
        if ($class === 'InventoryChoices') {
            return 'products.view';
        }
        if ($class === 'InventoryMovements') {
            return 'inventory.'.($read ? 'view' : 'create');
        }
        if ($class === 'RecipeBooks') {
            return 'recipes.'.($read ? 'view' : 'update');
        }
        if ($class === 'Promotions') {
            return ($route->parameter('kind') ?? 'vouchers').'.'.($method === 'products' ? 'view' : $crud);
        }
        if ($class === 'SalesReports') {
            return $method === 'dashboard' ? 'merchant.view' : ('reports.'.($r->query('format') === 'csv' ? 'export' : 'view'));
        }
        if ($class === 'CashEntries') {
            return 'cashflow.'.($method === 'void' ? 'delete' : $crud);
        }
        if ($class === 'CashShifts') {
            return 'shifts.'.($method === 'close' ? 'close' : $crud);
        }
        if ($class === 'CustomerOrders') {
            return 'orders.'.match ($method) {
                'accept' => 'update','reject' => 'cancel',default => 'view'
            };
        }
        if ($class === 'PosSales') {
            return match ($method) {
                'catalog','lookups','quote','checkout' => 'pos.use','index','show' => 'orders.view','pay' => 'orders.pay','reverse' => (in_array(DB::table('sales_orders')->where('merchant_id', $route->parameter('merchant'))->where('id', $route->parameter('order'))->value('payment_status'), ['paid', 'refunded'], true) ? 'orders.refund' : 'orders.cancel'),'status' => 'orders.update',default => null
            };
        }
        if ($class === 'QrisPayments') {
            return 'orders.'.($read ? 'view' : 'verify');
        }
        if ($class === 'SplitPayments') {
            return match ($method) {
                'splitStaff' => 'orders.split','pay' => 'orders.pay','proof' => 'orders.view',default => null
            };
        }
        if ($class === 'SaleBill' && $method === 'show') {
            return 'orders.view';
        }
        if (in_array($class, ['PublicMenus', 'UniversalMenu', 'TableMenus'], true)) {
            return in_array($method, ['index', 'qr'], true) ? 'tables.view' : (in_array($method, ['destroy', 'revoke'], true) ? 'tables.delete' : 'tables.create');
        }
        if ($class === 'LoyaltyApi') {
            return match ($method) {
                'settings' => 'loyalty.settings','register' => 'customers.create','restore' => 'customers.restore','adjust' => 'loyalty.adjust','revoke' => 'loyalty.revoke','redeem' => 'loyalty.redeem','attach' => 'orders.update',default => 'loyalty.view'
            };
        }
        if ($class === 'CustomerAccess' && $method === 'activation') {
            return 'customers.update';
        }
        if (in_array($class, ['MerchantProfile', 'BranchLogo', 'BranchPaymentQr', 'CheckoutSettings'], true)) {
            return 'settings.'.($read ? 'view' : 'update');
        }
        if ($class === 'AiSettings') {
            return 'ai.'.($read ? 'view' : 'update');
        }
        if ($class === 'MerchantRoles') {
            return 'roles.'.$crud;
        }
        if (in_array($class, ['StaffAccounts', 'MerchantMembers', 'MerchantInvitations'], true) && $method !== 'accept') {
            return 'staff.'.$crud;
        }

        return null;
    }

    public static function allows(Request $r, User $user, string $fallback): bool
    {
        $required = self::required($r);
        if ($user->checkPermissionTo($required ?? $fallback)) {
            return true;
        }
        foreach (['catalog.manage', 'products.categories.manage', 'merchant.settings.manage', 'roles.manage', 'staff.manage'] as $legacy) {
            if ($required && in_array($required, self::legacy($legacy), true) && $user->checkPermissionTo($legacy)) {
                return true;
            }
        }

        return false;
    }
}
