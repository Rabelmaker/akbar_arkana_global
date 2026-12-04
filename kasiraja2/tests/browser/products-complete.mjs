import { chromium, expect } from '@playwright/test';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID();
const email = 'cash-qa-' + run + '@example.test';
const owner = 'Kasir QA ' + run;
const output = path.resolve('docs/screenshots/products-complete');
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
    async function choose(area, label, text) { await area.locator('.v-select').filter({ hasText: label }).click(); await page.getByRole('option', { name: text, exact: true }).click(); }
    async function auto(area, label, search, text) { const input = area.getByLabel(label, { exact: true }); await input.click(); await input.press('ControlOrMeta+A'); await input.press('Backspace'); await input.fill(search); await page.getByRole('option', { name: text, exact: true }).click(); }
    const context = await api('/api/v1/merchant-context', undefined, 'GET'); const merchant = context.active_merchant_id;
    const catalog = '/api/v1/catalog/' + merchant, ops = '/api/v1/operations/' + merchant;
    const category = await api(catalog + '/categories', { name: 'Minuman QA', parent_id: null });
    const milk = await api(ops + '/ingredients', { name: 'Susu QA', unit: 'ml' });
    const supplies = {};
    for (const name of ['Cup M', 'Cup L', 'Sedotan', 'Sarung tangan']) supplies[name] = await api(ops + '/packaging', { name, unit: 'pcs' });
    for (const item of [milk, ...Object.values(supplies)]) await api(ops + '/inventory/' + item.id + '/movements', { request_id: randomUUID().replaceAll('-', ''), direction: 'in', quantity: item.id === milk.id ? '1000' : '10', note: 'Stok QA' });
    await page.goto(base + '/add-ons'); await page.getByRole('button', { name: 'Tambah grup', exact: true }).click();
    await dialog.getByLabel('Nama grup', { exact: true }).fill('Extra QA'); await dialog.getByLabel('Nama opsi', { exact: true }).fill('Extra susu'); await dialog.getByLabel('Harga tambahan', { exact: true }).fill('2000');
    await auto(dialog, 'Satuan add-on', 'Porsi', 'Porsi (porsi)');
    for (const [name, amount] of [['Susu QA', '30'], ['Sedotan', '1'], ['Sarung tangan', '1']]) {
        await dialog.getByRole('button', { name: 'Tambah pemakaian stok', exact: true }).click();
        const inputs = dialog.getByLabel('Bahan / alat dan kemasan', { exact: true }); await inputs.last().fill(name); await page.getByRole('option', { name: name + (name === 'Susu QA' ? ' · ml' : ' · pcs'), exact: true }).click();
        await dialog.getByLabel('Pemakaian', { exact: true }).last().fill(amount);
    }
    await page.screenshot({ path: path.join(output, 'addon-stock-filled.png'), animations: 'disabled' });
    await dialog.getByRole('button', { name: 'Simpan grup', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    const addon = (await api(catalog + '/addon-groups', undefined, 'GET')).groups[0]; expect(addon.options[0].components).toHaveLength(3);
    await page.goto(base + '/products/new'); await expect(page.getByLabel('Nama produk', { exact: true })).toBeVisible();
    await page.getByLabel('Nama produk', { exact: true }).fill('Kopi Lengkap QA'); await page.getByLabel('SKU', { exact: true }).fill('KOPI-QA'); await page.getByLabel('Harga jual', { exact: true }).fill('20000');
    await choose(page, 'Kategori utama', 'Minuman QA');
    const basePack = page.locator('.v-card').filter({ has: page.getByText('Alat dan kemasan produk', { exact: true }) });
    await basePack.getByRole('button', { name: 'Tambah pilihan alat / kemasan', exact: true }).click();
    await auto(basePack, 'Alat / kemasan', 'Cup M', 'Cup M'); await basePack.getByLabel('Harga jual dengan pilihan ini', { exact: true }).fill('22000');
    await page.getByRole('button', { name: 'Tambah varian', exact: true }).click();
    const variant = page.locator('.v-expansion-panel-text').first();
    await variant.getByLabel('Nama varian', { exact: true }).fill('Besar'); await variant.getByLabel('SKU varian', { exact: true }).fill('KOPI-QA-L'); await variant.getByLabel('Harga jual varian', { exact: true }).fill('28000');
    await variant.getByRole('button', { name: 'Tambah pilihan alat / kemasan', exact: true }).click();
    await auto(variant, 'Alat / kemasan', 'Cup L', 'Cup L'); await variant.getByLabel('Harga jual dengan pilihan ini', { exact: true }).fill('30000');
    await auto(page, 'Grup add-on', 'Extra', 'Extra QA'); await page.getByRole('heading', { name: 'Tambah produk', exact: true }).click();
    const png = await page.evaluate(() => { const canvas = document.createElement('canvas'); canvas.width = 160; canvas.height = 160; const ctx = canvas.getContext('2d'); ctx.fillStyle = '#00880f'; ctx.fillRect(0,0,160,160); ctx.fillStyle = '#ffffff'; ctx.fillRect(40,40,80,80); return canvas.toDataURL('image/png').split(',')[1]; });
    await page.getByLabel('Foto produk', { exact: true }).setInputFiles({ name: 'produk-qa.png', mimeType: 'image/png', buffer: Buffer.from(png, 'base64') });
    await page.locator('.file-dropzone').first().evaluate((element, png) => { const data = new DataTransfer(); data.items.add(new File([Uint8Array.from(atob(png), c => c.charCodeAt(0))], 'produk-drop.png', { type: 'image/png' })); element.dispatchEvent(new DragEvent('dragover', { bubbles: true, cancelable: true, dataTransfer: data })); element.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: data })); }, png);
    await expect(page.locator('.dropzone-file')).toHaveCount(2); await expect(page.locator('.file-dropzone input[type=file]')).not.toBeVisible();
    await page.evaluate(async () => { await Promise.all([...document.images].map(img => img.decode().catch(() => {}))); });
    await page.screenshot({ path: path.join(output, 'create-complete-filled.png'), fullPage: true, animations: 'disabled' });
    await page.getByRole('button', { name: 'Simpan produk', exact: true }).first().click(); await ok(); await expect(page).toHaveURL(base + '/products');
    const product = (await api(catalog + '/products?q=KOPI-QA', undefined, 'GET')).products[0];
    const saved = await api(catalog + '/products/' + product.id, undefined, 'GET'); expect(saved.configuration.variants).toHaveLength(1); expect(saved.configuration.group_ids).toEqual([addon.id]);
    expect((await api(catalog + '/products/' + product.id + '/photos', undefined, 'GET')).photos).toHaveLength(2);
    await page.goto(base + '/products/' + product.id + '/edit'); await expect(page.getByLabel('Nama produk', { exact: true })).toHaveValue('Kopi Lengkap QA');
    await expect(page.getByText('Harga dan ketersediaan per cabang', { exact: true })).toHaveCount(0);
    await page.getByLabel('Nama produk', { exact: true }).fill('Kopi Lengkap Baru QA'); await page.getByRole('button', { name: 'Simpan produk', exact: true }).first().click(); await ok(); await expect(page).toHaveURL(base + '/products');
    await api('/api/v1/cash/' + merchant + '/shifts', { request_id: randomUUID().replaceAll('-', ''), name: 'QA', opening_amount: '0' });
    await page.goto(base + '/pos'); await page.getByRole('button', { name: 'Tambah', exact: true }).click(); await choose(dialog, 'Varian', 'Besar · Rp 28.000');
    await choose(dialog, 'Alat / kemasan', 'Cup L · Stok 10 · Rp 30.000');
    await dialog.getByLabel('Extra susu / porsi · +Rp 2.000', { exact: true }).check(); await dialog.getByLabel('Jumlah', { exact: true }).fill('2'); await expect(dialog).toContainText('32.000');
    await page.screenshot({ path: path.join(output, 'pos-variant-priced.png'), animations: 'disabled' }); await dialog.getByRole('button', { name: 'Tambahkan ke keranjang', exact: true }).click();
    await page.getByRole('button', { name: 'Checkout', exact: true }).click(); await dialog.getByLabel('Uang diterima', { exact: true }).fill('65000'); await dialog.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click(); await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('dialog', { name: /Pesanan #/ })).toContainText('64.000'); await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    const sold = await api(ops + '/packaging', undefined, 'GET'); for (const name of ['Cup L', 'Sedotan', 'Sarung tangan']) expect(sold.data.find(item => item.id === supplies[name].id).stock_units).toBe(80000);
    expect((await api(ops + '/ingredients', undefined, 'GET')).data.find(item => item.id === milk.id).stock_units).toBe(9400000);
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const mode of ['new', 'edit']) {
            await page.goto(base + '/products/' + (mode === 'new' ? 'new' : product.id + '/edit')); await expect(page.getByLabel('Nama produk', { exact: true })).toBeVisible();
            await expect(page.locator('.file-dropzone input[type=file]')).not.toBeVisible();
            for (const heading of ['Varian produk', 'Alat dan kemasan produk', 'Add-on produk']) await expect(page.getByText(heading, { exact: true })).toBeVisible();
            await expect(page.getByText('Harga dan ketersediaan per cabang', { exact: true })).toHaveCount(0);
            if (mode === 'edit') { await page.locator('.v-expansion-panel-title').first().click(); await expect(page.getByLabel('Nama varian', { exact: true })).toBeVisible(); }
            await page.evaluate(async () => { await Promise.all([...document.images].map(img => img.decode().catch(() => {}))); window.scrollTo(0,0); });
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.screenshot({ path: path.join(output, 'product-' + mode + '-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
        await page.goto(base + '/add-ons'); await expect(page.locator('tbody tr')).toHaveCount(1); const area = width < 960 ? page.locator('.v-expansion-panel-text').first() : page.locator('tbody tr').first(); if (width < 960) await page.locator('.v-expansion-panel-title').first().click();
        await area.getByRole('button', { name: 'Ubah', exact: true }).click(); await expect(dialog.getByLabel('Nama grup', { exact: true })).toHaveValue('Extra QA');
        await page.screenshot({ path: path.join(output, 'addon-stock-' + theme + '-' + width + '.png'), animations: 'disabled' }); await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0);
        await page.goto(base + '/products/import'); await expect(page.locator('.file-dropzone')).toBeVisible(); await expect(page.getByLabel('Cabang aktif', { exact: true })).toContainText('Cabang Sintetis QA'); await page.screenshot({ path: path.join(output, 'import-dropzone-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        await page.goto(base + '/pos'); await page.getByRole('button', { name: 'Tambah', exact: true }).click(); await choose(dialog, 'Varian', 'Besar · Rp 28.000');
        await choose(dialog, 'Alat / kemasan', 'Cup L · Stok 8 · Rp 30.000'); await dialog.getByLabel('Extra susu / porsi · +Rp 2.000', { exact: true }).check(); await expect(dialog).toContainText('32.000');
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
        await page.screenshot({ path: path.join(output, 'pos-price-' + theme + '-' + width + '.png'), animations: 'disabled' }); await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0);
    }
    expect(failures).toEqual([]); console.log('Lulus: form create/edit lengkap, dropzone picker+drag/drop 2 foto, harga varian/kemasan, add-on 3 stok, checkout dan 33 screenshot.');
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



