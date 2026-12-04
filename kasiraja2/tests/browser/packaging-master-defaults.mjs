import { chromium, expect } from '@playwright/test';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID();
const email = 'cash-qa-' + run + '@example.test';
const owner = 'Kasir QA ' + run;
const output = path.resolve('docs/screenshots/packaging-master-defaults');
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
    const dialog = page.getByRole('dialog').filter({ has: page.locator('form') });
    async function ok() { await page.locator('.swal2-popup').getByRole('button', { name: 'OK', exact: true }).click(); await expect(page.locator('.swal2-popup')).toHaveCount(0); }
    async function choose(area, label, text) { await area.locator('.v-select').filter({ hasText: label }).click(); await page.getByRole('option', { name: text, exact: true }).click(); }
    async function auto(area, label, search, text) { const input = area.getByLabel(label, { exact: true }); await input.click(); await input.press('ControlOrMeta+A'); await input.press('Backspace'); await input.fill(search); await page.getByRole('option', { name: text, exact: true }).click(); }
    async function shot(name) { await expect(page.locator('.v-navigation-drawer__scrim:visible')).toHaveCount(0); expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy(); expect(await page.locator('body').innerText()).not.toContain('NaN'); await page.screenshot({ path: path.join(output, name + '.png'), animations: 'disabled' }); }
    async function scroll(locator) { await locator.evaluate(el => window.scrollTo({ top: el.getBoundingClientRect().top + scrollY - 120, behavior: 'instant' })); }
    const merchant = (await api('/api/v1/merchant-context', undefined, 'GET')).active_merchant_id;
    const catalog = '/api/v1/catalog/' + merchant, ops = '/api/v1/operations/' + merchant;
    const category = await api(catalog + '/categories', { name: 'Menu QA', parent_id: null });
    await page.goto(base + '/packaging'); await page.getByRole('button', { name: 'Tambah', exact: true }).click(); await dialog.getByLabel('Nama', { exact: true }).fill('Cup QA');
    await auto(dialog, 'Satuan', 'pcs', 'Buah / pcs (pcs)'); await choose(dialog, 'Ukuran / bentuk', 'M'); await dialog.getByLabel('Harga jual kemasan', { exact: true }).fill('2000'); await dialog.getByLabel('Harga pokok kemasan', { exact: true }).fill('1000,25');
    await shot('master-prices-filled'); await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    const cup = (await api(ops + '/packaging', undefined, 'GET')).data.find(item => item.name === 'Cup QA'); expect(cup.selling_price).toBe('2000.00'); expect(cup.cost_price).toBe('1000.25');
    const box = await api(ops + '/packaging', { name: 'Box QA', unit: 'pcs', selling_price: '3000.25', cost_price: '1200.10' });
    const glove = await api(ops + '/packaging', { name: 'Hand glove QA', unit: 'pcs', selling_price: '500', cost_price: '200' });
    for (const item of [cup,box,glove]) await api(ops + '/inventory/' + item.id + '/movements', { request_id: randomUUID().replaceAll('-', ''), direction: 'in', quantity: '10', note: 'Stok QA' });
    await page.goto(base + '/add-ons'); await page.getByRole('button', { name: 'Tambah grup', exact: true }).click(); await dialog.getByLabel('Nama grup', { exact: true }).fill('Perlengkapan QA'); await dialog.getByLabel('Nama opsi', { exact: true }).fill('Tambah hand glove'); await dialog.getByLabel('Harga tambahan', { exact: true }).fill('500');
    await dialog.locator('.v-expansion-panel-title').click(); await dialog.getByRole('button', { name: 'Tambah pemakaian stok', exact: true }).click(); await choose(dialog, 'Jenis pemakaian', 'Alat / kemasan tambahan');
    await auto(dialog, 'Bahan / alat dan kemasan', 'Hand', 'Hand glove QA · pcs'); await dialog.getByRole('button', { name: 'Simpan grup', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    const group = (await api(catalog + '/addon-groups', undefined, 'GET')).groups[0]; expect(group.options[0].components[0].inventory_item_id).toBe(glove.id);
    await page.goto(base + '/products/new'); await expect(page.getByRole('tab')).toHaveCount(2); await expect(page.getByRole('tab', { name: 'Informasi & Harga', exact: true })).toBeVisible();
    await page.getByLabel('Nama produk', { exact: true }).fill('Produk Default QA'); await page.getByText('Detail tambahan', { exact: true }).click(); await page.getByLabel('SKU', { exact: true }).fill('DEFAULT-QA'); await choose(page, 'Kategori utama', 'Menu QA');
    await page.getByLabel('Harga jual', { exact: true }).fill('20000,50'); await page.getByLabel('Harga pokok', { exact: true }).fill('8000,25');
    const basePacking = page.locator('.v-card').filter({ has: page.locator('.v-card-title').filter({ hasText: /^Kemasan$/ }) });
    await basePacking.getByRole('button', { name: 'Pilih kemasan', exact: true }).click(); await auto(basePacking, 'Kemasan', 'Cup', 'Cup QA · M'); await expect(page.getByLabel('Harga jual total', { exact: true })).toHaveCount(0);
    await expect(basePacking.getByLabel('Include harga kemasan', { exact: true })).toBeChecked(); await basePacking.getByLabel('Include harga kemasan', { exact: true }).uncheck();
    await expect(page.getByLabel('Nama varian', { exact: true })).toHaveCount(0); await page.getByLabel('Gunakan varian', { exact: true }).check(); await page.getByRole('button', { name: 'Tambah varian', exact: true }).click();
    const regular = page.locator('[data-variant-index="0"]'); await regular.getByLabel('Nama varian', { exact: true }).fill('Reguler'); await regular.getByLabel('SKU varian', { exact: true }).fill('DEFAULT-QA-R'); await regular.getByLabel('Stok awal varian', { exact: true }).fill('10');
    await expect(regular.getByLabel('Atur khusus', { exact: true })).not.toBeChecked(); await expect(regular.getByLabel('Harga jual varian', { exact: true })).toBeDisabled(); await expect(regular.getByLabel('Harga jual varian', { exact: true })).toHaveValue('20.000,50'); await expect(regular.getByLabel('Kemasan', { exact: true })).toBeDisabled(); await scroll(regular); await shot('variant-inherited-disabled');
    await page.getByRole('button', { name: 'Tambah varian', exact: true }).click(); const large = page.locator('[data-variant-index="1"]'); await large.getByLabel('Nama varian', { exact: true }).fill('Besar'); await large.getByLabel('SKU varian', { exact: true }).fill('DEFAULT-QA-L'); await large.getByLabel('Stok awal varian', { exact: true }).fill('10');
    await large.getByLabel('Atur khusus', { exact: true }).check(); await large.getByLabel('Harga jual varian', { exact: true }).fill('25000,50'); await large.getByLabel('Harga pokok varian', { exact: true }).fill('9000,75'); await large.getByRole('button', { name: 'Pilih kemasan', exact: true }).click(); await auto(large, 'Kemasan', 'Box', 'Box QA');
    await page.getByRole('tab', { name: 'Add-on', exact: true }).click(); await auto(page, 'Grup add-on', 'Perlengkapan', 'Perlengkapan QA'); await page.getByRole('heading', { name: 'Tambah produk', exact: true }).click(); await page.getByRole('button', { name: 'Simpan produk', exact: true }).click(); await ok();
    const product = (await api(catalog + '/products?q=DEFAULT-QA', undefined, 'GET')).products[0]; const saved = await api(catalog + '/products/' + product.id, undefined, 'GET'); expect(saved.configuration.variants[0].custom_configuration).toBe(false); expect(saved.configuration.variants[1].custom_configuration).toBe(true);
    await api('/api/v1/cash/' + merchant + '/shifts', { request_id: randomUUID().replaceAll('-', ''), name: 'QA', opening_amount: '0' });
    await page.goto(base + '/pos'); await page.getByRole('button', { name: 'Tambah', exact: true }).click(); await choose(dialog, 'Varian', 'Reguler · Rp 20.000,50'); await choose(dialog, 'Alat / kemasan', 'Cup QA · M · Stok 10 · +Rp 2.000'); await dialog.getByLabel('Tambah hand glove / pcs · +Rp 500', { exact: true }).check(); await dialog.getByLabel('Jumlah', { exact: true }).fill('2'); await expect(dialog).toContainText('22.500,50'); await shot('pos-exclude');
    await dialog.getByRole('button', { name: 'Tambahkan ke keranjang', exact: true }).click(); await page.getByRole('button', { name: 'Checkout', exact: true }).click(); await dialog.getByLabel('Uang diterima', { exact: true }).fill('50000'); await dialog.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click(); await expect(dialog).toHaveCount(0); await expect(page.getByRole('dialog', { name: /Pesanan #/ })).toContainText('45.001'); await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    const remaining = (await api(ops + '/packaging', undefined, 'GET')).data; for (const item of [cup,glove]) expect(remaining.find(row => row.id === item.id).stock_units).toBe(80000);
    for (const theme of ['light','dark']) for (const width of [390,768,1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.goto(base + '/products/' + product.id + '/edit'); await expect(page.getByLabel('Nama produk', { exact: true })).toHaveValue('Produk Default QA'); await expect(page.locator('.v-navigation-drawer__scrim:visible')).toHaveCount(0); await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' })); await shot('product-top-' + theme + '-' + width);
        const pricingCard = page.locator('.product-price-card');
        await expect(pricingCard.locator('.v-card-title')).toHaveText('Harga');
        if (width >= 1280) {
            const priceBox = await pricingCard.boundingBox();
            const groupingBox = await page.locator('.v-card').filter({ has: page.getByText('Pengelompokan', { exact: true }) }).boundingBox();
            expect(Math.abs(priceBox.x - groupingBox.x)).toBeLessThan(2);
            expect(priceBox.y).toBeGreaterThanOrEqual(groupingBox.y + groupingBox.height);
        }
        const inherited = page.locator('[data-variant-index="0"]'); await inherited.locator('.v-expansion-panel-title').click(); await scroll(inherited); await expect(inherited.getByLabel('Harga jual varian', { exact: true })).toBeDisabled(); await shot('variant-default-' + theme + '-' + width);
        const custom = page.locator('[data-variant-index="1"]'); await custom.locator('.v-expansion-panel-title').click(); await scroll(custom); await expect(custom.getByLabel('Atur khusus', { exact: true })).toBeChecked(); await shot('variant-custom-' + theme + '-' + width);
        const aligned = await page.locator('.title-switch').evaluateAll(elements => elements.filter(el => el.getClientRects().length && el.querySelector('label')?.getClientRects().length).every(el => { const label = el.querySelector('label').getBoundingClientRect(); const control = el.querySelector('.v-switch').getBoundingClientRect(); return Math.abs(label.y + label.height/2 - control.y - control.height/2) < 3; })); expect(aligned).toBeTruthy();
        const sizes = await page.locator('.v-switch__track:visible').evaluateAll(elements => elements.map(el => ({ w: el.getBoundingClientRect().width, h: el.getBoundingClientRect().height }))); for (const size of sizes) { expect(size.w).toBeLessThanOrEqual(40); expect(size.h).toBeLessThanOrEqual(22); }
        await page.goto(base + '/packaging'); await expect(page.locator('tbody tr')).toHaveCount(3); if (width < 960) await page.locator('.v-expansion-panel-title').filter({ hasText: 'Cup QA' }).click(); const area = width < 960 ? page.locator('.v-expansion-panel').filter({ hasText: 'Cup QA' }) : page.locator('tbody tr').filter({ hasText: 'Cup QA' }); await area.getByRole('button', { name: 'Ubah', exact: true }).click(); await expect(dialog.getByLabel('Harga jual kemasan', { exact: true })).toHaveValue('2.000'); await shot('master-form-' + theme + '-' + width); await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0);
        await page.goto(base + '/add-ons'); await expect(page.locator('tbody tr')).toHaveCount(1); if (width < 960) await page.locator('.v-expansion-panel-title').first().click(); const groupsArea = width < 960 ? page.locator('.v-expansion-panel-text').first() : page.locator('tbody tr').first(); await groupsArea.getByRole('button', { name: 'Ubah', exact: true }).click(); await dialog.locator('.v-expansion-panel-title').click(); await expect(dialog.locator('.v-select').filter({ hasText: 'Jenis pemakaian' })).toContainText('Alat / kemasan tambahan'); await shot('addon-tools-' + theme + '-' + width); await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0);
    }
    await page.setViewportSize({ width:1440,height:1000 }); await page.goto(base + '/products/' + product.id + '/edit'); await page.locator('[data-variant-index="1"] .v-expansion-panel-title').click(); await page.locator('[data-variant-index="1"]').getByLabel('Atur khusus', { exact: true }).uncheck(); await page.getByRole('button', { name: 'Simpan produk', exact: true }).click(); await ok();
    const retained = await api(catalog + '/products/' + product.id, undefined, 'GET'); expect(retained.configuration.variants[1].custom_configuration).toBe(false); expect(retained.configuration.variants[1].packaging[0].inventory_item_id).toBe(box.id);
    expect(failures).toEqual([]); console.log('Lulus: dua tab, master kemasan, include/exclude, checkbox default/custom, switch kecil sejajar dan stok hand glove; 33 screenshot.');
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



