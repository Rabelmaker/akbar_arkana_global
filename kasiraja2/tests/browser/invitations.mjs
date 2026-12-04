import { chromium, expect } from '@playwright/test';
const base = process.env.KASIRAJA_TEST_URL ?? 'http://127.0.0.1:8092';
const browser = await chromium.launch({ executablePath: process.env.KASIRAJA_BROWSER_PATH });
try {
    const admin = await browser.newPage();
    await admin.goto(base + '/login');
    await admin.getByLabel('Email', { exact: true }).fill('admin@kasiraja.test');
    await admin.getByLabel('Kata sandi', { exact: true }).fill(process.env.KASIRAJA_ADMIN_PASSWORD);
    await admin.getByRole('button', { name: 'Masuk ke KasirAja' }).click();
    await admin.getByRole('link', { name: 'Undang staf' }).click();
    const email = 'invite-' + crypto.randomUUID() + '@example.test';
    await admin.getByLabel('Email', { exact: true }).fill(email);
    await admin.getByRole('button', { name: 'Buat tautan undangan' }).click();
    await expect(admin.locator('#invitation-link')).toHaveValue(/\/invite#[A-Za-z0-9]{64}$/);

    const recipient = await browser.newPage();
    await recipient.goto(await admin.locator('#invitation-link').inputValue());
    await recipient.getByRole('link', { name: 'Buat akun' }).click();
    await recipient.getByLabel('Nama', { exact: true }).fill('Staff QA');
    await recipient.getByLabel('Email', { exact: true }).fill(email);
    await recipient.getByLabel('Kata sandi', { exact: true }).fill('Test-Password-123');
    await recipient.getByLabel('Konfirmasi kata sandi', { exact: true }).fill('Test-Password-123');
    await recipient.getByRole('button', { name: 'Buat akun KasirAja' }).click();
    await recipient.getByRole('button', { name: 'Terima undangan' }).click();
    await expect(recipient).toHaveURL(base + '/dashboard');
    await expect(recipient.getByLabel('Merchant aktif').locator('option')).toHaveCount(1);
    await expect(recipient.getByRole('link', { name: 'Kasir', exact: true })).toBeVisible();
    await expect(recipient.getByRole('link', { name: 'Undang staf' })).toHaveCount(0);
    await admin.getByRole('link', { name: 'Peran dan izin' }).click();
    const roleName = 'QA Anggota ' + crypto.randomUUID();
    await admin.getByRole('button', { name: 'Tambah peran' }).click();
    await admin.getByRole('dialog').getByLabel('Nama peran').fill(roleName);
    await admin.getByRole('dialog').getByLabel('Lihat merchant').check();
    await admin.getByRole('dialog').getByRole('button', { name: 'Simpan' }).click();
    await expect(admin.getByRole('heading', { name: roleName })).toBeVisible();

    await admin.getByRole('link', { name: 'Undang staf' }).click();
    const member = admin.getByRole('row').filter({ hasText: email });
    await member.getByRole('button', { name: 'Ubah peran' }).click();
    const dialog = admin.getByRole('dialog');
    await dialog.getByLabel('Peran baru').selectOption({ label: roleName });
    await dialog.getByRole('button', { name: 'Simpan' }).click();
    await expect(member).toContainText(roleName);
    await recipient.reload();
    await expect(recipient.getByLabel('Merchant aktif')).toBeVisible();
    await expect(recipient.getByRole('link', { name: 'Kasir', exact: true })).toHaveCount(0);

    await member.getByRole('button', { name: 'Cabut akses' }).click();
    await dialog.getByRole('button', { name: 'Cabut akses' }).click();
    await expect(member).toHaveCount(0);
    await recipient.goto(base + '/onboarding');
    await expect(recipient.getByRole('heading', { name: 'Siapkan bisnis Anda' })).toBeVisible();
    console.log('Undangan, registrasi, perubahan peran, dan pencabutan akses lulus.');
} finally {
    await browser.close();
}

