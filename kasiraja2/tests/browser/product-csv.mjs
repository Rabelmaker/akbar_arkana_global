import { chromium, expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const password = process.env.KASIRAJA_ADMIN_PASSWORD;
if (!password) throw new Error('Missing QA Admin password');
const browser = await chromium.launch({ executablePath: process.env.KASIRAJA_BROWSER_PATH });
try {
    const page = await browser.newPage({ acceptDownloads: true });
    await page.goto(base + '/login', { waitUntil: 'domcontentloaded' });
    await page.getByLabel('Email', { exact: true }).fill('admin@kasiraja.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Masuk ke KasirAja' }).click();
    await page.getByRole('link', { name: 'Produk', exact: true }).click();
    const exported = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Ekspor CSV' }).click();
    expect((await exported).suggestedFilename()).toBe('produk-kasiraja.csv');
    const exportedWorkbook = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Ekspor XLSX' }).click();
    const workbook = await exportedWorkbook;
    expect(workbook.suggestedFilename()).toBe('produk-kasiraja.xlsx');
    expect((await readFile(await workbook.path())).subarray(0, 2).toString()).toBe('PK');

    await page.getByRole('link', { name: 'Impor produk' }).click();
    await expect(page.getByRole('heading', { name: 'Impor produk' })).toBeVisible();
    const template = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Unduh template CSV' }).click();
    expect((await template).suggestedFilename()).toBe('template-produk.csv');
    const header = 'name,sku,barcode,description,category_code,category_name,subcategory_code,subcategory_name,selling_price,cost_price,type,is_active';
    await page.getByLabel('Berkas CSV atau XLSX').setInputFiles({
        name: 'catalog-check.csv', mimeType: 'text/csv',
        buffer: Buffer.from(header + '\nProduk QA,CSV-QA-1,,,NOT-A-TENANT-CATEGORY,,,,1500,,retail,1\n'),
    });
    await page.getByRole('button', { name: 'Periksa berkas' }).click();
    await expect(page.getByRole('row').filter({ hasText: 'CSV-QA-1' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Impor produk', exact: true })).toBeDisabled();
    const templateWorkbook = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Unduh template XLSX' }).click();
    const empty = await templateWorkbook;
    expect(empty.suggestedFilename()).toBe('template-produk.xlsx');
    await page.getByLabel('Berkas CSV atau XLSX').setInputFiles({
        name: 'template-produk.xlsx',
        mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        buffer: await readFile(await empty.path()),
    });
    await page.getByRole('button', { name: 'Periksa berkas' }).click();
    await expect(page.getByRole('alert')).toContainText('XLSX belum berisi produk.');
    await page.getByLabel('Mode impor').selectOption('prices');
    await page.getByLabel('Berkas CSV atau XLSX').setInputFiles({
        name: 'price-check.csv', mimeType: 'text/csv',
        buffer: Buffer.from(header + '\n,CSV-QA-UNKNOWN-SKU,,,,,,,1500,,,\n'),
    });
    await page.getByRole('button', { name: 'Periksa berkas' }).click();
    await expect(page.getByRole('row').filter({ hasText: 'CSV-QA-UNKNOWN-SKU' })).toContainText('SKU tidak ditemukan');
    await expect(page.getByRole('button', { name: 'Simpan perubahan harga' })).toBeDisabled();
    console.log('Ekspor, impor, dan pratinjau pembaruan harga lulus di Herd.');
} finally {
    await browser.close();
}



