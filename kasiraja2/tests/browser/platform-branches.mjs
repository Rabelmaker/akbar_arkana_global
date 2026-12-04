import { chromium, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID(), ownerEmail = 'branch-qa-' + run + '@example.test', recipientEmail = 'branch-admin-qa-' + run + '@example.test';
const name = 'Branch QA ' + run, branchName = 'Cabang QA ' + run, password = 'Qa-' + run;
const output = path.resolve('docs/screenshots/platform-branches'); await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const owner = await browser.newPage(), page = await browser.newPage({ viewport: { width: 1440, height: 1000 } }), recipient = await browser.newPage();
const errors = []; for (const p of [owner, page, recipient]) p.on('pageerror', e => errors.push(e.message));
async function register(p, email) {
    await p.goto(base + '/register'); await p.getByLabel('Nama', { exact: true }).fill(name); await p.getByLabel('Email', { exact: true }).fill(email);
    await p.getByLabel('Kata sandi', { exact: true }).fill(password); await p.getByLabel('Konfirmasi kata sandi', { exact: true }).fill(password);
    await p.getByRole('button', { name: 'Buat akun KasirAja', exact: true }).click(); await expect(p.getByRole('heading', { name: 'Siapkan bisnis Anda' })).toBeVisible();
}
try {
    await register(owner, ownerEmail); await owner.getByLabel('Nama bisnis', { exact: true }).fill(name); await owner.getByLabel('Nama merchant', { exact: true }).fill('Cabang awal QA'); await owner.getByRole('button', { name: 'Buat merchant', exact: true }).click(); await expect(owner).toHaveURL(base + '/dashboard');
    await page.goto(base + '/login'); await page.getByLabel('Email', { exact: true }).fill('demo.platform@kasiraja.test'); await page.getByLabel('Kata sandi', { exact: true }).fill('DemoPlatform2026!'); await page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true }).click(); await expect(page).toHaveURL(base + '/platform/tenants');
    await page.goto(base + '/platform/branches'); await page.getByRole('button', { name: 'Tambah cabang', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Cari tenant / email pemilik', { exact: true }).fill(ownerEmail); 
    await dialog.locator('.v-select').filter({ hasText: 'Tenant tujuan' }).click(); await page.getByRole('option', { name: name + ' · ' + ownerEmail, exact: true }).click();
    await dialog.getByLabel('Nama cabang', { exact: true }).fill(branchName); await dialog.getByRole('button', { name: 'Simpan cabang', exact: true }).click(); await expect(dialog).toHaveCount(0);
    await page.getByLabel('Cari cabang, tenant, atau email pemilik').fill(branchName); 
    const row = page.getByRole('row').filter({ hasText: branchName }); await expect(row).toHaveCount(1);
    await row.getByRole('button', { name: 'Ubah cabang', exact: true }).click(); await dialog.getByLabel('Alasan perubahan', { exact: true }).fill('Profil cabang sintetis dikonfirmasi'); await dialog.getByRole('button', { name: 'Simpan cabang', exact: true }).click(); await expect(dialog).toHaveCount(0);
    await row.getByRole('link', { name: 'Kelola admin', exact: true }).click(); await expect(page).toHaveURL(/\/platform\/branches\/\d+\/admins$/); const adminUrl = page.url();
    await expect(page.locator('.sidebar-menu').getByRole('link', { name: 'Manajemen cabang', exact: true })).toHaveClass(/v-list-item--active/);
    await page.getByRole('button', { name: 'Undang admin', exact: true }).click(); await dialog.getByLabel('Email calon admin', { exact: true }).fill(recipientEmail); await dialog.getByRole('button', { name: 'Buat undangan', exact: true }).click();
    const invite = dialog.getByLabel('Tautan undangan', { exact: true }); await expect(invite).toBeVisible(); const inviteUrl = await invite.inputValue(); await dialog.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    await register(recipient, recipientEmail); await recipient.goto(inviteUrl); await recipient.getByRole('button', { name: 'Terima undangan', exact: true }).click(); await expect(recipient).toHaveURL(base + '/dashboard');
    await page.reload(); const member = page.getByRole('row').filter({ hasText: recipientEmail }).filter({ has: page.getByRole('button', { name: 'Cabut admin', exact: true }) }); await expect(member).toHaveCount(1);
    await member.getByRole('button', { name: 'Cabut admin', exact: true }).click(); await dialog.getByLabel('Alasan perubahan', { exact: true }).fill('Kembali menjadi staf QA'); await dialog.getByRole('button', { name: 'Simpan perubahan', exact: true }).click(); await expect(dialog).toHaveCount(0);
    await page.getByRole('row').filter({ hasText: recipientEmail }).filter({ has: page.getByRole('button', { name: 'Jadikan admin', exact: true }) }).getByRole('button', { name: 'Jadikan admin', exact: true }).click(); await dialog.getByLabel('Alasan perubahan', { exact: true }).fill('Penanggung jawab QA'); await dialog.getByRole('button', { name: 'Simpan perubahan', exact: true }).click(); await expect(dialog).toHaveCount(0);
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const [slug, url] of [['branches', base + '/platform/branches'], ['admins', adminUrl]]) {
            await page.goto(url); await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            if (slug === 'branches') { await page.getByLabel('Cari cabang, tenant, atau email pemilik').fill(ownerEmail);  await expect(page.locator('tbody tr')).toHaveCount(2); }
            else await expect(page.getByText('Undangan admin', { exact: true })).toBeVisible();
            if (width < 960) await page.locator('.v-expansion-panel-title').first().click();
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.screenshot({ path: path.join(output, slug + '-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
    }
    await page.goto(base + '/platform/branches'); await page.getByLabel('Cari cabang, tenant, atau email pemilik').fill(branchName); 
    await row.getByRole('button', { name: 'Arsipkan cabang', exact: true }).click(); await dialog.getByLabel('Alasan perubahan', { exact: true }).fill('Arsip QA'); await dialog.getByRole('button', { name: 'Arsipkan cabang', exact: true }).click(); await expect(dialog).toHaveCount(0); await expect(row).toContainText('Diarsipkan');
    const branchId = Number(adminUrl.match(/branches\/(\d+)/)[1]);
    const forbidden = await recipient.evaluate(async id => (await fetch('/api/v1/merchant-context', { method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ merchant_id: id }) })).status, branchId); expect(forbidden).toBe(404);
    await row.getByRole('button', { name: 'Pulihkan cabang', exact: true }).click(); await dialog.getByLabel('Alasan perubahan', { exact: true }).fill('Pulihkan QA'); await dialog.getByRole('button', { name: 'Pulihkan cabang', exact: true }).click(); await expect(dialog).toHaveCount(0);
    await row.getByRole('button', { name: 'Riwayat cabang', exact: true }).click(); await expect(dialog.getByText('Undangan diterima', { exact: true })).toBeVisible(); await page.screenshot({ path: path.join(output, 'audit-dark-1440.png'), animations: 'disabled' });
    expect(errors).toEqual([]); console.log('Cabang nyata: tambah/ubah, undangan diterima, cabut/beri admin, arsip/pulihkan, konteks ditolak dan audit lulus; 13 screenshot.');
} catch (e) { await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }); throw e; }
finally {
    await browser.close();
    const cleanup = spawnSync('C:/Users/akbar/.config/herd/bin/php84/php.exe', ['-r', `
        require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        Illuminate\\Support\\Facades\\DB::transaction(function () {
            $email=getenv('BRANCH_QA_OWNER'); $recipientEmail=getenv('BRANCH_QA_RECIPIENT'); $name=getenv('BRANCH_QA_NAME');
            if (!preg_match('/^branch-qa-[a-f0-9-]{36}@example\\.test$/D',$email) || !preg_match('/^branch-admin-qa-[a-f0-9-]{36}@example\\.test$/D',$recipientEmail)) throw new RuntimeException('Invalid fixture');
            $users=Illuminate\\Support\\Facades\\DB::table('users')->whereIn('email',[$email,$recipientEmail])->get();
            foreach ($users as $user) if ($user->name!==$name || $user->is_platform_admin) throw new RuntimeException('Fixture owner mismatch');
            $ids=$users->pluck('id'); $owner=$users->firstWhere('email',$email);
            $tenants=Illuminate\\Support\\Facades\\DB::table('tenants')->where('owner_id',$owner?->id ?? 0)->pluck('id');
            $branches=Illuminate\\Support\\Facades\\DB::table('merchants')->whereIn('tenant_id',$tenants)->pluck('id');
            if (Illuminate\\Support\\Facades\\DB::table('merchant_memberships')->whereIn('merchant_id',$branches)->whereNotIn('user_id',$ids)->exists() || Illuminate\\Support\\Facades\\DB::table('merchant_memberships')->whereIn('user_id',$ids)->whereNotIn('merchant_id',$branches)->exists()) throw new RuntimeException('Shared fixture');
            Illuminate\\Support\\Facades\\DB::table('platform_management_events')->whereIn('tenant_id',$tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('merchant_invitations')->whereIn('merchant_id',$branches)->delete();
            Illuminate\\Support\\Facades\\DB::table('model_has_roles')->where('model_type',App\\Models\\User::class)->whereIn('model_id',$ids)->delete();
            Illuminate\\Support\\Facades\\DB::table('model_has_permissions')->where('model_type',App\\Models\\User::class)->whereIn('model_id',$ids)->delete();
            Illuminate\\Support\\Facades\\DB::table('roles')->whereIn('merchant_id',$branches)->delete();
            Illuminate\\Support\\Facades\\DB::table('users')->whereIn('id',$ids)->update(['assigned_merchant_id'=>null]); Illuminate\\Support\\Facades\\DB::table('tenants')->whereIn('id',$tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sessions')->whereIn('user_id',$ids)->delete();
            Illuminate\\Support\\Facades\\DB::table('users')->whereIn('id',$ids)->delete();
        });
    `], { cwd: process.cwd(), env: { ...process.env, BRANCH_QA_OWNER: ownerEmail, BRANCH_QA_RECIPIENT: recipientEmail, BRANCH_QA_NAME: name }, encoding: 'utf8' });
    if (cleanup.status !== 0) throw new Error('Pembersihan fixture cabang gagal: ' + cleanup.stderr + cleanup.stdout);
}
