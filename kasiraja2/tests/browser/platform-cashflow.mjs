import { chromium, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const name = 'Platform Cash QA ' + randomUUID();
const output = path.resolve('docs/screenshots/platform-cashflow');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = []; page.on('pageerror', e => errors.push(e.message));
try {
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('demo.platform@kasiraja.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('DemoPlatform2026!');
    await page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true }).click();
    await expect(page).toHaveURL(base + '/platform/tenants');
    await page.goto(base + '/platform/cashflow');
    await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
    await page.getByRole('button', { name: 'Catat cashflow', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Judul catatan', { exact: true }).fill(name);
    await dialog.getByLabel('Nominal (Rp)', { exact: true }).fill('125000.25');
    await dialog.getByRole('button', { name: 'Simpan catatan', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByText('Tampilan ini mencakup data demo.', { exact: true })).toBeVisible();
    const row = page.getByRole('row').filter({ hasText: name });
    await expect(row).toHaveCount(1);
    await row.getByRole('button', { name: 'Koreksi catatan', exact: true }).click();
    await dialog.getByLabel('Nominal (Rp)', { exact: true }).fill('150000.50');
    await dialog.getByLabel('Alasan perubahan', { exact: true }).fill('Bukti sintetis diperbarui');
    await dialog.getByRole('button', { name: 'Simpan catatan', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(row).toHaveCount(2);
    await row.filter({ hasText: 'Dibatalkan / dikoreksi' }).getByRole('button', { name: 'Detail catatan', exact: true }).click();
    await expect(dialog.getByText('Catatan pengganti', { exact: false })).toBeVisible();
    await expect(dialog.getByText('Bukti sintetis diperbarui', { exact: true })).toBeVisible();
    await dialog.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    const active = row.filter({ has: page.getByRole('button', { name: 'Batalkan catatan', exact: true }) });
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.reload();
        await page.getByLabel('Sertakan data demo', { exact: true }).check();
        await page.getByLabel('Cari catatan, tenant, atau referensi', { exact: true }).fill(name);
        
        await expect(page.locator('tbody tr')).toHaveCount(2);
        if (width < 960) await page.locator('.v-expansion-panel-title').first().click();
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
        await page.screenshot({ path: path.join(output, 'cashflow-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        await page.getByRole('button', { name: 'Catat cashflow', exact: true }).click();
        await expect(dialog.getByLabel('Judul catatan', { exact: true })).toBeVisible();
        await page.screenshot({ path: path.join(output, 'form-' + theme + '-' + width + '.png'), animations: 'disabled' });
        await dialog.getByRole('button', { name: 'Batal', exact: true }).click();
    }
    await active.getByRole('button', { name: 'Batalkan catatan', exact: true }).click();
    await dialog.getByLabel('Alasan perubahan', { exact: true }).fill('Pengujian selesai tanpa transaksi riil');
    await dialog.getByRole('button', { name: 'Batalkan catatan', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(row.getByRole('button', { name: 'Batalkan catatan', exact: true })).toHaveCount(0);
    await expect(row.filter({ hasText: 'Dibatalkan / dikoreksi' })).toHaveCount(2);
    await page.getByLabel('Sertakan data demo', { exact: true }).uncheck();
    
    await expect(row).toHaveCount(0);
    expect(errors).toEqual([]);
    console.log('Cashflow platform nyata: catat → koreksi → audit → batal, pemisahan demo dan 12 screenshot desktop/tablet/mobile kedua tema lulus.');
} catch (e) { await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }); throw e; }
finally {
    await browser.close();
    const cleanup = spawnSync('C:/Users/akbar/.config/herd/bin/php84/php.exe', ['-r', `
        require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        Illuminate\\Support\\Facades\\DB::transaction(function () {
            $name = getenv('KASIRAJA_PLATFORM_CASH_QA');
            if (!preg_match('/^Platform Cash QA [a-f0-9-]{36}$/D', $name)) throw new RuntimeException('Invalid fixture');
            $user = Illuminate\\Support\\Facades\\DB::table('users')->where('email', 'demo.platform@kasiraja.test')->first();
            if (!$user || !$user->is_demo_account || !$user->is_platform_admin) throw new RuntimeException('Demo account mismatch');
            $rows = Illuminate\\Support\\Facades\\DB::table('platform_cash_entries')->where('title', $name)->get();
            foreach ($rows as $row) if (!$row->is_demo || $row->user_id != $user->id) throw new RuntimeException('Fixture ownership mismatch');
            $ids = $rows->pluck('id');
            if (Illuminate\\Support\\Facades\\DB::table('platform_cash_entries')->whereIn('replaces_id', $ids)->whereNotIn('id', $ids)->exists()) throw new RuntimeException('Shared fixture');
            foreach ($rows->sortByDesc('id') as $row) Illuminate\\Support\\Facades\\DB::table('platform_cash_entries')->where('id', $row->id)->delete();
        });
    `], { cwd: process.cwd(), env: { ...process.env, KASIRAJA_PLATFORM_CASH_QA: name }, encoding: 'utf8' });
    if (cleanup.status !== 0) throw new Error('Pembersihan cashflow QA gagal. ' + cleanup.stderr + cleanup.stdout);
}
