import { chromium, expect } from '@playwright/test';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID();
const email = 'cash-qa-' + run + '@example.test';
const owner = 'Kasir QA ' + run;
const output = path.resolve('docs/screenshots/loyalty');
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
    await api('/api/v1/checkout-settings/' + merchant, { tax_enabled: false, tax_rate: '11', receipt_width: 80, qris_mode: 'manual' }, 'PUT');
    const catalog = '/api/v1/catalog/' + merchant, ops = '/api/v1/operations/' + merchant;
    const category = await api(catalog + '/categories', { name: 'Produk QA', parent_id: null });
    const loyalty = '/api/v1/loyalty/' + merchant;
    const product = await api(catalog + '/products', { name: 'Kopi Loyalitas', sku: 'LOY-COFFEE', category_id: category.id, selling_price: '20000', type: 'retail', opening_stock: 50, is_active: true });
    const tea = await api(catalog + '/products', { name: 'Teh Loyalitas', sku: 'LOY-TEA', category_id: category.id, selling_price: '15000', type: 'retail', has_variants: true, is_active: true, configuration: { variants: [{ name: 'Small', sku: 'LOY-TEA-S', is_active: true, custom_configuration: false, opening_stock: 10 }, { name: 'Large', sku: 'LOY-TEA-L', is_active: true, custom_configuration: true, selling_price: '18000', opening_stock: 10 }] } });
    await page.goto(base + '/merchant/settings'); await page.getByRole('tab', { name: 'Poin pelanggan', exact: true }).click(); await expect(page.getByLabel('Poin per transaksi', { exact: true })).toHaveValue('1');
    await page.getByText('Program poin pelanggan', { exact: true }).click(); await expect(page.getByLabel('Program poin pelanggan', { exact: true })).toBeChecked(); await page.getByLabel('Poin per transaksi', { exact: true }).fill('10'); await page.getByRole('button', { name: 'Simpan aturan poin', exact: true }).click(); await ok();
    async function makeReward(name, cost, free = false) {
        await page.goto(base + '/vouchers'); await page.waitForLoadState('networkidle'); await page.getByRole('button', { name: 'Tambah voucher', exact: true }).click(); await choose(dialog, 'Penerbitan voucher', 'Hadiah poin'); await dialog.getByLabel('Biaya poin', { exact: true }).fill(String(cost)); await dialog.getByLabel('Nama promosi', { exact: true }).fill(name);
        await choose(dialog, 'Jenis potongan', free ? 'Gratis satu produk' : 'Nominal');
        if (free) { await auto(dialog, 'Produk hadiah', 'Teh', 'Teh Loyalitas'); await choose(dialog, 'Varian hadiah', 'Small'); }
        else await dialog.getByLabel('Nominal potongan', { exact: true }).fill('5000');
        await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await ok();
    }
    await makeReward('Voucher kopi 5 ribu', 5); await makeReward('Teh Small gratis', 10, true);
    const templates = (await api('/api/v1/promotions/' + merchant + '/vouchers', undefined, 'GET')).records.data;
    const fixedReward = templates.find(row => row.type === 'fixed'), freeReward = templates.find(row => row.type === 'free_product'); expect(freeReward.reward_variant_id).toBe(tea.configuration.variants[0].id);
    await api('/api/v1/cash/' + merchant + '/shifts', { request_id: randomUUID().replaceAll('-', ''), name: 'Shift poin', opening_amount: '0' });
    async function cart(name, variant = false) { await page.goto(base + '/pos'); await page.waitForLoadState('networkidle'); await page.locator('.pos-product').filter({ hasText: name }).getByRole('button', { name: 'Tambah', exact: true }).click(); if (variant) { await page.getByRole('dialog').locator('.v-select').filter({ hasText: 'Varian' }).click(); await page.getByRole('option', { name: /^Small/ }).click(); await page.getByRole('button', { name: 'Tambahkan ke keranjang', exact: true }).click(); } await page.getByRole('button', { name: 'Checkout', exact: true }).click(); }
    async function member() { await dialog.getByLabel('Nomor HP pelanggan', { exact: true }).fill('+6281234567890'); await dialog.getByRole('button', { name: 'Pilih pelanggan', exact: true }).click(); await expect(dialog.getByText('Rina', { exact: true })).toBeVisible(); }
    async function reward(name) { await dialog.getByRole('button', { name: 'Hadiah & voucher', exact: true }).click(); const wallet = page.getByRole('dialog'); await wallet.getByRole('tab', { name: 'Hadiah', exact: true }).click(); await wallet.locator('.reward-card').filter({ hasText: name }).getByRole('button', { name: 'Tukar', exact: true }).click(); await page.getByRole('button', { name: 'Ya, lanjutkan', exact: true }).click(); await ok(); await wallet.getByRole('button', { name: 'Gunakan voucher', exact: true }).filter({ visible: true }).click(); await expect(dialog.getByText('Voucher hadiah dipilih', { exact: true })).toBeVisible(); }
    await cart('Kopi Loyalitas'); await dialog.getByLabel('Nomor HP pelanggan', { exact: true }).fill('081234567890'); await dialog.getByRole('button', { name: 'Daftarkan pelanggan', exact: true }).click(); await dialog.getByLabel('Nama pelanggan baru', { exact: true }).fill('Rina'); await dialog.getByRole('button', { name: 'Daftar dan pilih', exact: true }).click(); await ok();
    await dialog.getByLabel('Uang diterima', { exact: true }).fill('20000'); await dialog.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click(); await expect(page.getByRole('dialog', { name: /Pesanan #/ })).toContainText('+10 poin'); await shot('points-earned');
    const customer = (await api(loyalty + '/lookup?phone=081234567890', undefined, 'GET')).customer.id;
    const firstOrder = (await api('/api/v1/pos/' + merchant + '/orders', undefined, 'GET')).orders.data[0].id;
    await cart('Kopi Loyalitas'); await member(); await reward('Voucher kopi 5 ribu'); await expect(dialog.getByText(/Total/).first()).toBeVisible(); await dialog.getByLabel('Uang diterima', { exact: true }).fill('15000'); await dialog.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click(); await expect(page.getByRole('dialog', { name: /Pesanan #/ })).toContainText('Poin terkini 15');
    await cart('Teh Loyalitas', true); await member(); await reward('Teh Small gratis'); await expect(dialog.getByLabel('Uang diterima', { exact: true })).toHaveCount(0); await shot('free-product-checkout'); await dialog.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click(); await expect(page.getByRole('dialog', { name: /Pesanan #/ })).toContainText('+0 poin');
    await api('/api/v1/pos/' + merchant + '/orders/' + firstOrder + '/reverse', { request_id: randomUUID().replaceAll('-', ''), reason: 'Refund alur poin sintetis' });
    expect((await api(loyalty + '/customers/' + customer, undefined, 'GET')).balance).toBe(-5);
    await page.goto(base + '/customers'); await page.waitForLoadState('networkidle'); await page.getByRole('button', { name: 'Detail poin pelanggan', exact: true }).click(); await expect(page.getByRole('dialog')).toContainText('Poin perlu dipulihkan'); await shot('negative-points'); await page.getByRole('button', { name: 'Koreksi poin', exact: true }).click(); const correction = page.getByRole('dialog').filter({ has: page.getByLabel('Perubahan poin', { exact: true }) }); await correction.getByLabel('Perubahan poin', { exact: true }).fill('10'); await correction.getByLabel('Catatan', { exact: true }).fill('Pemulihan poin sintetis'); await correction.getByRole('button', { name: 'Simpan koreksi', exact: true }).click(); await ok(); expect((await api(loyalty + '/customers/' + customer, undefined, 'GET')).balance).toBe(5);
    // Parallel requests compete for the same wallet and then the same single-use voucher.
    const concurrent = await api(loyalty + '/customers', { name: 'Uji bersamaan', phone: '081299999999', request_id: randomUUID().replaceAll('-', '') });
    await api(loyalty + '/customers/' + concurrent.customer.id + '/adjustments', { delta: 5, reason: 'Persiapan uji bersamaan', request_id: randomUUID().replaceAll('-', '') });
    async function parallel(url, bodies) { return page.evaluate(async ({ url, bodies }) => Promise.all(bodies.map(async body => { const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify(body) }); return { status: response.status, data: await response.json() }; })), { url, bodies }); }
    const redemptions = await parallel(loyalty + '/customers/' + concurrent.customer.id + '/redemptions', [1,2].map(() => ({ promotion_id: fixedReward.id, request_id: randomUUID().replaceAll('-', '') }))); expect(redemptions.map(row => row.status).sort()).toEqual([200,422]); const personal = redemptions.find(row => row.status === 200).data;
    const checkoutBody = { customer_id: concurrent.customer.id, reward_voucher_id: personal.id, items: [{ product_id: product.id, quantity: 1, addon_ids: [] }], method: 'transfer', paid: true, expected_total_minor: 1500000 };
    const checkouts = await parallel('/api/v1/pos/' + merchant + '/checkout', [1,2].map(() => ({ ...checkoutBody, request_id: randomUUID().replaceAll('-', '') }))); expect(checkouts.map(row => row.status).sort()).toEqual([201,409]);
    await page.goto(base + '/customers'); await page.waitForLoadState('networkidle'); await page.getByRole('row').filter({ hasText: 'Uji bersamaan' }).getByRole('button', { name: 'Hapus', exact: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok();
    await choose(page, 'Data pelanggan', 'Dihapus'); await page.getByRole('row').filter({ hasText: 'Uji bersamaan' }).getByRole('button', { name: 'Pulihkan pelanggan', exact: true }).click(); await page.getByLabel('Catatan pemulihan', { exact: true }).fill('Kembali aktif pada uji loyalitas'); await page.getByRole('dialog').getByRole('button', { name: 'Pulihkan', exact: true }).click(); await ok(); await choose(page, 'Data pelanggan', 'Aktif'); await expect(page.getByRole('row').filter({ hasText: 'Uji bersamaan' })).toBeVisible();
    for (const theme of ['light', 'dark']) for (const width of [390,768,1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.goto(base + '/merchant/settings'); await page.getByRole('tab', { name: 'Poin pelanggan', exact: true }).click(); await expect(page.getByLabel('Poin per transaksi', { exact: true })).toHaveValue('10'); await shot('settings-' + theme + '-' + width);
        await page.goto(base + '/vouchers'); await page.waitForLoadState('networkidle'); if (width < 960) await page.locator('.v-expansion-panel-title:visible').filter({ hasText: 'Teh Small gratis' }).click(); const area = width < 960 ? page.locator('.v-expansion-panel').filter({ hasText: 'Teh Small gratis' }) : page.getByRole('row').filter({ hasText: 'Teh Small gratis' }); await area.getByRole('button', { name: 'Ubah promosi', exact: true }).filter({ visible: true }).click(); await expect(dialog.locator('.v-select').filter({ hasText: 'Varian hadiah' })).toContainText('Small'); await shot('reward-' + theme + '-' + width); await dialog.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
        await page.goto(base + '/customers'); await page.waitForLoadState('networkidle'); if (width < 960) await page.locator('.v-expansion-panel-title:visible').filter({ hasText: 'Rina' }).click(); const row = width < 960 ? page.locator('.v-expansion-panel').filter({ hasText: 'Rina' }) : page.getByRole('row').filter({ hasText: 'Rina' }); await row.getByRole('button', { name: 'Detail poin pelanggan', exact: true }).click(); await page.getByRole('dialog').getByRole('tab', { name: 'Riwayat poin', exact: true }).click(); await expect(page.getByRole('dialog')).toContainText('Koreksi refund'); await shot('ledger-' + theme + '-' + width); await page.getByRole('dialog').getByRole('button', { name: 'Tutup dialog', exact: true }).click();
        await cart('Kopi Loyalitas'); await member(); await dialog.getByRole('button', { name: 'Hadiah & voucher', exact: true }).click(); await page.getByRole('dialog').getByRole('tab', { name: 'Hadiah', exact: true }).click(); await expect(page.getByRole('dialog')).toContainText('Voucher kopi 5 ribu'); await shot('pos-member-' + theme + '-' + width); await page.getByRole('button', { name: 'Kembali ke pembayaran', exact: true }).click(); await dialog.getByRole('button', { name: 'Batal', exact: true }).click();
    }
    expect(failures).toEqual([]); console.log('Lulus: daftar via nomor, poin lunas, voucher nominal, gratis varian, refund negatif, koreksi, persaingan poin/voucher; 27 screenshot kedua tema.');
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
            $accounts = Illuminate\\Support\\Facades\\DB::table('loyalty_accounts')->whereIn('merchant_id',$merchants)->pluck('id');
            Illuminate\\Support\\Facades\\DB::table('loyalty_entries')->whereIn('account_id',$accounts)->delete();
            Illuminate\\Support\\Facades\\DB::table('loyalty_vouchers')->whereIn('merchant_id',$merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('loyalty_accounts')->whereIn('merchant_id',$merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('loyalty_actions')->whereIn('merchant_id',$merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('loyalty_settings')->whereIn('merchant_id',$merchants)->delete();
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



