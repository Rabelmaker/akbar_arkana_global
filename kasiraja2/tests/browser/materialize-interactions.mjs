import { chromium, expect } from '@playwright/test';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const browser = await chromium.launch({ channel: process.env.KASIRAJA_BROWSER_CHANNEL ?? 'chrome' });
try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    let record = { id: 1, name: 'Meja Uji', capacity: 4, archived_at: null };
    const submissions = [];
    let rejectSave = true;
    await page.route('**/api/v1/merchant-context', route => route.fulfill({ json: {
        merchants: [{ id: 1, name: 'Demo Sintetis' }], active_merchant_id: 1,
        permissions: ['merchant.settings.manage'], owns_active_tenant: false,
    } }));
    await page.route('**/api/v1/operations/1/tables**', async route => {
        const request = route.request();
        if (request.method() === 'PUT') {
            const payload = request.postDataJSON();
            submissions.push(payload);
            if (rejectSave) return route.fulfill({ status: 422, json: { message: 'Isian belum valid.', errors: { name: ['Nama meja sudah digunakan.'] } } });
            record = { ...record, ...payload };
            await new Promise(resolve => setTimeout(resolve, 100));
            return route.fulfill({ json: record });
        }
        if (request.method() === 'PATCH') {
            record.archived_at = request.postDataJSON().archived ? '2026-12-01' : null;
            return route.fulfill({ json: record });
        }
        return route.fulfill({ json: { data: [record], current_page: 1, last_page: 1 } });
    });
    await page.goto(base + '/tables');
    await page.getByRole('button', { name: 'Ubah', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toHaveAccessibleName('Ubah meja');
    await page.waitForTimeout(400);
    await dialog.getByLabel('Nama meja', { exact: true }).fill('Meja Teras');
    await dialog.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText('Nama meja sudah digunakan.');
    await expect(dialog.getByLabel('Nama meja', { exact: true })).toHaveValue('Meja Teras');
    await page.screenshot({ path: 'docs/screenshots/materialize/table-validation-error.png', animations: 'disabled' });
    for (let index = 0; index < 8; index++) await page.keyboard.press('Tab');
    expect(await dialog.evaluate(element => element.contains(document.activeElement))).toBeTruthy();
    rejectSave = false;
    await dialog.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: 'Meja Teras' })).toBeVisible();
    expect(submissions).toHaveLength(2);
    expect(submissions[1]).toEqual({ name: 'Meja Teras', capacity: '4' });
    await page.getByRole('button', { name: 'Arsipkan', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Arsipkan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: 'Meja Teras' })).toContainText('Diarsipkan');
    await page.getByRole('button', { name: 'Pulihkan', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Batal', exact: true }).click();
    expect(record.archived_at).not.toBeNull();
    await page.setViewportSize({ width: 390, height: 1000 });
    await expect(page.getByLabel('Cabang aktif', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Cari fitur', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Buka navigasi', exact: true }).click();
    await page.getByRole('link', { name: 'Manajemen meja', exact: true }).click();

    let loginPayload;
    await page.route('**/login', async route => {
        if (route.request().method() !== 'POST') return route.continue();
        loginPayload = route.request().postDataJSON();
        return route.fulfill({ status: 422, json: { message: 'Email atau kata sandi tidak cocok.' } });
    });
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('uji@example.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('synthetic-password');
    await page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Email atau kata sandi tidak cocok.');
    expect(loginPayload).toEqual({ email: 'uji@example.test', password: 'synthetic-password' });
    await page.getByRole('link', { name: 'Buat akun', exact: true }).click();
    await expect(page.getByLabel('Konfirmasi kata sandi', { exact: true })).toBeVisible();
    await page.close();
    console.log('Validasi server, penyimpanan, fokus dialog, arsip, dan payload login lulus.');
} finally {
    await browser.close();
}
