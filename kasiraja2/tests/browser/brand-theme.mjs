import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const output = path.resolve('docs/screenshots/brand-theme');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage();
const errors = [];
page.on('pageerror', error => errors.push(error.message));
try {
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(base + '/login');
        await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const slug of ['login', 'register']) {
            await page.goto(base + '/' + slug);
            const app = page.locator('.v-application');
            await expect(app).toHaveClass(new RegExp('v-theme--' + theme));
            const logo = page.locator('.brand-logo.brand-' + theme + ':visible');
            await expect(logo).toHaveCount(1);
            await expect(logo).toHaveAttribute('src', '/kasiraja-' + theme + '.png?v=3');
            await expect.poll(() => logo.evaluate(image => image.complete && image.naturalWidth > 0)).toBeTruthy();
            expect(await logo.evaluate(image => Math.abs(image.clientWidth / image.clientHeight - image.naturalWidth / image.naturalHeight) < 0.05)).toBeTruthy();
            const colors = await app.evaluate(element => {
                const style = getComputedStyle(element);
                return ['primary', 'background', 'surface'].map(token => style.getPropertyValue('--v-theme-' + token).trim());
            });
            expect(colors).toEqual(theme === 'light' ? ['0,170,19', '255,255,255', '247,247,247'] : ['100,219,117', '16,21,28', '25,35,47']);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({ path: path.join(output, slug + '-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
    }
    expect(errors).toEqual([]);
    console.log('Logo, proporsi, token tema, dan 16 tampilan autentikasi lulus.');
} finally {
    await browser.close();
}
