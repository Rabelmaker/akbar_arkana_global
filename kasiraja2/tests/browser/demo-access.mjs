import { chromium, expect } from '@playwright/test';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://127.0.0.1:8092';
const browser = await chromium.launch({ executablePath: process.env.KASIRAJA_BROWSER_PATH });

try {
    for (const account of ['admin', 'staff', 'superadmin']) {
        const password = process.env['KASIRAJA_' + account.toUpperCase() + '_PASSWORD'];
        if (!password) throw new Error('Missing test password for ' + account);
        const page = await browser.newPage();
        await page.goto(base + '/login');
        await page.getByLabel('Email', { exact: true }).fill(account + '@kasiraja.test');
        await page.getByLabel('Kata sandi', { exact: true }).fill(password);
        await page.getByRole('button', { name: 'Masuk ke KasirAja' }).click();

        if (account === 'superadmin') {
            await expect(page).toHaveURL(base + '/platform');
            await expect(page.getByRole('heading', { name: 'Super Admin' })).toBeVisible();
        } else {
            await expect(page).toHaveURL(base + '/dashboard');
            const selector = page.getByLabel('Merchant aktif');
            await expect(selector.locator('option')).toHaveCount(account === 'admin' ? 2 : 1);
            if (account === 'admin') {
                await selector.selectOption({ label: 'Demo Pusat' });
                await expect(selector).toBeEnabled();
                await page.reload();
                await expect(selector.locator('option:checked')).toHaveText('Demo Pusat');
                await page.getByRole('link', { name: 'Peran dan izin' }).click();
                const name = 'QA Kasir ' + crypto.randomUUID();
                await page.getByRole('button', { name: 'Tambah peran' }).click();
                const dialog = page.getByRole('dialog');
                await dialog.getByLabel('Nama peran').fill(name);
                await dialog.getByLabel('Operasikan kasir').check();
                await dialog.getByRole('button', { name: 'Simpan' }).click();
                const card = page.locator('article').filter({ has: page.getByRole('heading', { name, exact: true }) });
                await expect(card).toBeVisible();
                await card.getByRole('button', { name: 'Ubah' }).click();
                const edited = name + ' B';
                await dialog.getByLabel('Nama peran').fill(edited);
                await dialog.getByRole('button', { name: 'Simpan' }).click();
                const updated = page.locator('article').filter({ has: page.getByRole('heading', { name: edited, exact: true }) });
                await expect(updated).toBeVisible();
                await updated.getByRole('button', { name: 'Hapus' }).click();
                await dialog.getByRole('button', { name: 'Hapus' }).click();
                await expect(updated).toHaveCount(0);
            } else {
                await expect(page.getByRole('link', { name: 'Peran dan izin' })).toHaveCount(0);
                await page.goto(base + '/roles');
                await expect(page.getByRole('alert')).toContainText('Anda tidak memiliki akses');
                expect((await page.goto(base + '/platform')).status()).toBe(403);
                await page.goto(base + '/dashboard');
            }
        }

        await page.getByRole('button', { name: 'Keluar' }).click();
        await expect(page).toHaveURL(base + '/login');
        await page.close();
        console.log(account + ' OK');
    }
} finally {
    await browser.close();
}

