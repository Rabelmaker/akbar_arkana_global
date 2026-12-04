import { chromium, expect } from '@playwright/test';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID();
const email = 'cash-qa-' + run + '@example.test';
const owner = 'Kasir QA ' + run;
const output = path.resolve('docs/screenshots/catalog-simple');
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



    page.on('console', message => { if (/Failed to resolve component|NaN/.test(message.text())) failures.push(message.text()); });
    const dialog = page.getByRole('dialog').filter({ has: page.locator('form') });
    async function ok() { await page.locator('.swal2-popup').getByRole('button', { name: 'OK', exact: true }).click(); await expect(page.locator('.swal2-popup')).toHaveCount(0); }
    async function choose(area, label, text) { await area.locator('.v-select').filter({ hasText: label }).click(); await page.getByRole('option', { name: text, exact: true }).click(); }
    async function auto(area, label, search, text) { const input = area.getByLabel(label, { exact: true }); await input.click(); await input.press('ControlOrMeta+A'); await input.press('Backspace'); await input.fill(search); await page.getByRole('option', { name: text, exact: true }).click(); }
    async function editorTab(name) { await page.getByRole('tab', { name, exact: true }).click(); }
    const merchant = (await api('/api/v1/merchant-context', undefined, 'GET')).active_merchant_id;
    const catalog = '/api/v1/catalog/' + merchant, ops = '/api/v1/operations/' + merchant;
    const category = await api(catalog + '/categories', { name: 'Menu QA', parent_id: null });
    const cup = await api(ops + '/packaging', { name: 'Cup QA', unit: 'pcs' });
    await api(ops + '/inventory/' + cup.id + '/movements', { request_id: randomUUID().replaceAll('-', ''), direction: 'in', quantity: '10000', note: 'Stok QA' });
    const group = await api(catalog + '/addon-groups', { name: 'Topping QA', min_selections: 0, max_selections: 2, is_active: true, options: [{ name: 'Keju', price_delta: '2000.50', unit: 'porsi', is_active: true, components: [] }, { name: 'Madu', price_delta: '1000', unit: 'porsi', is_active: true, components: [] }] });
    await page.goto(base + '/products/new'); await expect(page.getByRole('tab')).toHaveCount(3); await expect(page.getByRole('button', { name: 'Simpan produk', exact: true })).toHaveCount(1);
    await page.getByLabel('Nama produk', { exact: true }).fill('Produk Tab QA'); await page.getByText('Detail tambahan', { exact: true }).click(); await page.getByLabel('SKU', { exact: true }).fill('TAB-QA'); await choose(page, 'Kategori utama', 'Menu QA');
    await editorTab('Varian & Harga');
    const money = page.getByLabel('Harga jual', { exact: true });
    await money.fill('1234567,89'); await money.blur(); await expect(money).toHaveValue('1.234.567,89');
    await money.fill('1234567'); await money.evaluate(input => input.setSelectionRange(2,2)); await money.press('Backspace'); await expect(money).toHaveValue('234.567');
    await money.fill('20000,'); await money.blur(); await expect(money).toHaveValue('20.000'); await money.fill('20000,50'); await page.getByLabel('Harga pokok', { exact: true }).fill('7500,25');
    await page.getByLabel('Gunakan varian', { exact: true }).check(); await page.getByRole('button', { name: 'Tambah varian', exact: true }).click();
    const variant = page.locator('[data-variant-index="0"]');
    await variant.getByLabel('Nama varian', { exact: true }).fill('Besar'); await variant.getByLabel('SKU varian', { exact: true }).fill('TAB-QA-L'); await variant.getByLabel('Harga jual varian', { exact: true }).fill('25000');
    await variant.getByRole('button', { name: 'Tambah pilihan kemasan', exact: true }).click(); await auto(variant, 'Alat / kemasan', 'Cup', 'Cup QA');
    await variant.getByLabel('Harga pokok total', { exact: true }).fill('8500,75'); await variant.getByLabel('Harga jual total', { exact: true }).fill('30000,50');
    await editorTab('Add-on'); await auto(page, 'Grup add-on', 'Topping', 'Topping QA'); await page.getByRole('heading', { name: 'Tambah produk', exact: true }).click();
    await editorTab('Informasi'); await expect(page.getByLabel('Nama produk', { exact: true })).toHaveValue('Produk Tab QA');
    await page.getByRole('button', { name: 'Simpan produk', exact: true }).click(); await ok(); await expect(page).toHaveURL(base + '/products');
    const product = (await api(catalog + '/products?q=TAB-QA', undefined, 'GET')).products[0]; const saved = await api(catalog + '/products/' + product.id, undefined, 'GET');
    expect(saved.has_variants).toBe(true); expect(saved.selling_price).toBe('20000.50'); expect(saved.configuration.variants[0].packaging[0].cost_price).toBe('8500.75');
    await page.goto(base + '/products/' + product.id + '/edit'); await editorTab('Varian & Harga'); await page.getByLabel('Gunakan varian', { exact: true }).uncheck(); await expect(page.getByRole('button', { name: 'Tambah varian', exact: true })).toHaveCount(0); await page.getByRole('button', { name: 'Simpan produk', exact: true }).click(); await ok();
    expect((await api(catalog + '/products/' + product.id, undefined, 'GET')).configuration.variants).toHaveLength(1);
    await page.goto(base + '/products/' + product.id + '/edit'); await editorTab('Varian & Harga'); await page.getByLabel('Gunakan varian', { exact: true }).check(); await expect(page.locator('[data-variant-index="0"]')).toContainText('Besar'); await page.getByRole('button', { name: 'Simpan produk', exact: true }).click(); await ok();
    // Switching language reformats display while leaving the persisted decimal unchanged.
    await page.goto(base + '/products/' + product.id + '/edit'); await editorTab('Varian & Harga'); await page.getByRole('button', { name: 'Bahasa', exact: true }).click(); await page.getByText('English', { exact: true }).click();
    await expect(page.getByLabel('Sale price', { exact: true })).toHaveValue('20,000.50'); await page.screenshot({ path: path.join(output, 'numbers-english.png'), animations: 'disabled' });
    await page.getByRole('button', { name: 'Language', exact: true }).click(); await page.getByText('Bahasa Indonesia', { exact: true }).click(); await expect(page.getByLabel('Harga jual', { exact: true })).toHaveValue('20.000,50');
    await api('/api/v1/cash/' + merchant + '/shifts', { request_id: randomUUID().replaceAll('-', ''), name: 'QA', opening_amount: '1000000.25' });
    await page.goto(base + '/pos'); await page.getByRole('button', { name: 'Tambah', exact: true }).click();
    await dialog.getByRole('button', { name: 'Tambahkan ke keranjang', exact: true }).click(); await expect(dialog).toContainText('Pilih varian aktif.');
    await choose(dialog, 'Varian', 'Besar · Rp 25.000'); await choose(dialog, 'Alat / kemasan', 'Cup QA · Stok 10.000 · Rp 30.000,50');
    await dialog.getByLabel('Jumlah', { exact: true }).fill('2'); await dialog.getByRole('button', { name: 'Tambahkan ke keranjang', exact: true }).click(); await page.getByRole('button', { name: 'Checkout', exact: true }).click(); await dialog.getByLabel('Uang diterima', { exact: true }).fill('100000'); await expect(dialog.getByLabel('Uang diterima', { exact: true })).toHaveValue('100.000');
    await dialog.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click(); await expect(dialog).toHaveCount(0); await expect(page.getByRole('dialog', { name: /Pesanan #/ })).toContainText('60.001'); await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.goto(base + '/products/' + product.id + '/edit'); await expect(page.getByLabel('Nama produk', { exact: true })).toHaveValue('Produk Tab QA');
        for (const [index, name] of ['Informasi', 'Varian & Harga', 'Add-on'].entries()) {
            await editorTab(name); if (index === 1) await page.locator('[data-variant-index="0"] .v-expansion-panel-title').click();
            await expect(page.locator('.v-navigation-drawer__scrim:visible')).toHaveCount(0); await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' })); await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy(); expect(await page.locator('body').innerText()).not.toContain('NaN');
            await page.screenshot({ path: path.join(output, 'product-tab-' + index + '-' + theme + '-' + width + '.png'), fullPage: index !== 1, animations: 'disabled' });
            if (index === 1) { await page.getByLabel('Harga pokok total', { exact: true }).scrollIntoViewIfNeeded(); await page.screenshot({ path: path.join(output, 'packaging-details-' + theme + '-' + width + '.png'), animations: 'disabled' }); }
        }
        await page.goto(base + '/add-ons'); await expect(page.locator('tbody tr')).toHaveCount(1); if (width < 960) await page.locator('.v-expansion-panel-title').first().click();
        const area = width < 960 ? page.locator('.v-expansion-panel-text').first() : page.locator('tbody tr').first(); await area.getByRole('button', { name: 'Ubah', exact: true }).click();
        await expect(dialog.getByLabel('Nama grup', { exact: true })).toHaveValue('Topping QA'); await page.screenshot({ path: path.join(output, 'addon-' + theme + '-' + width + '.png'), animations: 'disabled' }); await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0);
        await page.goto(base + '/shifts'); await expect(page.getByRole('heading', { name: 'QA Aktif', exact: true })).toBeVisible(); await page.screenshot({ path: path.join(output, 'shift-numbers-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
    }
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto(base + '/add-ons'); await page.locator('tbody tr').getByRole('button', { name: 'Ubah', exact: true }).click(); await dialog.getByRole('button', { name: 'Hapus opsi', exact: true }).first().click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok(); await expect(dialog.getByLabel('Nama opsi', { exact: true })).toHaveCount(1); await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0);
    await page.locator('tbody tr').getByRole('button', { name: 'Hapus grup', exact: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok(); await expect(page.locator('tbody tr')).toHaveCount(0);
    await page.goto(base + '/products'); await page.locator('tbody tr').getByRole('button', { name: 'Hapus produk', exact: true }).click(); await page.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(page.locator('tbody tr')).toHaveCount(1);
    await page.locator('tbody tr').getByRole('button', { name: 'Hapus produk', exact: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok(); await expect(page.locator('tbody tr')).toHaveCount(0);
    await page.goto(base + '/orders'); await expect(page.locator('tbody tr')).toHaveCount(1); expect(await page.locator('body').innerText()).not.toContain('NaN'); await page.screenshot({ path: path.join(output, 'order-after-delete.png'), fullPage: true, animations: 'disabled' });
    expect(failures).toEqual([]); console.log('Lulus: tab, switch varian, HPP, format ID/EN + kursor, checkout, hapus opsi/grup/produk dan 38 screenshot.');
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



