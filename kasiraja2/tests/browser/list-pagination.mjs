import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const output = path.resolve('docs/screenshots/list-pagination');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const errors = [];
function contrast(a, b) {
    const luminance = color => color.match(/[\d.]+/g).slice(0, 3).map(Number).map(v => v / 255).map(v => v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4).reduce((n, v, i) => n + v * [.2126, .7152, .0722][i], 0);
    const x = luminance(a), y = luminance(b);
    return (Math.max(x, y) + .05) / (Math.min(x, y) + .05);
}
try {
    for (const theme of ['light', 'dark']) for (const width of [390, 1440]) {
        const page = await browser.newPage({ viewport: { width, height: 1000 } });
        page.on('pageerror', error => errors.push(error.message));
        await page.addInitScript(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.route('**/api/v1/merchant-context', route => route.fulfill({ json: { active_merchant_id: 1, owns_active_tenant: false, merchants: [{ id: 1, name: 'Cabang QA', timezone: 'Asia/Jakarta' }], permissions: ['catalog.manage', 'pos.use', 'merchant.settings.manage'] } }));
        const categories = Array.from({ length: 21 }, (_, i) => ({ id: i + 1, name: 'Kategori ' + (i + 1), name_en: null, code: 'K' + i, sort_order: i, parent_id: null, archived_at: null }));
        await page.route('**/api/v1/catalog/1/categories**', route => route.fulfill({ json: { categories, can_manage: true } }));
        await page.route('**/api/v1/catalog/1/products?**', route => {
            const current = Number(new URL(route.request().url()).searchParams.get('page') ?? 1);
            const all = Array.from({ length: 32 }, (_, i) => ({ id: i + 1, name: 'Produk ' + (i + 1), sku: 'SKU' + i, description: null, category_name: 'Kategori 1', subcategory_name: null, thumbnail_url: null, effective_selling_price: '22000', branch_selling_price: null, effective_available: true, classification_archived: false }));
            return route.fulfill({ json: { products: all.slice((current - 1) * 25, current * 25), page: current, last_page: 2, quota: { enabled: true, limit: 100, used: 32 } } });
        });
        await page.goto(base + '/categories');
        const pagination = page.getByRole('navigation', { name: 'Navigasi halaman data', exact: true });
        await expect(pagination).toContainText('Halaman 1 dari 3');
        await expect(page.locator('tbody tr')).toHaveCount(10);
        await pagination.locator('.v-pagination__item').filter({ hasText: /^2$/ }).locator('button').click();
        await expect(page.locator('tbody tr').first().locator('td').first()).toHaveText('11');
        if (width < 960) await expect(page.locator('.v-expansion-panel-title').first()).toContainText('11.');
        await pagination.locator('.v-pagination__item').filter({ hasText: /^3$/ }).locator('button').click();
        await expect(page.locator('tbody tr')).toHaveCount(1);
        await expect(page.locator('tbody tr').first().locator('td').first()).toHaveText('21');
        await page.screenshot({ path: path.join(output, 'categories-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        await page.goto(base + '/products');
        await expect(pagination).toContainText('Halaman 1 dari 2');
        const second = pagination.locator('.v-pagination__item').filter({ hasText: /^2$/ }).locator('button');
        await second.focus(); await page.keyboard.press('Enter');
        await expect(page.locator('tbody tr')).toHaveCount(7);
        await expect(page.locator('tbody tr').first().locator('td').first()).toHaveText('26');
        const currentPage = pagination.locator('.v-pagination__item--is-active button');
        await expect.poll(() => currentPage.evaluate(element => getComputedStyle(element).backgroundColor)).toMatch(/^rgb\(/);
        expect(await currentPage.locator('.v-btn__overlay').evaluate(element => getComputedStyle(element).opacity)).toBe('0');
        const pageColor = await currentPage.evaluate(element => { const s = getComputedStyle(element); return { color: s.color, background: s.backgroundColor, opacity: s.opacity }; });
        expect(pageColor.opacity).toBe('1');
        expect(contrast(pageColor.color, pageColor.background)).toBeGreaterThanOrEqual(4.5);
        if (width < 960) await expect(page.locator('.v-expansion-panel-title').first()).toContainText('26.');
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
        await page.screenshot({ path: path.join(output, 'products-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        const button = page.getByRole('link', { name: 'Tambah produk', exact: true });
        const normal = await button.evaluate(element => { const s = getComputedStyle(element); return { color: s.color, background: s.backgroundColor, height: element.getBoundingClientRect().height }; });
        expect(contrast(normal.color, normal.background)).toBeGreaterThanOrEqual(4.5);
        await button.hover();
        const hover = await button.evaluate(element => { const s = getComputedStyle(element); return { color: s.color, background: s.backgroundColor }; });
        expect(contrast(hover.color, hover.background)).toBeGreaterThanOrEqual(4.5);
        await page.route('**/api/v1/pos/1/catalog?**', route => route.fulfill({ json: {
            products: { data: [{ id: 1, name: 'Kopi QA', sku: 'QA', category_name: 'Kopi', price_minor: 2200000, thumbnail_url: null, variants: [], groups: [] }], current_page: 1, last_page: 1 }, categories: [], current_shift: { id: 1, name: 'Shift QA' }, can_checkout: true,
        } }));
        await page.goto(base + '/pos');
        await expect(page.getByText('Kopi QA', { exact: true })).toBeVisible();
        await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
        const checkout = page.getByRole('button', { name: 'Checkout', exact: true });
        await expect(checkout).toBeDisabled();
        await expect.poll(() => checkout.evaluate(element => getComputedStyle(element).backgroundColor)).not.toBe('');
        const disabledColor = await checkout.evaluate(element => getComputedStyle(element).backgroundColor);
        await checkout.hover({ force: true });
        expect(await checkout.evaluate(element => getComputedStyle(element).backgroundColor)).toBe(disabledColor);
        await expect(pagination).toContainText('Halaman 1 dari 1');
        await expect(pagination.locator('.v-pagination__item--is-active button')).toHaveText('1');
        expect(await pagination.locator('.v-pagination__item--is-active button').evaluate(element => getComputedStyle(element).opacity)).toBe('1');
        expect(await pagination.locator('.v-pagination__item--is-active .v-btn__overlay').evaluate(element => getComputedStyle(element).opacity)).toBe('0');
        await page.screenshot({ path: path.join(output, 'pos-disabled-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        await page.getByRole('button', { name: 'Tambah', exact: true }).click();
        await expect(checkout).toBeEnabled();
        const activeColor = await checkout.evaluate(element => { const s = getComputedStyle(element); return { color: s.color, background: s.backgroundColor }; });
        expect(contrast(activeColor.color, activeColor.background)).toBeGreaterThanOrEqual(4.5);
        await page.screenshot({ path: path.join(output, 'pos-active-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        await page.close();
    }
    expect(errors).toEqual([]);
    console.log('Nomor urut halaman 2/3, pagination server/lokal, keyboard, accordion, serta kontras tombol dan Checkout aktif/nonaktif lulus; 16 screenshot.');
} finally { await browser.close(); }
