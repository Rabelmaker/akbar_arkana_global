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
    await page.getByRole('link', { name: 'Pengaturan merchant' }).click();
    const picker = page.getByLabel('Merchant aktif');
    await picker.selectOption({ label: 'Demo Cabang' });
    const name = page.getByLabel('Nama merchant', { exact: true });
    const address = page.getByLabel('Alamat', { exact: true });
    await expect(name).toHaveValue('Demo Cabang');
    await name.fill('Demo Cabang Baru');
    await address.fill('Jalan QA 27');
    await page.getByLabel('Zona waktu', { exact: true }).selectOption('Asia/Makassar');
    await page.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Profil merchant tersimpan.');
    await expect(picker.locator('option:checked')).toHaveText('Demo Cabang Baru');
    await page.reload();
    await expect(address).toHaveValue('Jalan QA 27');
    await picker.selectOption({ label: 'Demo Pusat' });
    await expect(name).toHaveValue('Demo Pusat');
    await expect(address).toHaveValue('');
    console.log('Simpan, muat ulang, dan isolasi pengaturan antarmerchant lulus.');
} finally {
    await browser.close();
}
