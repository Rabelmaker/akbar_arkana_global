import { chromium, expect } from '@playwright/test';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID();
const email = 'cash-qa-' + run + '@example.test';
const owner = 'Kasir QA ' + run;
const output = path.resolve('docs/screenshots/promotions-identity');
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
    async function shot(name) { await page.waitForFunction(() => Array.from(document.querySelectorAll('img')).filter(img => img.getClientRects().length > 0).every(img => img.complete && img.naturalWidth > 0)); await expect(page.locator('.v-navigation-drawer__scrim:visible')).toHaveCount(0); expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy(); expect(await page.locator('body').innerText()).not.toContain('NaN'); await page.screenshot({ path: path.join(output, name + '.png'), animations: 'disabled' }); }
    async function scroll(locator) { await locator.evaluate(el => window.scrollTo({ top: el.getBoundingClientRect().top + scrollY - 120, behavior: 'instant' })); }
    const merchant = (await api('/api/v1/merchant-context', undefined, 'GET')).active_merchant_id;
    const catalog = '/api/v1/catalog/' + merchant, ops = '/api/v1/operations/' + merchant;
    const category = await api(catalog + '/categories', { name: 'Produk QA', parent_id: null });
    const product = await api(catalog + '/products', { name: 'Kopi Arabika', sku: 'QA-COFFEE', category_id: category.id, selling_price: '20000', type: 'retail', opening_stock: 50, is_active: true });
    const extra = await api(catalog + '/products', { name: 'Roti Panggang', sku: 'QA-BREAD', category_id: category.id, selling_price: '10000', type: 'retail', opening_stock: 50, is_active: true });
    const imageBuffer = Buffer.from(await page.evaluate(() => { const canvas = document.createElement('canvas'); canvas.width = 320; canvas.height = 160; const c = canvas.getContext('2d'); c.fillStyle = '#E5F7E7'; c.fillRect(0,0,320,160); c.fillStyle = '#00880F'; c.font = 'bold 32px sans-serif'; c.fillText('KEDAI ARABIKA', 18,90); return canvas.toDataURL('image/png').split(',')[1]; }), 'base64');
    const file = { name: 'identitas-qa.png', mimeType: 'image/png', buffer: imageBuffer };
    await page.goto(base + '/merchant/settings'); await expect(page.getByRole('heading', { name: 'Logo toko', exact: true })).toBeVisible();
    await page.locator('.file-dropzone input[type=file]').setInputFiles(file); await page.getByRole('button', { name: 'Simpan logo', exact: true }).click(); await ok();
    const identity = await api('/api/v1/merchant-profile', undefined, 'GET'); expect(identity.logo_url).toContain('/branch-logo/');
    await page.goto(base + '/products/' + product.id + '/edit'); await expect(page.getByLabel('Nama produk', { exact: true })).toHaveValue('Kopi Arabika');
    await page.locator('.file-dropzone input[type=file]').setInputFiles(file); await page.getByRole('button', { name: 'Simpan foto', exact: true }).click(); await expect(page.getByText('Foto produk tersimpan.', { exact: true })).toBeVisible();
    await page.locator('.file-dropzone input[type=file]').setInputFiles({ ...file, name: 'kedai-2.png' }); await page.getByRole('button', { name: 'Tambahkan ke galeri', exact: true }).click(); await expect(page.locator('.gallery-actions')).toHaveCount(2);
    async function navigate(label, heading) { await page.getByRole('link', { name: label, exact: true }).click(); await expect(page.getByRole('heading', { name: heading, exact: true }).first()).toBeVisible(); await page.waitForLoadState('networkidle'); }
    await page.evaluate(() => window.__navigationProof = 'same-document');
    for (let cycle = 0; cycle < 2; cycle++) for (const [label, heading] of [['Bahan baku','Bahan baku'],['Alat dan kemasan','Alat dan kemasan'],['Pelanggan','Pelanggan'],['Kategori','Kategori produk'],['Subkategori','Subkategori produk'],['Diskon','Diskon'],['Voucher','Voucher'],['Menu pelanggan','Menu pelanggan'],['Produk','Daftar produk']]) await navigate(label, heading);
    expect(await page.evaluate(() => window.__navigationProof)).toBe('same-document');
    const promo = { name: 'Kopi spesial', type: 'percentage', value: '10', min_purchase: '0', max_discount: null, max_uses: null, start_date: null, end_date: null, is_active: true, product_scope: 'selected', product_ids: [product.id] };
    await navigate('Diskon', 'Diskon'); await page.getByRole('button', { name: 'Tambah diskon', exact: true }).click(); await dialog.getByLabel('Nama promosi', { exact: true }).fill(promo.name); await dialog.getByLabel('Persentase', { exact: true }).fill('10'); await choose(dialog, 'Berlaku untuk', 'Produk tertentu'); await auto(dialog, 'Pilih produk', 'Arabika', 'Kopi Arabika'); await dialog.getByLabel('Pilih produk', { exact: true }).press('Escape'); await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await ok();
    const discount = (await api('/api/v1/promotions/' + merchant + '/discounts', undefined, 'GET')).records.data[0]; expect(discount.product_ids).toEqual([product.id]);
    const voucher = await api('/api/v1/promotions/' + merchant + '/vouchers', { ...promo, name: 'Voucher kopi', code: 'KOPI10' });
    const menu = await api('/api/v1/menu-links/' + merchant, { label: 'Menu Kedai Arabika' });
    const customer = await api(ops + '/customers', { name: 'Pelanggan QA', phone: '081234' });
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.goto(base + '/products/' + product.id + '/edit'); await expect(page.locator('.gallery-actions')).toHaveCount(2); await scroll(page.locator('.gallery-actions').first()); await shot('gallery-' + theme + '-' + width);
        for (const kind of ['discounts', 'vouchers']) { await page.goto(base + '/' + kind); await page.waitForLoadState('networkidle'); if (width < 960) await page.locator('.v-expansion-panel-title:visible').first().click(); await page.getByRole('button', { name: 'Ubah promosi', exact: true }).filter({ visible: true }).click(); await expect(dialog.getByLabel('Pilih produk', { exact: true })).toBeVisible(); await shot(kind + '-' + theme + '-' + width); await dialog.getByRole('button', { name: 'Tutup dialog', exact: true }).click(); }
        await page.goto(base + '/customer-menu'); await page.waitForLoadState('networkidle'); await expect(page.getByText(/Bagikan katalog cabang/)).toHaveCount(0); if (width < 960) await page.locator('.v-expansion-panel-title:visible').first().click(); await expect(page.getByRole('button', { name: 'Hapus menu pelanggan', exact: true }).filter({ visible: true })).toBeVisible(); await shot('menu-' + theme + '-' + width);
        await page.goto(base + '/merchant/settings'); await expect(page.getByAltText('Logo toko', { exact: true })).toBeVisible(); await shot('logo-' + theme + '-' + width);
    }
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto(base + '/products'); await page.waitForLoadState('networkidle'); await page.getByRole('button', { name: 'Kelola stok Kopi Arabika', exact: true }).click(); await page.getByRole('dialog').getByRole('button', { name: 'Kelola stok Kopi Arabika', exact: true }).click(); await expect(dialog).toContainText('Stok saat ini:'); await expect(dialog).not.toContainText('Saldo'); await shot('stock-wording');
    await page.goto(base + '/customer-menu'); await page.waitForLoadState('networkidle'); await page.getByRole('button', { name: 'Hapus menu pelanggan', exact: true }).filter({ visible: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok(); expect((await api('/api/v1/menu-links/' + merchant, undefined, 'GET')).links.data).toHaveLength(0);
    await page.goto(base + '/customers'); await page.waitForLoadState('networkidle'); await page.getByRole('button', { name: 'Hapus', exact: true }).filter({ visible: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok(); expect((await api(ops + '/customers', undefined, 'GET')).data).toHaveLength(0);
    for (const kind of ['discounts','vouchers']) { await page.goto(base + '/' + kind); await page.waitForLoadState('networkidle'); await page.getByRole('button', { name: 'Hapus promosi', exact: true }).filter({ visible: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok(); expect((await api('/api/v1/promotions/' + merchant + '/' + kind, undefined, 'GET')).records.data).toHaveLength(0); }
    await api('/api/v1/cash/' + merchant + '/shifts', { request_id: randomUUID().replaceAll('-', ''), name: 'Shift logo', opening_amount: '0' });
    await page.goto(base + '/pos'); await expect(page.locator('.pos-product')).toHaveCount(2); await page.locator('.pos-product').filter({ hasText: 'Kopi Arabika' }).getByRole('button', { name: 'Tambah', exact: true }).click(); await page.getByRole('button', { name: 'Checkout', exact: true }).click(); await dialog.getByLabel('Uang diterima', { exact: true }).fill('20000'); await dialog.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click(); await expect(page.getByRole('dialog', { name: /Pesanan #/ }).getByAltText('Logo toko', { exact: true })).toBeVisible(); await shot('receipt-logo');
    // Reproduce one stale lazy chunk; recovery should open the intended menu without a manual reload.
    const recovery = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    await recovery.context().addCookies(await page.context().cookies()); await recovery.goto(base + '/dashboard'); await recovery.waitForLoadState('networkidle');
    let blocked = false; await recovery.route('**/SalesOrders.vue*', route => { if (!blocked) { blocked = true; return route.abort(); } return route.continue(); });
    await recovery.getByRole('link', { name: 'Pesanan', exact: true }).click(); await expect(recovery).toHaveURL(base + '/orders'); await expect(recovery.getByRole('heading', { name: 'Pesanan', exact: true })).toBeVisible(); expect(blocked).toBe(true); await recovery.close();
    expect(failures).toEqual([]); console.log('Lulus: galeri, promosi produk, empat aksi hapus, logo dan ringkasan pembayaran, 18 perpindahan menu tanpa reload serta pemulihan lazy chunk; 32 screenshot kedua tema.');
} catch (failure) {
    await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true, animations: 'disabled' });
    console.error('Kesalahan UI:', failures); console.error(failure);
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
            Illuminate\\Support\\Facades\\DB::table('customers')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('public_menu_links')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('dining_tables')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sales_promotions')->whereIn('merchant_id', $merchants)->delete();
            foreach ($merchants as $merchant) {
                $disk = Illuminate\\Support\\Facades\\Storage::disk('local');
                foreach ($disk->files('branch-logo/'.$merchant) as $file) {
                    if (!preg_match('#^branch-logo/'.$merchant.'/[a-f0-9-]{36}\\.(png|jpg|jpeg|webp)$#D', $file)) throw new RuntimeException('Unexpected QA logo');
                    $disk->delete($file);
                }
            }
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



