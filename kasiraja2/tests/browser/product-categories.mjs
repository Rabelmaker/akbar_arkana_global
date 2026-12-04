import { chromium, expect } from '@playwright/test';
const base = process.env.KASIRAJA_TEST_URL ?? 'http://127.0.0.1:8092';
const password = process.env.KASIRAJA_ADMIN_PASSWORD;
if (!password) throw new Error('Missing QA Admin password');
const browser = await chromium.launch({ executablePath: process.env.KASIRAJA_BROWSER_PATH });
try {
    const page = await browser.newPage();
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('admin@kasiraja.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Masuk ke KasirAja' }).click();
    await page.getByRole('link', { name: 'Kategori', exact: true }).click();
    const parentName = 'Minuman QA ' + crypto.randomUUID();
    const box = page.getByRole('dialog');
    await page.getByRole('button', { name: 'Tambah kategori' }).click();
    await box.getByLabel('Nama', { exact: true }).fill(parentName);
    await box.getByRole('button', { name: 'Simpan' }).click();
    const parent = page.getByRole('row').filter({ hasText: parentName });
    await expect(parent).toContainText('Aktif');
    await page.getByRole('link', { name: 'Subkategori', exact: true }).click();
    await page.getByRole('button', { name: 'Tambah subkategori' }).click();
    await box.getByLabel('Kategori utama').selectOption({ label: parentName });
    await box.getByLabel('Nama', { exact: true }).fill('Kopi ' + parentName);
    await box.getByRole('button', { name: 'Simpan' }).click();
    const child = page.getByRole('row').filter({ hasText: 'Kopi ' + parentName });
    await expect(child).toContainText(parentName);

    await page.getByLabel('Merchant aktif').selectOption({ label: 'Demo Pusat' });
    await expect(page.getByLabel('Merchant aktif').locator('option:checked')).toHaveText('Demo Pusat');
    await expect(child).toContainText('Aktif');
    await page.getByRole('link', { name: 'Kategori', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Kategori produk', exact: true })).toBeVisible();
    await parent.getByRole('button', { name: 'Ubah' }).click();
    await box.getByLabel('Arsipkan').check();
    const update = page.waitForResponse((response) => response.request().method() === 'PUT' && response.url().includes('/categories/'));
    await box.getByRole('button', { name: 'Simpan' }).click();
    const response = await update;
    expect(response.status(), await response.text()).toBe(200);
    expect((await response.json()).archived_at).not.toBeNull();
    await expect(parent).toContainText('Diarsipkan');
    await page.getByRole('link', { name: 'Subkategori', exact: true }).click();
    await expect(child).toContainText('Diarsipkan');
    console.log('Kategori, subkategori, berbagi antar cabang, dan arsip lulus.');
} finally {
    await browser.close();
}

