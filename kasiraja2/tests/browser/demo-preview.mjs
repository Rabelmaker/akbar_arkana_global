import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const output = path.resolve('docs/screenshots/demo');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = [];
page.on('pageerror', error => errors.push(error.message));
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('demo.operasional@kasiraja.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('DemoKasirAja2026!');
    await page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true }).click();
    await expect(page).toHaveURL(base + '/dashboard');
    await page.getByRole('button', { name: 'Cabang aktif', exact: true }).click();
    await page.getByText('Demo Pusat', { exact: true }).click();
    await expect(page.getByRole('button', { name: 'Cabang aktif', exact: true })).toContainText('Demo Pusat');
    for (const theme of ['light', 'dark']) for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const [slug, api] of [['dashboard', '/insights/'], ['pos', '/pos/'], ['customer-orders', '/customer-orders/'], ['customer-menu', '/menu-links/']]) {
            const response = page.waitForResponse(response => response.url().includes('/api/v1') && response.url().includes(api) && response.status() === 200);
            await page.goto(base + '/' + slug); await response;
            await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.screenshot({ path: path.join(output, slug + '-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
    }
    expect(errors).toEqual([]);
    console.log('Login demo dan 16 pratinjau data seeder berhasil tanpa perubahan transaksi.');
} finally { await browser.close(); }
