import { chromium, expect } from '@playwright/test';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID();
const email = 'cash-qa-' + run + '@example.test';
const owner = 'Kasir QA ' + run;
const output = path.resolve('docs/screenshots/inventory-recipes-packaging');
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

    const dialog = page.getByRole('dialog').filter({ has: page.locator('form') });
    async function ok() { await page.locator('.swal2-popup').getByRole('button', { name: 'OK', exact: true }).click(); await expect(page.locator('.swal2-popup')).toHaveCount(0); }
    const context = await api('/api/v1/merchant-context', undefined, 'GET');
    const merchant = context.active_merchant_id, ops = '/api/v1/operations/' + merchant, catalog = '/api/v1/catalog/' + merchant;
    const category = await api(catalog + '/categories', { name: 'Makanan', parent_id: null });
    const product = await api(catalog + '/products', { name: 'Nasi Goreng QA', sku: 'QA-NASGOR', category_id: category.id, selling_price: '25000', type: 'recipe', is_active: true });
    const ingredients = [];
    for (const [name, unit] of [['Nasi', 'g'], ['Telur', 'butir'], ['Minyak', 'ml']]) {
        const item = await api(ops + '/ingredients', { name, unit }); ingredients.push(item);
        await api(ops + '/inventory/' + item.id + '/movements', { request_id: randomUUID().replaceAll('-', ''), direction: 'in', quantity: '1000', note: 'Stok QA' });
    }
    await page.goto(base + '/ingredients');
    await page.getByRole('button', { name: 'Tambah', exact: true }).click();
    await dialog.getByLabel('Nama', { exact: true }).fill('Bahan percobaan');
    await dialog.getByLabel('Satuan', { exact: true }).fill('Kilogram');
    await page.getByRole('option', { name: 'Kilogram (kg)', exact: true }).click();
    await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    await page.locator('tbody tr').filter({ hasText: 'Bahan percobaan' }).getByRole('button', { name: 'Hapus', exact: true }).click();
    await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok();
    await page.locator('tbody tr').filter({ hasText: 'Nasi' }).getByRole('button', { name: 'Mutasi stok', exact: true }).click();
    await expect(dialog.getByLabel('Catatan', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    await page.goto(base + '/recipes'); await page.getByRole('button', { name: 'Tambah resep', exact: true }).click();
    await expect(dialog.getByLabel('Cari produk atau bahan baku', { exact: true })).toHaveCount(0); await dialog.getByLabel('Produk', { exact: true }).fill('Nasi'); await page.getByRole('option', { name: 'Nasi Goreng QA', exact: true }).click();
    for (const [index, name, amount] of [[0, 'Nasi', '200'], [1, 'Telur', '1'], [2, 'Minyak', '15']]) {
        if (index) await dialog.getByRole('button', { name: 'Tambah bahan', exact: true }).click();
        await dialog.getByLabel('Bahan ' + (index + 1), { exact: true }).fill(name); await page.getByRole('option', { name, exact: true }).click();
        await dialog.getByLabel('Pemakaian per porsi', { exact: true }).nth(index).fill(amount);
    }
    await page.screenshot({ path: path.join(output, 'recipe-form.png'), animations: 'disabled' });
    await dialog.getByRole('button', { name: 'Simpan resep', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    const saved = await api(ops + '/recipe-books/' + product.id, undefined, 'GET'); expect(saved.components).toHaveLength(3);
    await page.goto(base + '/packaging'); await page.getByRole('button', { name: 'Tambah', exact: true }).click();
    await dialog.getByLabel('Nama', { exact: true }).fill('Wadah makanan');
    await dialog.getByLabel('Satuan', { exact: true }).fill('pcs'); await page.getByRole('option', { name: 'Buah / pcs (pcs)', exact: true }).click();
    await dialog.locator('.v-select').filter({ hasText: 'Ukuran / bentuk' }).click(); await page.getByRole('option', { name: 'Bowl', exact: true }).click();
    await expect(dialog.getByLabel('Digunakan pada produk', { exact: true })).toHaveCount(0); await expect(dialog.getByLabel('Cari produk untuk kemasan', { exact: true })).toHaveCount(0);
    await page.screenshot({ path: path.join(output, 'packaging-form.png'), animations: 'disabled' });
    await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    const packs = await api(ops + '/packaging', undefined, 'GET'), bowl = packs.data.find(item => item.name === 'Wadah makanan');
    await page.goto(base + '/products/' + product.id + '/edit');
    const packagingCard = page.locator('.v-card').filter({ has: page.locator('.v-card-title').filter({ hasText: /^Kemasan$/ }) });
    await packagingCard.getByRole('button', { name: 'Pilih kemasan', exact: true }).click(); await packagingCard.getByLabel('Kemasan', { exact: true }).fill('Wadah'); await page.getByRole('option', { name: 'Wadah makanan · Bowl', exact: true }).click();
    await page.getByRole('button', { name: 'Simpan produk', exact: true }).click(); await ok();
    expect((await api(ops + '/packaging', undefined, 'GET')).data.find(item => item.id === bowl.id).product_ids).toContain(product.id);
    await api(ops + '/inventory/' + bowl.id + '/movements', { request_id: randomUUID().replaceAll('-', ''), direction: 'in', quantity: '20', note: 'Stok bowl QA' });
    const asset = await api(ops + '/packaging', { name: 'Piring cafe', unit: 'pcs', is_asset: true, product_ids: [product.id] });
    await api('/api/v1/cash/' + merchant + '/shifts', { request_id: randomUUID().replaceAll('-', ''), name: 'QA', opening_amount: '0' });
    await page.goto(base + '/pos'); await page.getByRole('button', { name: 'Tambah', exact: true }).click();
    await dialog.locator('.v-select').filter({ hasText: 'Alat / kemasan' }).click(); await page.getByRole('option', { name: /Wadah makanan · Bowl · Stok 20/ }).click();
    await dialog.getByLabel('Jumlah', { exact: true }).fill('2');
    await page.screenshot({ path: path.join(output, 'pos-packaging.png'), animations: 'disabled' });
    await dialog.getByRole('button', { name: 'Tambahkan ke keranjang', exact: true }).click();
    await page.getByRole('button', { name: 'Checkout', exact: true }).click();
    await dialog.getByLabel('Uang diterima', { exact: true }).fill('50000');
    await dialog.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click();
    await expect(dialog).toHaveCount(0); await expect(page.getByRole('dialog', { name: /Pesanan #/ })).toContainText('Wadah makanan · Bowl');
    await page.screenshot({ path: path.join(output, 'receipt-packaging.png'), animations: 'disabled' });
    await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    const balances = await api(ops + '/ingredients', undefined, 'GET');
    expect(balances.data.find(item => item.name === 'Nasi').stock_units).toBe(6000000);
    expect(balances.data.find(item => item.name === 'Telur').stock_units).toBe(9980000);
    const packing = await api(ops + '/packaging', undefined, 'GET'); expect(packing.data.find(item => item.id === bowl.id).stock_units).toBe(180000);
    const payload = { request_id: randomUUID().replaceAll('-', ''), items: [{ product_id: product.id, variant_id: null, addon_ids: [], quantity: 1, packaging_id: asset.id }], expected_total_minor: 2500000, method: 'cash', paid: true, received_amount: '25000' };
    await api('/api/v1/pos/' + merchant + '/checkout', payload);
    expect((await api(ops + '/packaging', undefined, 'GET')).data.find(item => item.id === asset.id).stock_units).toBe(0);
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 950 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const slug of ['ingredients', 'recipes', 'packaging', 'pos']) {
            await page.goto(base + '/' + slug); await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            if (slug === 'pos') await expect(page.getByRole('button', { name: 'Tambah', exact: true })).toBeVisible();
            else { await expect(page.locator('tbody tr').first()).toBeAttached(); if (width < 960) await page.locator('.v-expansion-panel-title').first().click(); }
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.screenshot({ path: path.join(output, slug + '-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
            if (slug !== 'pos') {
                const area = width < 960 ? page.locator('.v-expansion-panel-text').first() : page.locator('tbody tr').first();
                await area.getByRole('button', { name: slug === 'recipes' ? 'Edit' : 'Ubah', exact: true }).click();
                await expect(dialog).toBeVisible();
                await page.screenshot({ path: path.join(output, slug + '-form-' + theme + '-' + width + '.png'), animations: 'disabled' });
                await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0);
            } else {
                await page.getByRole('button', { name: 'Tambah', exact: true }).click();
                await expect(dialog.locator('.v-select').filter({ hasText: 'Alat / kemasan' })).toBeVisible();
                await page.screenshot({ path: path.join(output, 'pos-choice-' + theme + '-' + width + '.png'), animations: 'disabled' });
                await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0);
            }
        }
    }
    expect(failures).toEqual([]); console.log('Lulus: bahan baku select/hapus, resep 3 bahan/porsi, kemasan kasir, stok 2 porsi, aset dan 52 screenshot.');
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



