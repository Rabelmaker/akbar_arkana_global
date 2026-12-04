import { chromium, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID(), name = 'Kategori QA ' + run, email = 'settings-qa-' + run + '@example.test';
const output = path.resolve('docs/screenshots/categories-simple'); await mkdir(output, { recursive: true });
const php = 'C:/Users/akbar/.config/herd/bin/php84/php.exe';
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = []; page.on('pageerror', e => errors.push(e.message));
page.on('console', message => { if (/Failed to resolve component/.test(message.text())) errors.push(message.text()); });
async function ok() { await page.locator('.swal2-popup').getByRole('button', { name: 'OK', exact: true }).click(); await expect(page.locator('.swal2-popup')).toHaveCount(0); }


try {
    await page.goto(base + '/register');
    await page.getByLabel('Nama', { exact: true }).fill(name); await page.getByLabel('Email', { exact: true }).fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill('Qa-' + run); await page.getByLabel('Konfirmasi kata sandi', { exact: true }).fill('Qa-' + run);
    await page.getByRole('button', { name: 'Buat akun KasirAja', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Siapkan bisnis Anda' })).toBeVisible();
    await page.getByLabel('Nama bisnis', { exact: true }).fill(name); await page.getByLabel('Nama merchant', { exact: true }).fill('Cabang QA');
    await page.getByRole('button', { name: 'Buat merchant', exact: true }).click(); await expect(page).toHaveURL(base + '/dashboard');
    await page.goto(base + '/categories');
    await page.getByRole('button', { name: 'Tambah kategori', exact: true }).click();
    const dialog = page.getByRole('dialog').filter({ has: page.locator('form') });
    await expect(dialog.locator('input')).toHaveCount(1);
    await dialog.getByLabel('Nama', { exact: true }).fill('Minuman QA'); await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    const row = page.getByRole('row').filter({ hasText: 'Minuman QA' }); await row.getByRole('button', { name: 'Edit', exact: true }).click();
    await dialog.getByLabel('Nama', { exact: true }).fill('Minuman Baru QA'); await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    await page.goto(base + '/subcategories'); await page.getByRole('button', { name: 'Tambah subkategori', exact: true }).click();
    await expect(dialog.getByLabel('Nama', { exact: true })).toHaveCount(1); await expect(dialog.locator('.v-select')).toHaveCount(1);
    await dialog.getByLabel('Nama', { exact: true }).fill('Kopi QA'); await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    await page.goto(base + '/categories'); await page.getByRole('row').filter({ hasText: 'Minuman Baru QA' }).getByRole('button', { name: 'Hapus', exact: true }).click();
    await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await expect(page.locator('.swal2-popup')).toContainText('Kategori masih memiliki subkategori.');
    await page.screenshot({ path: path.join(output, 'delete-blocked.png'), animations: 'disabled' }); await ok();
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 900 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const section of ['categories', 'subcategories']) {
            await page.goto(base + '/' + section); await expect(page.locator('tbody tr')).toHaveCount(1); await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            await expect(page.locator('thead').getByText('Kode', { exact: true })).toHaveCount(0); await expect(page.locator('thead').getByText('Urutan', { exact: true })).toHaveCount(0);
            if (width < 960) await page.locator('.v-expansion-panel-title').first().click();
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.screenshot({ path: path.join(output, section + '-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
            const area = width < 960 ? page.locator('.v-expansion-panel-text').first() : page.locator('tbody tr').first();
            await area.getByRole('button', { name: 'Edit', exact: true }).click();
            await expect(dialog.getByLabel('Nama Inggris (opsional)', { exact: true })).toHaveCount(0); await expect(dialog.getByLabel('Urutan', { exact: true })).toHaveCount(0); await expect(dialog.getByLabel('Arsipkan', { exact: true })).toHaveCount(0);
            await page.screenshot({ path: path.join(output, section + '-form-' + theme + '-' + width + '.png'), animations: 'disabled' });
            await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0);
        }
    }
    await page.setViewportSize({ width: 1440, height: 900 }); await page.goto(base + '/subcategories');
    const child = page.locator('tbody tr').first(); await child.getByRole('button', { name: 'Edit', exact: true }).click(); await dialog.getByLabel('Nama', { exact: true }).fill('Kopi Baru QA'); await dialog.getByRole('button', { name: 'Simpan', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    await child.getByRole('button', { name: 'Hapus', exact: true }).click(); await page.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(child).toContainText('Kopi Baru QA');
    await child.getByRole('button', { name: 'Hapus', exact: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok(); await expect(page.locator('tbody tr')).toHaveCount(0);
    await page.goto(base + '/categories'); await page.locator('tbody tr').first().getByRole('button', { name: 'Hapus', exact: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click(); await ok(); await expect(page.locator('tbody tr')).toHaveCount(0);
    expect(errors).toEqual([]); console.log('Kategori/subkategori sederhana: tambah, edit, batal/hapus, relasi dilindungi dan 25 screenshot lulus.');
} catch (error) { await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }); throw error; }
finally {
    await browser.close();
    const cleanup = spawnSync(php, ['-r', `
        require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        Illuminate\\Support\\Facades\\DB::transaction(function () {
            $email=getenv('SETTINGS_QA_EMAIL'); $name=getenv('SETTINGS_QA_NAME');
            if (!preg_match('/^settings-qa-[a-f0-9-]{36}@example\\.test$/D',$email)) throw new RuntimeException('Invalid fixture');
            $user=Illuminate\\Support\\Facades\\DB::table('users')->where('email',$email)->first(); if (!$user) return;
            if (!in_array($user->name,[$name,'Profil QA tersimpan'],true) || $user->is_platform_admin) throw new RuntimeException('QA owner mismatch');
            $tenants=Illuminate\\Support\\Facades\\DB::table('tenants')->where('owner_id',$user->id)->where('name',$name)->pluck('id');
            $branches=Illuminate\\Support\\Facades\\DB::table('merchants')->whereIn('tenant_id',$tenants)->pluck('id');
            if ($branches->count()>1 || Illuminate\\Support\\Facades\\DB::table('merchant_memberships')->whereIn('merchant_id',$branches)->where('user_id','!=',$user->id)->exists()) throw new RuntimeException('Shared QA branch');
            foreach ($branches as $branch) { if (!is_int($branch) || $branch<1) throw new RuntimeException('Invalid QA branch'); $disk=Illuminate\\Support\\Facades\\Storage::disk('local'); foreach($disk->files('branch-payment-qr/'.$branch) as $file) { if (!preg_match('#^branch-payment-qr/'.$branch.'/[a-f0-9-]{36}\\.(png|jpg|jpeg|webp)$#D',$file)) throw new RuntimeException('Unexpected file'); $disk->delete($file); } }
            Illuminate\\Support\\Facades\\DB::table('users')->where('id',$user->id)->update(['assigned_merchant_id'=>null]);
            Illuminate\\Support\\Facades\\DB::table('model_has_roles')->where('model_type',App\\Models\\User::class)->where('model_id',$user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('model_has_permissions')->where('model_type',App\\Models\\User::class)->where('model_id',$user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('roles')->whereIn('merchant_id',$branches)->delete();
            if (Illuminate\\Support\\Facades\\DB::table('products')->whereIn('tenant_id',$tenants)->exists()) throw new RuntimeException('Unexpected product fixture');
            foreach (Illuminate\\Support\\Facades\\DB::table('product_categories')->whereIn('tenant_id',$tenants)->orderByDesc('parent_id')->pluck('id') as $category) Illuminate\\Support\\Facades\\DB::table('product_categories')->where('id',$category)->delete();
            Illuminate\\Support\\Facades\\DB::table('tenants')->whereIn('id',$tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$user->id)->delete(); Illuminate\\Support\\Facades\\DB::table('users')->where('id',$user->id)->delete();
        });
    `], { cwd: process.cwd(), env: { ...process.env, SETTINGS_QA_EMAIL: email, SETTINGS_QA_NAME: name }, encoding: 'utf8' });
    if (cleanup.status !== 0) throw new Error('Pembersihan pengaturan QA gagal: ' + cleanup.stderr + cleanup.stdout);
}
