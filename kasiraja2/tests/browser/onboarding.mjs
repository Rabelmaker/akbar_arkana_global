import { chromium, expect } from '@playwright/test';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://127.0.0.1:8092';
const browser = await chromium.launch({ executablePath: process.env.KASIRAJA_BROWSER_PATH });
try {
    const page = await browser.newPage();
    await page.goto(base + '/register');
    await page.getByLabel('Nama', { exact: true }).fill('Pemilik Uji');
    await page.getByLabel('Email', { exact: true }).fill('onboarding-' + crypto.randomUUID() + '@example.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('Test-Password-123');
    await page.getByLabel('Konfirmasi kata sandi', { exact: true }).fill('Test-Password-123');
    await page.getByRole('button', { name: 'Buat akun KasirAja' }).click();
    await expect(page.getByRole('heading', { name: 'Siapkan bisnis Anda' })).toBeVisible();
    await page.getByLabel('Nama bisnis').fill('Kopi Uji');
    await page.getByLabel('Nama merchant').fill('Cabang Uji');
    await page.getByLabel('Zona waktu').selectOption('Asia/Makassar');
    const saved = page.waitForResponse((response) => response.url().endsWith('/api/v1/onboarding'));
    await page.getByRole('button', { name: 'Buat merchant' }).click();
    expect((await saved).status()).toBe(201);
    await expect(page.getByRole('heading', { name: 'Dasbor merchant' })).toBeVisible();
    await page.goto(base + '/onboarding');
    await expect(page).toHaveURL(base + '/dashboard');
    console.log('Registrasi, onboarding, dan kunjungan ulang lulus.');
} finally {
    await browser.close();
}
