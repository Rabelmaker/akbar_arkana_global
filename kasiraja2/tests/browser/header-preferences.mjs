import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const output = path.resolve('docs/screenshots/header-preferences');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const errors = [];
try {
    for (const width of [390, 768, 1440]) {
        const page = await browser.newPage({ viewport: { width, height: 1000 } });
        page.on('pageerror', error => errors.push(error.message));
        let active = 1;
        await page.route('**/api/v1/merchant-context', async route => {
            if (route.request().method() === 'PUT') active = route.request().postDataJSON().merchant_id;
            await route.fulfill({ json: { active_merchant_id: active, owns_active_tenant: true,
                merchants: [{ id: 1, name: 'Cabang Kemang', timezone: 'Asia/Jakarta' }, { id: 2, name: 'Cabang Senopati', timezone: 'Asia/Jakarta' }],
                permissions: ['pos.use', 'catalog.manage', 'merchant.settings.manage', 'staff.manage', 'roles.manage'] } });
        });
        await page.route('**/api/v1/insights/*/dashboard**', route => {
            const day = { date: '2026-12-01', paid_count: 0, pending_count: 0, sales_minor: 0, refund_minor: 0, net_sales_minor: 0, income_minor: 0, expense_minor: 0, net_cashflow_minor: 0, discount_minor: 0 };
            return route.fulfill({ json: { start: day.date, end: day.date, timezone: 'Asia/Jakarta', daily: [day], totals: day,
                today: day, active_shifts: 0, empty_stock_count: 0, empty_stock: [], recent_orders: [] } });
        });
        await page.goto(base + '/dashboard');
        await expect(page.getByRole('button', { name: 'Cabang aktif', exact: true })).toContainText('Cabang Kemang');
        await page.getByRole('button', { name: 'Cabang aktif', exact: true }).click();
        await page.getByText('Cabang Senopati', { exact: true }).click();
        await expect(page.getByRole('button', { name: 'Cabang aktif', exact: true })).toContainText('Cabang Senopati');
        expect(active).toBe(2);
        await expect(page.getByRole('button', { name: 'Aktifkan tema gelap', exact: true })).toBeVisible();
        for (const theme of ['light', 'dark']) {
            if (theme === 'dark') await page.getByRole('button', { name: 'Aktifkan tema gelap', exact: true }).click();
            await expect(page.locator('.v-application')).toHaveClass(new RegExp('v-theme--' + theme));
            await expect.poll(() => page.evaluate(() => localStorage.getItem('kasiraja.theme'))).toBe(theme);
            await page.getByRole('button', { name: 'Bahasa', exact: true }).click();
            await expect(page.getByText('Sistem', { exact: true })).toHaveCount(0);
            await expect(page.getByText('English', { exact: true })).toBeVisible();
            await page.getByText('English', { exact: true }).click();
            await expect(page.locator('html')).toHaveAttribute('lang', 'en');
            await expect(page.getByRole('button', { name: 'Language', exact: true }).locator('img')).toHaveAttribute('src', '/flags/en.svg');
            await expect(page.getByRole('button', { name: 'Active branch', exact: true })).toContainText('Cabang Senopati');
            await page.getByRole('button', { name: 'Language', exact: true }).click();
            await page.getByText('Bahasa Indonesia', { exact: true }).click();
            await expect(page.locator('html')).toHaveAttribute('lang', 'id');
            await expect(page.getByRole('button', { name: 'Bahasa', exact: true }).locator('img')).toHaveAttribute('src', '/flags/id.svg');
            await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.screenshot({ path: path.join(output, 'header-' + theme + '-' + width + '.png'), animations: 'disabled' });
            if (width < 1280) await page.getByRole('button', { name: 'Buka navigasi', exact: true }).click();
            const logo = page.locator('.nav-brand .app-brand-link');
            await expect(logo).toBeVisible();
            expect((await logo.boundingBox()).width).toBe(120);
            await page.screenshot({ path: path.join(output, 'sidebar-' + theme + '-' + width + '.png'), animations: 'disabled' });
            const sidebar = page.locator('.materialize-navigation .v-navigation-drawer__content');
            await sidebar.hover();
            await sidebar.evaluate(element => { element.scrollTop = element.scrollHeight; });
            await expect.poll(() => sidebar.evaluate(element => Math.abs(element.scrollHeight - element.clientHeight - element.scrollTop))).toBeLessThan(2);
            await page.screenshot({ path: path.join(output, 'sidebar-scroll-' + theme + '-' + width + '.png'), animations: 'disabled' });
            await sidebar.evaluate(element => { element.scrollTop = 0; });
            await expect.poll(() => sidebar.evaluate(element => element.scrollTop)).toBeLessThan(2);
            if (width < 1280) {
                const scrim = page.locator('.v-navigation-drawer__scrim');
                const bounds = await scrim.boundingBox();
                await scrim.click({ position: { x: bounds.width - 12, y: 200 } });
                await expect(scrim).toHaveCount(0);
            }
        }
        await page.reload();
        await expect(page.locator('.v-application')).toHaveClass(/v-theme--dark/);
        await page.getByRole('button', { name: 'Aktifkan tema terang', exact: true }).click();
        await expect(page.locator('.v-application')).toHaveClass(/v-theme--light/);
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.getByRole('button', { name: 'Aktifkan tema gelap', exact: true }).click();
        await expect(page.locator('.v-application')).toHaveClass(/v-theme--dark/);
        const buttonStyles = [];
        for (const theme of ['light', 'dark']) {
            await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
            await page.goto(base + '/login');
            const button = page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true });
            await expect(button).toBeVisible();
            buttonStyles.push(await button.evaluate(element => {
                const style = getComputedStyle(element);
                return { height: element.getBoundingClientRect().height, fontSize: style.fontSize, fontWeight: style.fontWeight, padding: style.padding };
            }));
        }
        expect(buttonStyles[0]).toEqual(buttonStyles[1]);
        await page.close();
    }
    expect(errors).toEqual([]);
    console.log('Header, pilihan cabang, logo, scrollbar, ukuran tombol kedua tema, bendera, persistensi, dan reduced motion lulus; 18 screenshot.');
} finally { await browser.close(); }
