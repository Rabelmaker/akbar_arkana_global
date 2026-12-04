import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const out = path.resolve('docs/screenshots/live-lists');
await mkdir(out, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
let page = await context.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
async function login(email, password) {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
}
async function ready(route) {
    const loaded = page.waitForResponse(response => response.request().method() === 'GET' && response.url().includes('/api/v1/') && !/merchant-context|preferences|translations/.test(response.url()));
    await page.goto(base + route);
    await loaded;
    await page.waitForLoadState('networkidle');
    await expect(page.locator('.list-pagination').first()).toBeVisible();
    await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
    await expect(page.getByLabel('Baris per halaman', { exact: true }).first()).toHaveValue('10');
}
async function size(value, index = 0) {
    const input = page.getByLabel('Baris per halaman', { exact: true }).nth(index);
    await expect(input).toBeEnabled();
    await input.press('ArrowDown');
    await page.getByRole('option', { name: String(value), exact: true }).click();
    await expect(page.getByLabel('Baris per halaman', { exact: true }).nth(index)).toHaveValue(String(value));
    await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
}
async function shot(name) {
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    await page.screenshot({ path: path.join(out, name + '.png'), animations: 'disabled' });
}
try {
    await login('demo.operasional@kasiraja.test', 'DemoKasirAja2026!');
    if (process.env.KASIRAJA_VISUAL_ONLY === '1') {
        for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
            await ready('/products');
            await page.getByLabel('Cari produk', { exact: true }).fill('Cold Brew');
            await expect(page.locator('tbody tr')).toHaveCount(1);
            if (width < 960) await expect(page.locator('.v-expansion-panel-title').filter({ hasText: 'Cold Brew' })).toContainText('Varian');
            await shot('products-' + theme + '-' + width);
        }
        console.log('Lulus: layout filter produk dan penanda varian mobile; enam screenshot diperbarui.');
    } else {
    // Every main operational list exposes the shared 10/25/50/100 control.
    for (const route of ['/products', '/ingredients', '/packaging', '/recipes', '/pos', '/orders', '/shifts', '/cashflow', '/discounts', '/vouchers', '/customers', '/tables', '/customer-orders', '/customer-menu', '/add-ons', '/categories', '/subcategories', '/staff', '/reports']) {
        console.log('Memeriksa', route);
        await ready(route);
        await size(25);
        expect(await page.getByRole('button', { name: /^(Cari|Terapkan|Tampilkan)( filter)?$/ }).count()).toBe(0);
    }
    await ready('/products');
    await expect(page.locator('tbody tr')).toHaveCount(10);
    await size(25); await expect(page.locator('tbody tr')).toHaveCount(25);
    await page.locator('.v-pagination__next button').click();
    await expect(page.locator('tbody tr').first().locator('td').first()).toHaveText('26');
    await page.getByLabel('Cari produk', { exact: true }).fill('Cold Brew');
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await expect(page.locator('tbody tr').first().locator('td').first()).toHaveText('1');
    await expect(page.locator('tbody')).toContainText('Varian');
    await ready('/products');
    await page.locator('.v-select').filter({ hasText: 'Varian produk' }).click();
    await page.getByRole('option', { name: 'Dengan varian', exact: true }).click();
    await size(50); await expect(page.locator('tbody tr')).toHaveCount(18);
    await expect(page.locator('tbody')).not.toContainText('DEMO-');

    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const route of ['/products', '/ingredients', '/recipes', '/pos']) {
            await ready(route);
            const input = page.getByLabel(route === '/products' ? 'Cari produk' : route === '/ingredients' ? 'Cari data' : route === '/recipes' ? 'Cari produk' : 'Cari nama, SKU, atau barcode', { exact: true });
            const term = route === '/ingredients' ? 'Biji kopi arabika' : route === '/recipes' ? 'Nasi Goreng Kampung' : 'Cold Brew';
            await input.fill(term);
            await expect.poll(async () => {
                const body = await page.locator('body').innerText();
                return route === '/pos' ? body.includes('Pilih varian') && await page.locator('.pos-product').count() === 1 : await page.locator('tbody tr').count() === 1;
            }).toBeTruthy();
            await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            await shot(route.slice(1) + '-' + theme + '-' + width);
            if (route === '/pos' && width === 1440) {
                await page.getByRole('button', { name: 'Tambah', exact: true }).click();
                const dialog = page.getByRole('dialog').filter({ has: page.locator('form') });
                await expect(dialog.locator('.v-select').filter({ hasText: 'Varian' })).toBeVisible();
                await shot('variant-choice-' + theme);
                await dialog.getByRole('button', { name: 'Batal', exact: true }).click();
            }
        }
    }
    const merchant = await page.evaluate(async () => (await (await fetch('/api/v1/merchant-context', { headers: { Accept: 'application/json' } })).json()).active_merchant_id);
    const link = await page.evaluate(async merchant => (await (await fetch('/api/v1/menu-links/' + merchant, { headers: { Accept: 'application/json' } })).json()).links.data.find(row => row.url), merchant);
    expect(link).toBeTruthy();
    await ready(new URL(link.url, base).pathname);
    await page.getByLabel('Cari menu', { exact: true }).fill('Cold Brew');
    await expect(page.locator('.public-menu .v-card').filter({ hasText: 'Cold Brew' })).toBeVisible();
    await shot('public-live-filter');

    await context.close();
    const adminContext = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    page = await adminContext.newPage(); page.on('pageerror', error => errors.push(error.message));
    await login('demo.platform@kasiraja.test', 'DemoPlatform2026!');
    for (const route of ['/platform/tenants', '/platform/plans', '/platform/history', '/platform/branches', '/platform/referrals', '/platform/cashflow', '/platform/reports']) {
        await ready(route); await size(25);
        expect(await page.getByRole('button', { name: /^(Cari|Terapkan|Tampilkan)( filter)?$/ }).count()).toBe(0);
    }
    await ready('/platform/branches');
    await page.getByLabel('Cari cabang, tenant, atau email pemilik', { exact: true }).fill('Demo Cabang');
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await shot('platform-live-filter');
    expect(errors).toEqual([]);
    console.log('Lulus: default 10 dan pilihan ukuran pada 26 daftar cabang/platform, nomor halaman 26, filter langsung, 18 produk bervarian, pilihan varian POS dan menu publik; 28 screenshot. Tidak menyimpan transaksi.');
    }
} catch (error) {
    await page.screenshot({ path: path.join(out, 'failure.png'), fullPage: true, animations: 'disabled' });
    throw error;
} finally {
    await browser.close();
}
