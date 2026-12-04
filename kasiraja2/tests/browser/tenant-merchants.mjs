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
    await page.getByRole('link', { name: 'Kelola merchant' }).click();
    const name = 'Cabang QA ' + crypto.randomUUID();
    await page.getByLabel('Nama merchant').fill(name);
    await page.getByLabel('Zona waktu').selectOption('Asia/Makassar');
    await page.getByRole('button', { name: 'Buat merchant' }).click();
    const row = page.getByRole('row').filter({ hasText: name });
    await expect(row).toContainText('Asia/Makassar');
    await expect(row).toContainText('Aktif');
    await expect(page.getByRole('status')).toContainText('Kuota merchant sudah penuh.');
    await page.reload();
    await expect(row).toContainText('Aktif');
    console.log('Pembuatan, pemilihan otomatis, dan batas merchant lulus.');
} finally {
    await browser.close();
}
