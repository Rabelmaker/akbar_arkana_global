import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const output = path.resolve('docs/screenshots/navigation-reports');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(e.message));
async function login(email, password) {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true }).click();
}
try {
    await login('demo.operasional@kasiraja.test', 'DemoKasirAja2026!');
    await expect(page).toHaveURL(base + '/dashboard');
    const context = await page.evaluate(async () => (await fetch('/api/v1/merchant-context', { headers: { Accept: 'application/json' } })).json());
    const catalog = await page.evaluate(async merchant => (await fetch('/api/v1/catalog/' + merchant + '/products', { headers: { Accept: 'application/json' } })).json(), context.active_merchant_id);
    const product = catalog.products[0].id;
    for (const theme of ['light', 'dark']) for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const [slug, route] of [['new', '/products/new'], ['import', '/products/import?mode=prices#preview'], ['edit', '/products/' + product + '/edit']]) {
            await page.goto(base + route);
            await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            if (width < 1280) await page.getByRole('button', { name: 'Buka navigasi', exact: true }).click();
            const menu = page.locator('.sidebar-menu').getByRole('link', { name: 'Produk', exact: true });
            await expect(menu).toHaveClass(/v-list-item--active/);
            await expect(menu).toHaveAttribute('aria-current', 'page');
            await expect(page.locator('.sidebar-menu .v-list-item--active')).toHaveCount(1);
            await menu.scrollIntoViewIfNeeded();
            await page.screenshot({ path: path.join(output, 'product-' + slug + '-' + theme + '-' + width + '.png'), animations: 'disabled' });
            if (width < 1280) await page.locator('.v-navigation-drawer__scrim').click({ position: { x: width - 10, y: 150 } });
        }
        await page.goBack();
        await expect(page.locator('.sidebar-menu').getByRole('link', { name: 'Produk', exact: true })).toHaveClass(/v-list-item--active/);
        await page.goForward();
        await expect(page.locator('.sidebar-menu').getByRole('link', { name: 'Produk', exact: true })).toHaveClass(/v-list-item--active/);
    }
    await page.context().clearCookies();
    await login('demo.platform@kasiraja.test', 'DemoPlatform2026!');
    await expect(page).toHaveURL(base + '/platform/tenants');
    for (const theme of ['light', 'dark']) for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.goto(base + '/platform/reports');
        await expect(page.getByText('Status langganan saat ini', { exact: true })).toBeVisible();
        await page.getByLabel('Tanggal mulai', { exact: true }).fill('2026-11-01');
        await page.getByLabel('Tanggal selesai', { exact: true }).fill('2026-12-01');
        await page.getByLabel('Sertakan akun demo', { exact: true }).check();
        
        await expect(page.getByText('Laporan ini mencakup akun demo.', { exact: true })).toBeVisible();
        const nav = page.getByRole('navigation', { name: 'Navigasi halaman data', exact: true });
        await expect(nav).toContainText('Halaman 1 dari 3');
        await nav.locator('.v-pagination__item').filter({ hasText: /^2$/ }).getByRole('button').click();
        await expect(page.locator('tbody tr').first().locator('td').first()).toHaveText('16');
        if (width < 960) await page.locator('.v-expansion-panel-title').first().click();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
        const download = page.waitForEvent('download');
        await page.getByRole('button', { name: 'Ekspor CSV', exact: true }).click();
        expect((await download).suggestedFilename()).toBe('langganan-2026-11-01-2026-12-01.csv');
        await page.screenshot({ path: path.join(output, 'report-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        await expect(page.locator('.sidebar-menu').getByRole('link', { name: 'Laporan langganan', exact: true })).toHaveClass(/v-list-item--active/);
    }
    expect(errors).toEqual([]);
    console.log('Menu Produk aktif di tambah/impor/ubah, query/hash dan back/forward; laporan langganan, tanggal, demo, pagination dan CSV lulus; 16 screenshot.');
} catch (e) { await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }); throw e; }
finally { await browser.close(); }
