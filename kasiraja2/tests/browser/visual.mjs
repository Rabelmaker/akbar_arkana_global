import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const output = resolve('storage/app/visual-qa');
const template = process.env.KASIRAJA_MATERIALIZE_PATH;
const routes = {
    '/login': 'auth-login-cover',
    '/register': 'auth-register-cover',
    '/dashboard': 'dashboards-analytics',
    '/products': 'app-ecommerce-product-list',
    '/products/new': 'app-ecommerce-product-add',
    '/categories': 'app-ecommerce-category-list',
    '/roles': 'app-access-roles',
    '/merchant/settings': 'pages-account-settings-account',
    '/pos': 'app-ecommerce-product-list',
};
const viewports = {
    desktop: { width: 1440, height: 1000 },
    laptop: { width: 1280, height: 800 },
    tablet: { width: 820, height: 1180 },
    mobile: { width: 390, height: 844 },
};

await mkdir(output, { recursive: true });
const browser = await chromium.launch({
    executablePath: process.env.KASIRAJA_BROWSER_PATH,
    headless: true,
});
try {
    for (const [device, viewport] of Object.entries(viewports)) {
        for (const theme of ['light', 'dark']) {
            const context = await browser.newContext({ viewport, colorScheme: theme });
            await context.addInitScript((theme) => localStorage.setItem('kasiraja.theme', theme), theme);
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', (error) => errors.push(error.message));
            for (const [route, demo] of Object.entries(routes)) {
                const response = await page.goto(base + route, { waitUntil: 'domcontentloaded' });
                if (!response?.ok()) throw new Error(route + ' HTTP ' + response?.status());
                await page.locator('h1').waitFor();
                const root = page.locator('html');
                if (await root.getAttribute('data-bs-theme') !== theme) throw new Error(route + ' wrong theme');
                if (await root.evaluate((node) => node.scrollWidth > innerWidth + 1)) throw new Error(route + ' viewport overflow at ' + device);
                if (errors.length) throw new Error(route + ' ' + errors.join(', '));
                await page.screenshot({ path: resolve(output, device + '-' + theme + '-' + route.slice(1).replace('/', '-') + '.png'), animations: 'disabled' });
                if (template && device === 'desktop' && theme === 'light') {
                    const reference = await context.newPage();
                    await reference.goto(pathToFileURL(resolve(template, 'html/vertical-menu-template-no-customizer', demo + '.html')).href, { waitUntil: 'domcontentloaded' });
                    await reference.screenshot({ path: resolve(output, 'reference-' + demo + '.png'), animations: 'disabled' });
                    await reference.close();
                }
            }
            await page.goto(base + '/roles');
            const role = page.getByRole('button', { name: 'Lihat izin' }).first();
            await role.focus();
            await page.keyboard.press('Enter');
            const dialog = page.getByRole('dialog', { name: 'Pemilik merchant' });
            await expect(dialog).toBeVisible();
            await expect(dialog.getByRole('button', { name: 'Tutup' })).toBeFocused();
            await page.keyboard.press('Escape');
            await expect(dialog).toBeHidden();
            await expect(role).toBeFocused();

            await page.getByRole('combobox', { name: 'Tema' }).selectOption('system');
            await page.emulateMedia({ colorScheme: theme === 'light' ? 'dark' : 'light' });
            await expect(page.locator('html')).toHaveAttribute('data-bs-theme', theme === 'light' ? 'dark' : 'light');
            await page.getByRole('combobox', { name: 'Bahasa' }).selectOption('en');
            await expect(page.getByRole('heading', { name: 'Roles and permissions' })).toBeVisible();
            await page.getByRole('combobox', { name: 'Language' }).selectOption('id');

            if (device === 'mobile') {
                const toggle = page.getByRole('button', { name: 'Navigasi', exact: true });
                await expect(page.locator('#layout-menu')).toHaveAttribute('inert', '');
                await toggle.focus();
                await page.keyboard.press('Enter');
                await expect(page.getByRole('link', { name: 'Dasbor', exact: true })).toBeFocused();
                await page.keyboard.press('Escape');
                await expect(toggle).toBeFocused();
                await toggle.click();
                await page.getByRole('link', { name: 'Produk', exact: true }).click();
                await page.getByRole('heading', { name: 'Daftar produk' }).waitFor();
            }
            await context.close();
            console.log(device, theme, 'OK');
        }
    }
} finally {
    await browser.close();
}


