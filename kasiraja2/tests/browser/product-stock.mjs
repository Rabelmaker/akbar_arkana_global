import { chromium, expect } from '@playwright/test';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID();
const email = 'cash-qa-' + run + '@example.test';
const owner = 'Kasir QA ' + run;
const output = path.resolve('docs/screenshots/product-stock');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const failures = [];
page.on('pageerror', error => failures.push(error.message));

async function select(label, title) {
    await page.getByRole('dialog').locator('.v-select').filter({ hasText: label }).click();
    await page.getByRole('option', { name: title, exact: true }).click();
}

async function api(url, body, method = 'POST') {
    const result = await page.evaluate(async ({ url, body, method }) => {
        const response = await fetch(url, {
            method, headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        return { status: response.status, body: await response.json() };
    }, { url, body, method });
    expect(result.status, JSON.stringify(result.body)).toBeLessThan(300);
    return result.body;
}

try {
    await page.goto(base + '/register');
    await page.getByLabel('Nama', { exact: true }).fill(owner);
    await page.getByLabel('Email', { exact: true }).fill(email);
    const password = randomBytes(20).toString('hex') + '-QA';
    await page.getByLabel('Kata sandi', { exact: true }).fill(password);
    await page.getByLabel('Konfirmasi kata sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Buat akun KasirAja', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Siapkan bisnis Anda' })).toBeVisible();
    await page.getByLabel('Nama bisnis', { exact: true }).fill('Cash Desk QA ' + run);
    await page.getByLabel('Nama merchant', { exact: true }).fill('Cabang Sintetis QA');
    await page.getByRole('button', { name: 'Buat merchant', exact: true }).click();
    await expect(page).toHaveURL(base + '/dashboard');




    page.on('console', message => { if (/Failed to resolve component/.test(message.text())) failures.push(message.text()); });
    const dialog = page.getByRole('dialog').filter({ has: page.locator('form') }).last();
    async function stockAction(name) { await page.goto(base + '/products'); await page.waitForLoadState('networkidle'); if (page.viewportSize().width < 960) await page.locator('.v-expansion-panel-title:visible').filter({ hasText: name }).first().click(); await page.getByRole('button', { name: 'Kelola stok ' + name, exact: true }).click(); }
    async function ok() { await page.locator('.swal2-popup').getByRole('button', { name: 'OK', exact: true }).click(); await expect(page.locator('.swal2-popup')).toHaveCount(0); }
    async function choose(area, label, text) { await area.locator('.v-select').filter({ hasText: label }).click(); await page.getByRole('option', { name: text, exact: true }).click(); }
    async function auto(area, label, search, text) { const input = area.getByLabel(label, { exact: true }); await input.click(); await input.press('ControlOrMeta+A'); await input.press('Backspace'); await input.fill(search); await page.getByRole('option', { name: text, exact: true }).click(); }
    async function shot(name) { await expect(page.locator('.v-navigation-drawer__scrim:visible')).toHaveCount(0); expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy(); expect(await page.locator('body').innerText()).not.toContain('NaN'); await page.screenshot({ path: path.join(output, name + '.png'), animations: 'disabled' }); }
    async function scroll(locator) { await locator.evaluate(el => window.scrollTo({ top: el.getBoundingClientRect().top + scrollY - 120, behavior: 'instant' })); }
    const merchant = (await api('/api/v1/merchant-context', undefined, 'GET')).active_merchant_id;
    const catalog = '/api/v1/catalog/' + merchant, ops = '/api/v1/operations/' + merchant;
    const category = await api(catalog + '/categories', { name: 'Produk QA', parent_id: null });
    await page.goto(base + '/products/new');
    await page.getByLabel('Nama produk', { exact: true }).fill('Ritel QA');
    await page.getByText('Detail tambahan', { exact: true }).click(); await page.getByLabel('SKU', { exact: true }).fill('QA-RETAIL-STOCK');
    await choose(page, 'Kategori utama', 'Produk QA');
    await page.locator('.v-select').filter({ hasText: 'Jenis produk' }).click(); await expect(page.getByRole('option', { name: 'Nonstok', exact: true })).toHaveCount(0); await page.getByRole('option', { name: 'Ritel', exact: true }).click();
    await page.getByLabel('Harga jual', { exact: true }).fill('12345'); await page.getByLabel('Stok awal', { exact: true }).fill('10');
    await shot('opening-stock'); await page.getByRole('button', { name: 'Simpan produk', exact: true }).click(); await ok();
    const product = (await api(catalog + '/products?q=QA-RETAIL-STOCK', undefined, 'GET')).products[0]; expect(product.stock_units).toBe(100000);
    await page.goto(base + '/products/' + product.id + '/edit'); await expect(page.getByLabel('Nama produk', { exact: true })).toHaveValue('Ritel QA');
    await expect(page.getByRole('button', { name: 'Kelola stok Ritel QA', exact: true })).toHaveCount(0);
    await stockAction('Ritel QA');
    await page.getByRole('dialog').getByRole('button', { name: 'Kelola stok Ritel QA', exact: true }).click();
    await dialog.getByLabel('Stok minimal', { exact: true }).fill('15'); await dialog.getByRole('button', { name: 'Simpan batas', exact: true }).click(); await ok();
    await dialog.getByLabel('Jumlah unit', { exact: true }).fill('5'); await dialog.getByLabel('Catatan', { exact: true }).fill('Penerimaan QA');
    await dialog.getByRole('button', { name: 'Simpan mutasi', exact: true }).click(); await ok(); await expect(dialog).toContainText('15 unit'); await shot('stock-receipt'); await dialog.getByRole('button', { name: 'Tutup', exact: true }).click(); await expect(page.getByRole('dialog')).toHaveCount(1); await page.getByRole('dialog').getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    for (const type of ['service', 'bundle']) {
        const record = await api(catalog + '/products', { name: type + ' QA', sku: 'QA-' + type.toUpperCase(), category_id: category.id, selling_price: '10000', type, opening_stock: 3, is_active: true }); expect(record.stock_units).toBe(30000);
    }
    const variantProduct = await api(catalog + '/products', { name: 'Bundel varian QA', sku: 'QA-BUNDLE-VAR', category_id: category.id, selling_price: '10000', type: 'bundle', is_active: true, has_variants: true, configuration: { variants: [{ name: 'Small', sku: 'QA-VAR-S', is_active: true, custom_configuration: false, opening_stock: 2 }, { name: 'Large', sku: 'QA-VAR-L', is_active: true, custom_configuration: false, opening_stock: 4 }] } }); expect(variantProduct.stock_units).toBe(60000);
    const recipe = await api(catalog + '/products', { name: 'Resep QA', sku: 'QA-RECIPE', category_id: category.id, selling_price: '10000', type: 'recipe', is_active: true });
    expect((await api(ops + '/recipe-options', undefined, 'GET')).products.map(row => row.id)).toEqual([recipe.id]);
    await api('/api/v1/cash/' + merchant + '/shifts', { request_id: randomUUID().replaceAll('-', ''), name: 'QA stok', opening_amount: '0' });
    await page.goto(base + '/pos'); await expect(page.locator('.pos-product').first()).toBeVisible(); await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
    await page.getByLabel('Cari nama, SKU, atau barcode', { exact: true }).fill('QA-RETAIL-STOCK'); await expect(page.locator('.pos-product')).toHaveCount(1);
    await page.getByRole('button', { name: 'Tambah', exact: true }).click(); await page.getByRole('button', { name: 'Tambah', exact: true }).click(); await page.getByRole('button', { name: 'Checkout', exact: true }).click();
    await dialog.getByLabel('Uang diterima', { exact: true }).fill('30000'); await dialog.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click(); await expect(page.getByRole('dialog', { name: /Pesanan #/ })).toContainText('24.690'); await shot('checkout-stock'); await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    const order = (await api('/api/v1/pos/' + merchant + '/orders', undefined, 'GET')).orders.data[0];
    expect((await api(catalog + '/products/' + product.id + '/stock', undefined, 'GET')).items[0].stock_units).toBe(130000);
    await api('/api/v1/pos/' + merchant + '/orders/' + order.id + '/reverse', { reason: 'Refund QA stok', request_id: randomUUID().replaceAll('-', '') });
    expect((await api(catalog + '/products/' + product.id + '/stock', undefined, 'GET')).items[0].stock_units).toBe(150000);
    const ingredients = [];
    for (const [name, unit] of [['Nasi matang', 'g'], ['Telur', 'pcs'], ['Garam', 'g'], ['Minyak goreng', 'ml'], ['Bawang putih', 'g']]) ingredients.push(await api(ops + '/ingredients', { name, unit, minimum_stock: '10' }));
    await api(ops + '/recipe-books/' + recipe.id, { components: ingredients.map(item => ({ inventory_item_id: item.id, quantity: item.unit === 'pcs' ? '1' : '20' })) }, 'PUT');
    const supply = await api(ops + '/packaging', { name: 'Alat makan', unit: 'pcs', minimum_stock: '25', selling_price: '2000', cost_price: '1000' });
    await api(catalog + '/addon-groups', { name: 'Pelengkap', min_selections: 0, max_selections: 2, is_active: true, options: [{ name: 'Telur ekstra', unit: 'pcs', price_delta: '5000', is_active: true, components: [{ inventory_item_id: ingredients[1].id, quantity: '1' }] }, { name: 'Alat makan', unit: 'pcs', price_delta: '2000', is_active: true, components: [{ inventory_item_id: supply.id, quantity: '1' }] }] });
    await page.goto(base + '/ingredients'); await page.waitForLoadState('networkidle');
    const ingredientRow = page.getByRole('row').filter({ hasText: 'Garam' }); await ingredientRow.getByRole('button', { name: 'Ubah', exact: true }).click();
    await dialog.getByLabel('Stok minimal', { exact: true }).fill('12,5'); await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await ok();
    expect((await api(ops + '/ingredients?search=Garam', undefined, 'GET')).data[0].minimum_stock_units).toBe(125000);
    await page.goto(base + '/dashboard'); await page.waitForLoadState('networkidle'); await expect(page.getByText('Peringatan stok', { exact: true })).toBeVisible(); await scroll(page.getByText('Peringatan stok', { exact: true })); await shot('dashboard-stock-alerts');
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.goto(base + '/products/new'); await expect(page.getByLabel('Nama produk', { exact: true })).toBeVisible(); await choose(page, 'Jenis produk', 'Jasa'); await expect(page.getByLabel('Stok awal', { exact: true })).toBeVisible(); await shot('create-' + theme + '-' + width);
        await choose(page, 'Jenis produk', 'Berbasis resep'); await expect(page.getByLabel('Stok awal', { exact: true })).toHaveCount(0);
        await page.goto(base + '/products/' + variantProduct.id + '/edit'); await expect(page.getByLabel('Nama produk', { exact: true })).toHaveValue('Bundel varian QA');
        await expect(page.getByText('Stok produk', { exact: true })).toHaveCount(0); await stockAction('Bundel varian QA'); const stock = page.getByRole('dialog'); await expect(stock).toContainText('2 unit'); await expect(stock).toContainText('4 unit'); await shot('variant-stock-' + theme + '-' + width);
        await page.getByRole('button', { name: 'Kelola stok Small', exact: true }).click(); await expect(dialog).toContainText('2 unit'); await shot('stock-history-' + theme + '-' + width); await dialog.getByRole('button', { name: 'Tutup', exact: true }).click(); await expect(page.getByRole('dialog')).toHaveCount(1); await page.getByRole('dialog').getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    }
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.goto(base + '/recipes'); await page.waitForLoadState('networkidle');
        if (width < 960) await page.locator('.v-expansion-panel-title').filter({ hasText: 'Resep QA' }).click();
        await page.getByRole('button', { name: 'Edit', exact: true }).filter({ visible: true }).click(); await expect(dialog.getByLabel('Bahan 1', { exact: true })).toBeVisible(); await shot('recipe-modal-' + theme + '-' + width); if (theme === 'light' && width === 390) { await dialog.getByLabel('Pemakaian per porsi', { exact: true }).first().fill('22'); await dialog.getByRole('button', { name: 'Simpan resep', exact: true }).click(); await ok(); expect(Number((await api(ops + '/recipe-books/' + recipe.id, undefined, 'GET')).components[0].quantity)).toBe(22); } else await dialog.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
        await page.goto(base + '/add-ons'); await page.waitForLoadState('networkidle');
        if (width < 960) await page.locator('.v-expansion-panel-title').filter({ hasText: 'Pelengkap' }).click();
        await page.getByRole('button', { name: 'Ubah', exact: true }).filter({ visible: true }).click(); await expect(dialog.getByLabel('Nama opsi', { exact: true })).toHaveValue('Telur ekstra'); await shot('addon-modal-' + theme + '-' + width);
        await dialog.locator('.v-expansion-panel-title').filter({ hasText: 'Alat makan' }).click(); await expect(dialog.getByLabel('Nama opsi', { exact: true }).last()).toHaveValue('Alat makan'); await dialog.getByLabel('Nama opsi', { exact: true }).last().scrollIntoViewIfNeeded(); await page.waitForTimeout(250); await shot('addon-supply-' + theme + '-' + width); if (theme === 'dark' && width === 1440) { await dialog.getByLabel('Harga tambahan', { exact: true }).last().fill('2500'); await dialog.getByRole('button', { name: 'Simpan grup', exact: true }).click(); await ok(); const saved = await api(catalog + '/addon-groups', undefined, 'GET'); expect(Number(saved.groups[0].options[1].price_delta)).toBe(2500); } else await dialog.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    }
    expect(failures).toEqual([]); console.log('Lulus: empat jenis tanpa Nonstok, stok awal dan mutasi produk, stok tiap varian, pilihan resep terbatas, checkout/refund stok mandiri; 40 screenshot, stok minimal, serta modal resep dan add-on kedua tema.');
} catch (failure) {
    await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true, animations: 'disabled' });
    console.error('Kesalahan UI:', failures);
    throw failure;
} finally {
    await browser.close();
    // Remove only this run's synthetic tenant and user, after verifying ownership.
    const cleanup = spawnSync('C:/Users/akbar/.config/herd/bin/php84/php.exe', ['-r', `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        Illuminate\\Support\\Facades\\DB::transaction(function () {
            $email = getenv('KASIRAJA_CASH_QA_EMAIL');
            if (!preg_match('/^cash-qa-[a-f0-9-]{36}@example\\.test$/D', $email)) throw new RuntimeException('Invalid QA identity');
            $user = Illuminate\\Support\\Facades\\DB::table('users')->where('email', $email)->first();
            if (!$user) return;
            if ($user->name !== getenv('KASIRAJA_CASH_QA_NAME')) throw new RuntimeException('QA owner mismatch');
            $tenants = Illuminate\\Support\\Facades\\DB::table('tenants')->where('owner_id', $user->id)->pluck('id');
            $merchants = Illuminate\\Support\\Facades\\DB::table('merchants')->whereIn('tenant_id', $tenants)->pluck('id');
            if (Illuminate\\Support\\Facades\\DB::table('merchant_memberships')->whereIn('merchant_id', $merchants)->where('user_id', '<>', $user->id)->exists()) throw new RuntimeException('Shared QA tenant');
            foreach (Illuminate\\Support\\Facades\\DB::table('cashflow_entries')->whereIn('merchant_id', $merchants)->orderByDesc('id')->pluck('id') as $id) {
                Illuminate\\Support\\Facades\\DB::table('cashflow_entries')->where('id', $id)->delete();
            }
            Illuminate\\Support\\Facades\\DB::table('customer_order_requests')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sales_orders')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('public_menu_links')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('dining_tables')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sales_promotions')->whereIn('merchant_id', $merchants)->delete();
            $inventory = Illuminate\\Support\\Facades\\DB::table('inventory_items')->whereIn('merchant_id', $merchants)->pluck('id');
            Illuminate\\Support\\Facades\\DB::table('inventory_movements')->whereIn('inventory_item_id', $inventory)->delete();
            Illuminate\\Support\\Facades\\DB::table('recipe_components')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('product_packaging')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('addon_components')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('variant_packaging')->whereIn('merchant_id', $merchants)->delete();
            foreach (Illuminate\\Support\\Facades\\DB::table('products')->whereIn('tenant_id', $tenants)->get(['id','tenant_id']) as $product) {
                $directory='catalog/'.$product->tenant_id.'/products/'.$product->id;
                $disk=Illuminate\\Support\\Facades\\Storage::disk('local');
                foreach($disk->files($directory) as $file) {
                    if(!preg_match('#^'.$directory.'/[a-f0-9-]{36}-(large|thumb)\\.webp$#D',$file)) throw new RuntimeException('Unexpected QA photo');
                    $disk->delete($file);
                }
            }
            Illuminate\\Support\\Facades\\DB::table('product_stock_items')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('inventory_items')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('products')->whereIn('tenant_id', $tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('product_categories')->whereIn('tenant_id', $tenants)->delete();
            foreach (Illuminate\\Support\\Facades\\DB::table('cashier_shifts')->whereIn('merchant_id', $merchants)->orderBy('id')->pluck('id') as $id) {
                Illuminate\\Support\\Facades\\DB::table('cashier_shifts')->where('id', $id)->delete();
            }
            Illuminate\\Support\\Facades\\DB::table('model_has_permissions')->where('model_type', App\\Models\\User::class)->where('model_id', $user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('model_has_roles')->where('model_type', App\\Models\\User::class)->where('model_id', $user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('roles')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('users')->where('id', $user->id)->update(['assigned_merchant_id' => null]);
            Illuminate\\Support\\Facades\\DB::table('tenants')->whereIn('id', $tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id', $user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('users')->where('id', $user->id)->delete();
        });
    `], { cwd: process.cwd(), env: { ...process.env, KASIRAJA_CASH_QA_EMAIL: email, KASIRAJA_CASH_QA_NAME: owner }, encoding: 'utf8' });
    if (cleanup.status !== 0) throw new Error('Pembersihan fixture QA gagal. ' + cleanup.stderr + cleanup.stdout);
}



