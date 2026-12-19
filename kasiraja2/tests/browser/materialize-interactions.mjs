import { chromium, expect } from '@playwright/test';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const browser = await chromium.launch({ channel: process.env.KASIRAJA_BROWSER_CHANNEL ?? 'chrome' });
try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    let record = { id: 1, name: 'Pelanggan Uji', phone:'0812345678',email:'customer@example.test', archived_at: null };
    const submissions = [];
    let rejectSave = true;
    await page.route('**/api/v1/merchant-context', route => route.fulfill({ json: {
        merchants: [{ id: 1, name: 'Demo Sintetis' }], active_merchant_id: 1,
        permissions: ['customers.view','customers.update','customers.delete'], owns_active_tenant: false,
    } }));
    await page.route('**/api/v1/operations/1/customers**', async route => {
        const request = route.request();
        if (request.method() === 'PUT') {
            const payload = request.postDataJSON();
            submissions.push(payload);
            if (rejectSave) return route.fulfill({ status: 422, json: { message: 'Isian belum valid.', errors: { name: ['Nama sudah digunakan.'] } } });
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
    await page.goto(base + '/customers');
    await page.getByRole('button', { name: 'Ubah', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toHaveAccessibleName('Ubah pelanggan');
    await page.waitForTimeout(400);
    await dialog.getByLabel('Nama', { exact: true }).fill('Pelanggan Teras');
    await dialog.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(dialog.getByRole('alert')).toContainText('Nama sudah digunakan.');
    await expect(dialog.getByLabel('Nama', { exact: true })).toHaveValue('Pelanggan Teras');
    await page.screenshot({ path: 'docs/screenshots/materialize/table-validation-error.png', animations: 'disabled' });
    for (let index = 0; index < 8; index++) await page.keyboard.press('Tab');
    expect(await dialog.evaluate(element => element.contains(document.activeElement))).toBeTruthy();
    rejectSave = false;
    await dialog.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(page.locator('.materialize-dialog')).not.toBeVisible();
    await page.getByRole('button',{name:'OK',exact:true}).click();
    await expect(page.getByRole('row').filter({ hasText: 'Pelanggan Teras' })).toBeVisible();
    expect(submissions).toHaveLength(2);
    expect(submissions[1]).toEqual({ name:'Pelanggan Teras',phone:'0812345678',email:'customer@example.test',phone_change_reason:'' });
    await page.getByRole('button',{name:'Hapus',exact:true}).click();
    await expect(page.getByRole('dialog')).toContainText('Konfirmasi hapus');
    await page.getByRole('button',{name:'Batal',exact:true}).click();
    let loginPayload;
    await page.route('**/login', async route => {
        if (route.request().method() !== 'POST') return route.continue();
        loginPayload = route.request().postDataJSON();
        return route.fulfill({ status: 422, json: { message: 'Email atau kata sandi tidak cocok.' } });
    });
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('uji@example.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('synthetic-password');
    await page.getByRole('button', { name: 'Masuk ke rejify', exact: true }).click();
    await expect(page.getByRole('alert')).toContainText('Email atau kata sandi tidak cocok.');
    expect(loginPayload).toEqual({ email: 'uji@example.test', password: 'synthetic-password' });
    await page.getByRole('link', { name: 'Buat akun', exact: true }).click();
    await expect(page.getByLabel('Konfirmasi kata sandi', { exact: true })).toBeVisible();
    await page.close();
    console.log('PASS validasi server, penyimpanan, fokus dialog, pembatalan hapus dan payload login.');
} finally {
    await browser.close();
}
