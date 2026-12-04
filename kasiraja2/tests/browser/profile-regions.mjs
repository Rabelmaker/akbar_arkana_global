import { chromium, expect } from '@playwright/test';
import { randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID(), name = 'Pengaturan QA ' + run, email = 'settings-qa-' + run + '@example.test';
const output = path.resolve('docs/screenshots/profile-regions'); await mkdir(output, { recursive: true });
const php = 'C:/Users/akbar/.config/herd/bin/php84/php.exe';
const qr = spawnSync(php, ['-r', "require 'vendor/autoload.php'; echo (new BaconQrCode\\Writer(new BaconQrCode\\Renderer\\GDLibRenderer(320)))->writeString('KASIRAJA-SIMULASI-BUKAN-PEMBAYARAN');"], { cwd: process.cwd() });
if (qr.status !== 0) throw new Error('QR sintetis gagal dibuat: ' + qr.stderr.toString());
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = []; page.on('pageerror', e => errors.push(e.message));
page.on('console', message => { if (/Failed to resolve component/.test(message.text())) errors.push(message.text()); });
async function api(url, method = 'GET', body) {
    return page.evaluate(async ({ url, method, body }) => {
        const response = await fetch(url, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: body ? JSON.stringify(body) : undefined });
        return { status: response.status, data: await response.json() };
    }, { url, method, body });
}
async function ok() { await page.locator('.swal2-popup').getByRole('button', { name: 'OK', exact: true }).click(); await expect(page.locator('.swal2-popup')).toHaveCount(0); }
async function selectRegion(label, name) { const field = page.getByLabel(label, { exact: true }); await field.fill(name); await page.getByRole('option', { name, exact: true }).click(); }

try {
    await page.goto(base + '/register');
    await page.getByLabel('Nama', { exact: true }).fill(name); await page.getByLabel('Email', { exact: true }).fill(email);
    await page.getByLabel('Kata sandi', { exact: true }).fill('Qa-' + run); await page.getByLabel('Konfirmasi kata sandi', { exact: true }).fill('Qa-' + run);
    await page.getByRole('button', { name: 'Buat akun KasirAja', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Siapkan bisnis Anda' })).toBeVisible();
    await page.getByLabel('Nama bisnis', { exact: true }).fill(name); await page.getByLabel('Nama merchant', { exact: true }).fill('Cabang QA');
    await page.getByRole('button', { name: 'Buat merchant', exact: true }).click(); await expect(page).toHaveURL(base + '/dashboard');
    await page.goto(base + '/merchants'); await expect(page).toHaveURL(base + '/merchant/settings');
    await expect(page.getByLabel('Nama cabang', { exact: true })).toHaveValue('Cabang QA');
    await expect(page.getByRole('link', { name: 'Kelola merchant', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Cabang aktif', exact: true })).toHaveCount(0);
    const identity = { 'Nama cabang': 'Cabang Senayan QA', 'Alamat lengkap': 'Jalan Sintetis 10, Gedung Uji', 'Kode pos': '01234' };
    for (const [label, value] of Object.entries(identity)) await page.getByLabel(label, { exact: true }).fill(value);
    await selectRegion('Provinsi', 'Aceh'); await selectRegion('Kota atau kabupaten', 'Kabupaten Aceh Selatan'); await selectRegion('Kecamatan', 'Bakongan');
    await page.getByRole('button', { name: 'Simpan pengaturan', exact: true }).click(); await expect(page.getByText('Pengaturan cabang berhasil disimpan.', { exact: true })).toBeVisible(); await ok();
    await page.getByRole('tab', { name: 'Kontak cabang', exact: true }).click();
    for (const [label, value] of Object.entries({ 'Telepon': '+62 21 123456', 'WhatsApp': '+62 812 123456', 'Email cabang': 'senayan@example.test', 'Situs web': 'https://example.test' })) await page.getByLabel(label, { exact: true }).fill(value);
    await page.getByRole('button', { name: 'Simpan pengaturan', exact: true }).click(); await expect(page.getByText('Pengaturan cabang berhasil disimpan.', { exact: true })).toBeVisible(); await ok();
    await page.getByRole('tab', { name: 'Rekening pembayaran', exact: true }).click();
    await expect(page.getByLabel('Nomor rekening', { exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Tambah rekening', exact: true }).click();
    const dialog = page.getByRole('dialog').filter({ has: page.locator('form') });
    await dialog.getByLabel('Nama bank', { exact: true }).fill('Bank Sintetis QA'); await dialog.getByLabel('Nomor rekening', { exact: true }).fill('001234567890'); await dialog.getByLabel('Nama pemilik rekening', { exact: true }).fill('KasirAja Sintetis');
    await dialog.getByRole('button', { name: 'Simpan rekening', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    await expect(page.getByText('001234567890', { exact: true })).toBeVisible();
    await page.reload(); for (const [label, value] of Object.entries(identity)) await expect(page.getByLabel(label, { exact: true })).toHaveValue(value);
    await page.getByRole('tab', { name: 'QR pembayaran statis', exact: true }).click();
    const context = await api('/api/v1/merchant-context'); expect(context.data.merchants).toHaveLength(1);
    expect((await api('/api/v1/tenant-merchants', 'POST', { name: 'Tidak boleh', timezone: 'Asia/Jakarta' })).status).toBe(404);
    await page.getByLabel('Gambar QR statis', { exact: true }).setInputFiles({ name: 'qr-sintetis.png', mimeType: 'image/png', buffer: qr.stdout });
    await expect(page.getByText('Pratinjau · belum disimpan', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Simpan QR', exact: true }).click(); await expect(page.getByText('QR statis berhasil disimpan.', { exact: true })).toBeVisible(); await ok();
    const first = (await api('/api/v1/merchant-profile')).data.payment_qr_url; expect(first).toContain('/branch-payment-qr/');
    await page.reload(); await page.getByRole('tab', { name: 'QR pembayaran statis', exact: true }).click(); await expect(page.getByAltText('QR pembayaran cabang')).toBeVisible();
    await page.getByAltText('QR pembayaran cabang').evaluate(async image => { await image.decode(); });
    expect(await page.getByAltText('QR pembayaran cabang').evaluate(img => img.complete && img.naturalWidth === 320)).toBeTruthy();
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme); await page.goto(base + '/merchant/settings');
        await expect(page.locator('.v-autocomplete').filter({ has: page.getByLabel('Provinsi', { exact: true }) })).toContainText('Aceh'); await expect(page.locator('.v-autocomplete').filter({ has: page.getByLabel('Kecamatan', { exact: true }) })).toContainText('Bakongan');
        await page.screenshot({ path: path.join(output, 'regions-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        await page.getByRole('button', { name: 'Akun', exact: true }).click(); await expect(page.getByRole('link', { name: 'Profil saya', exact: true })).toBeVisible();
        await page.screenshot({ path: path.join(output, 'account-menu-' + theme + '-' + width + '.png'), animations: 'disabled' });
        await page.getByRole('link', { name: 'Profil saya', exact: true }).click(); await expect(page.getByLabel('Nama lengkap', { exact: true })).toHaveValue(name);
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
        await page.screenshot({ path: path.join(output, 'profile-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
    }
    await page.getByLabel('Nama lengkap', { exact: true }).fill('Profil QA tersimpan'); await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).click();
    await expect(page.locator('.swal2-popup')).toContainText('Perubahan berhasil disimpan.'); await page.screenshot({ path: path.join(output, 'success.png'), animations: 'disabled' }); await ok();
    await page.getByRole('button', { name: 'Akun', exact: true }).click(); await expect(page.locator('.account-menu')).toContainText('Profil QA tersimpan'); await page.keyboard.press('Escape');
    // Restore the fixture name so guarded cleanup can verify ownership.
    await page.getByLabel('Nama lengkap', { exact: true }).fill(name); await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).click(); await ok();
    await page.getByLabel('Kata sandi untuk menghapus akun', { exact: true }).fill('Qa-' + run); await page.getByRole('button', { name: 'Hapus akun', exact: true }).click();
    await expect(page.locator('.swal2-popup')).toContainText('Konfirmasi hapus'); await page.screenshot({ path: path.join(output, 'delete-confirm.png'), animations: 'disabled' });
    await page.getByRole('button', { name: 'Batal', exact: true }).click();
    await page.getByRole('button', { name: 'Hapus akun', exact: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click();
    await expect(page.locator('.swal2-popup')).toContainText('Akun pemilik bisnis tidak dapat dihapus.'); await page.screenshot({ path: path.join(output, 'error.png'), animations: 'disabled' }); await ok();
    await page.goto(base + '/merchant/settings');
    await page.getByRole('tab', { name: 'Informasi cabang', exact: true }).click(); await page.getByLabel('Nama cabang', { exact: true }).fill('Draf tidak ikut disimpan');
    await page.getByRole('tab', { name: 'Rekening pembayaran', exact: true }).click(); await page.getByRole('button', { name: 'Ubah rekening', exact: true }).click();
    await dialog.getByRole('button', { name: 'Tutup dialog', exact: true }).focus(); await page.keyboard.press('Shift+Tab'); await expect(dialog.getByRole('button', { name: 'Simpan rekening', exact: true })).toBeFocused();
    await dialog.getByRole('button', { name: 'Simpan rekening', exact: true }).click(); await expect(dialog).toHaveCount(0); await ok();
    expect((await api('/api/v1/merchant-profile')).data.name).toBe('Cabang Senayan QA');
    await page.getByRole('tab', { name: 'Informasi cabang', exact: true }).click(); await expect(page.getByLabel('Nama cabang', { exact: true })).toHaveValue('Draf tidak ikut disimpan');
    await page.getByRole('tab', { name: 'QR pembayaran statis', exact: true }).click();
    await page.getByLabel('Gambar QR statis', { exact: true }).setInputFiles({ name: 'pending.png', mimeType: 'image/png', buffer: qr.stdout });
    await page.locator('.qr-dropzone').evaluate(element => { const dataTransfer = new DataTransfer(); dataTransfer.items.add(new File(['invalid'], 'invalid.txt', { type: 'text/plain' })); element.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer })); });
    await expect(page.getByText('Pilih satu gambar PNG, JPG, atau WebP maksimal 3 MB.', { exact: true })).toBeVisible(); await ok(); await expect(page.getByRole('button', { name: 'Simpan QR', exact: true })).toBeDisabled();
    // Dropping a file uses the same upload flow as choosing it from a device.
    await page.locator('.qr-dropzone').evaluate((element, base64) => { const bytes = Uint8Array.from(atob(base64), c => c.charCodeAt(0)); const dataTransfer = new DataTransfer(); dataTransfer.items.add(new File([bytes], 'qr-pengganti.png', { type: 'image/png' })); element.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer })); }, qr.stdout.toString('base64'));
    await expect(page.getByText('qr-pengganti.png', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Simpan QR', exact: true }).click(); await expect(page.getByText('QR statis berhasil disimpan.', { exact: true })).toBeVisible(); await ok();
    expect((await api('/api/v1/merchant-profile')).data.name).toBe('Cabang Senayan QA');
    expect((await page.request.get(base + first, { maxRedirects: 0 })).status()).toBe(404);
    await page.getByRole('button', { name: 'Hapus QR', exact: true }).click(); await page.getByRole('button', { name: 'Ya, hapus', exact: true }).click();
    await expect(page.getByText('QR statis dihapus.', { exact: true })).toBeVisible(); await ok(); await page.reload(); await page.getByRole('tab', { name: 'QR pembayaran statis', exact: true }).click(); await expect(page.getByAltText('QR pembayaran cabang')).toHaveCount(0);
    await page.getByRole('tab', { name: 'Rekening pembayaran', exact: true }).click(); await expect(page.getByText('001234567890', { exact: true })).toBeVisible(); expect(errors).toEqual([]);
    console.log('Pengaturan cabang: profil/rekening persisten, QR unggah/ganti/hapus, pratinjau aman, satu cabang, Profil, menu akun, select wilayah dan SweetAlert lulus; 21 screenshot.');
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
            Illuminate\\Support\\Facades\\DB::table('tenants')->whereIn('id',$tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id',$user->id)->delete(); Illuminate\\Support\\Facades\\DB::table('users')->where('id',$user->id)->delete();
        });
    `], { cwd: process.cwd(), env: { ...process.env, SETTINGS_QA_EMAIL: email, SETTINGS_QA_NAME: name }, encoding: 'utf8' });
    if (cleanup.status !== 0) throw new Error('Pembersihan pengaturan QA gagal: ' + cleanup.stderr + cleanup.stdout);
}
