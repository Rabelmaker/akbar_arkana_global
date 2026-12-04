import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const output = path.resolve('docs/screenshots/cafe-catalog');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const failures = [];
page.on('pageerror', error => failures.push(error.message));
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill(process.env.KASIRAJA_DEMO_EMAIL ?? 'demo.operasional@kasiraja.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill(process.env.KASIRAJA_DEMO_PASSWORD ?? 'DemoKasirAja2026!');
    await page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/);
    await page.goto(base + '/products');
    const merchant = await page.evaluate(async () => {
        const result = await fetch('/api/v1/merchant-context', { headers: { Accept: 'application/json' } });
        return (await result.json()).active_merchant_id;
    });
    const products = [];
    for (let current = 1; current <= 5; current++) {
        const result = await page.evaluate(async ({ merchant, current }) => {
            const response = await fetch('/api/v1/catalog/' + merchant + '/products?q=CF50-&page=' + current, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Katalog demo tidak dapat dibaca.');
            return await response.json();
        }, { merchant, current });
        products.push(...result.products);
    }
    expect(products).toHaveLength(50);
    for (const product of products) {
        expect(product.thumbnail_url).toBeTruthy();
        const image = await page.request.get(base + product.thumbnail_url);
        expect(image.ok(), product.name).toBeTruthy();
        expect(image.headers()['content-type']).toContain('image/webp');
    }
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.goto(base + '/pos');
        await expect(page.locator('.pos-product').first()).toBeVisible();
        await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
        await page.getByLabel('Cari nama, SKU, atau barcode', { exact: true }).fill('CF50-');
        await expect(page.getByLabel('Cari nama, SKU, atau barcode', { exact: true })).toHaveValue('CF50-');
        await expect.poll(() => page.locator('.pos-product').count()).toBeGreaterThan(0);
        await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
        await expect(page.locator('.pos-product img').first()).toBeVisible();
        await expect.poll(() => page.locator('.pos-product img').evaluateAll(images => images.every(image => image.complete && image.naturalWidth > 0))).toBeTruthy();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
        await page.screenshot({ path: path.join(output, 'pos-' + theme + '-' + width + '.png'), animations: 'disabled' });
        await page.goto(base + '/recipes');
        await expect(page.locator('tbody tr').first()).toBeAttached();
        await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
        await page.getByLabel('Cari produk', { exact: true }).fill('Nasi Goreng Kampung');
        await expect(page.getByLabel('Cari produk', { exact: true })).toHaveValue('Nasi Goreng Kampung');
        
        const row = width < 960 ? page.locator('.v-expansion-panel').filter({ hasText: 'Nasi Goreng Kampung' }) : page.locator('tbody tr').filter({ hasText: 'Nasi Goreng Kampung' });
        if (width < 960) await row.locator('.v-expansion-panel-title').click();
        await expect(row.getByRole('button', { name: 'Edit', exact: true })).toBeVisible();
        await page.screenshot({ path: path.join(output, 'recipe-table-' + theme + '-' + width + '.png'), animations: 'disabled' });
        await row.getByRole('button', { name: 'Edit', exact: true }).click();
        const dialog = page.getByRole('dialog').filter({ has: page.locator('form') });
        await expect(dialog.getByLabel('Cari produk atau bahan baku', { exact: true })).toHaveCount(0);
        await expect(dialog.getByLabel('Pemakaian per porsi', { exact: true })).toHaveCount(8);
        await page.screenshot({ path: path.join(output, 'recipe-form-' + theme + '-' + width + '.png'), animations: 'disabled' });
        await dialog.getByRole('button', { name: 'Batal', exact: true }).click();
    }
    expect(failures).toEqual([]);
    console.log('Lulus: 50 produk dan 50 thumbnail lokal, katalog POS bergambar, resep 8 bahan; 18 screenshot kedua tema dan 390/768/1440 px. Tidak mengubah data operasional demo.');
} catch (error) {
    await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true });
    throw error;
} finally {
    await browser.close();
}

