import { chromium, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID(), email = 'platform-qa-' + run + '@example.test', name = 'Platform QA ' + run;
const output = path.resolve('docs/screenshots/platform');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const errors = [];
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
page.on('pageerror', error => errors.push(error.message));
try {
    await page.goto(base + '/register');
    await page.getByLabel('Nama', { exact: true }).fill(name);
    await page.getByLabel('Email', { exact: true }).fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill('Qa-' + run);
    await page.getByLabel('Konfirmasi kata sandi', { exact: true }).fill('Qa-' + run);
    await page.getByRole('button', { name: 'Buat akun KasirAja', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Siapkan bisnis Anda' })).toBeVisible();
    await page.getByLabel('Nama bisnis', { exact: true }).fill(name);
    await page.getByLabel('Nama merchant', { exact: true }).fill('Cabang QA Langganan');
    await page.getByRole('button', { name: 'Buat merchant', exact: true }).click();
    await expect(page).toHaveURL(base + '/dashboard');
    await page.context().clearCookies();
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('demo.platform@kasiraja.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill('DemoPlatform2026!');
    await page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true }).click();
    await expect(page).toHaveURL(base + '/platform/tenants');
    await page.goto(base + '/platform/plans');
    await page.getByRole('button', { name: 'Tambah paket', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Nama paket', { exact: true }).fill(name);
    await dialog.getByLabel('Harga per periode (Rp)', { exact: true }).fill('149000');
    await dialog.getByRole('button', { name: 'Simpan paket', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: name })).toBeVisible();
    await page.goto(base + '/platform/tenants');
    await page.getByLabel('Cari tenant atau email pemilik').fill(email);
    
    const row = page.getByRole('row').filter({ hasText: email });
    await expect(row).toBeVisible();
    await row.getByRole('button', { name: 'Aktivasi / perpanjang', exact: true }).click();
    await dialog.locator('.v-select').click();
    await page.getByRole('option', { name, exact: true }).click();
    await dialog.getByLabel('Referensi bukti pembayaran').fill('QA-' + run);
    await dialog.getByLabel('Saya sudah memeriksa bukti pembayaran dan nominalnya').check();
    await dialog.getByRole('button', { name: 'Aktifkan langganan', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(row).toContainText('Aktif');
    await expect(row).toContainText(name);
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const section of ['tenants', 'plans', 'history']) {
            await page.goto(base + '/platform/' + section);
            await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            await expect(page.locator('.materialize-page .v-table tbody tr').first()).toBeAttached();
            if (width < 960) await page.locator('.v-expansion-panel-title').first().click();
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.screenshot({ path: path.join(output, section + '-' + theme + '-' + width + '.png'), animations: 'disabled', fullPage: true });
            if (section === 'plans') {
                await page.getByRole('button', { name: 'Tambah paket', exact: true }).click();
                await expect(dialog.getByLabel('Nama paket', { exact: true })).toBeVisible();
                await page.screenshot({ path: path.join(output, 'plan-dialog-' + theme + '-' + width + '.png'), animations: 'disabled' });
                await dialog.getByRole('button', { name: 'Batal', exact: true }).click();
            }
        }
    }
    expect(errors).toEqual([]);
    console.log('Platform: tambah paket → verifikasi pembayaran → langganan aktif; tabel/accordion dan dialog kedua tema lulus, 24 screenshot.');
} catch (error) {
    await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true });
    throw error;
} finally {
    await browser.close();
    const cleanup = spawnSync('C:/Users/akbar/.config/herd/bin/php84/php.exe', ['-r', `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        Illuminate\\Support\\Facades\\DB::transaction(function () {
            $email = getenv('KASIRAJA_PLATFORM_QA_EMAIL'); $name = getenv('KASIRAJA_PLATFORM_QA_NAME');
            if (!preg_match('/^platform-qa-[a-f0-9-]{36}@example\\.test$/D', $email)) throw new RuntimeException('Invalid QA identity');
            $user = Illuminate\\Support\\Facades\\DB::table('users')->where('email', $email)->first();
            if (!$user) return;
            if ($user->name !== $name) throw new RuntimeException('QA owner mismatch');
            $tenants = Illuminate\\Support\\Facades\\DB::table('tenants')->where('owner_id', $user->id)->pluck('id');
            $merchants = Illuminate\\Support\\Facades\\DB::table('merchants')->whereIn('tenant_id', $tenants)->pluck('id');
            if (Illuminate\\Support\\Facades\\DB::table('merchant_memberships')->whereIn('merchant_id', $merchants)->where('user_id', '<>', $user->id)->exists()) throw new RuntimeException('Shared QA tenant');
            $plans = Illuminate\\Support\\Facades\\DB::table('subscription_plans')->where('name', $name)->where('is_default', false)->pluck('id');
            if (Illuminate\\Support\\Facades\\DB::table('tenant_subscriptions')->whereIn('subscription_plan_id', $plans)->whereNotIn('tenant_id', $tenants)->exists()) throw new RuntimeException('Shared QA plan');
            Illuminate\\Support\\Facades\\DB::table('platform_subscription_events')->whereIn('tenant_id', $tenants)->orWhereIn('subscription_plan_id', $plans)->delete();
            Illuminate\\Support\\Facades\\DB::table('model_has_permissions')->where('model_type', App\\Models\\User::class)->where('model_id', $user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('model_has_roles')->where('model_type', App\\Models\\User::class)->where('model_id', $user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('roles')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('users')->where('id', $user->id)->update(['assigned_merchant_id' => null]);
            Illuminate\\Support\\Facades\\DB::table('tenants')->whereIn('id', $tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('subscription_plans')->whereIn('id', $plans)->delete();
            Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id', $user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('users')->where('id', $user->id)->delete();
        });
    `], { cwd: process.cwd(), env: { ...process.env, KASIRAJA_PLATFORM_QA_EMAIL: email, KASIRAJA_PLATFORM_QA_NAME: name }, encoding: 'utf8' });
    if (cleanup.status !== 0) throw new Error('Pembersihan fixture QA platform gagal. ' + cleanup.stderr + cleanup.stdout);
}
