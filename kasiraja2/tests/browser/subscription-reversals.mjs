import { chromium, expect } from '@playwright/test';
import { randomUUID, randomBytes } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test', run = randomUUID(), name = 'Referral QA ' + run;
const partnerEmail = 'refpartner-qa-' + run + '@example.test', buyerEmail = 'referred-qa-' + run + '@example.test', code = 'RQA' + run.replaceAll('-', '').slice(0, 20).toUpperCase();
const partnerName = 'Mitra QA ' + run, buyerName = 'Tenant Rujukan QA ' + run, password = 'Qa-' + run;
const output = path.resolve('docs/screenshots/subscription-reversals'); await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const partner = await browser.newPage(), buyer = await browser.newPage(), page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = []; for (const p of [partner, buyer, page]) p.on('pageerror', e => errors.push(e.message));
async function register(p, email) { await p.goto(base + '/register'); await p.getByLabel('Nama', { exact: true }).fill(name); await p.getByLabel('Email', { exact: true }).fill(email); await p.getByLabel('Kata sandi', { exact: true }).fill(password); await p.getByLabel('Konfirmasi kata sandi', { exact: true }).fill(password); await p.getByRole('button', { name: 'Buat akun KasirAja', exact: true }).click(); await expect(p.getByRole('heading', { name: 'Siapkan bisnis Anda' })).toBeVisible(); }
async function api(path, body, method = 'POST') { return page.evaluate(async ({ path, body, method }) => { const r = await fetch('/api/v1/platform/' + path, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: body ? JSON.stringify(body) : undefined }); return { status: r.status, data: await r.json() }; }, { path, body, method }); }
try {
    await register(partner, partnerEmail); await partner.getByLabel('Nama bisnis', { exact: true }).fill(partnerName); await partner.getByLabel('Nama merchant', { exact: true }).fill('Cabang mitra QA'); await partner.getByRole('button', { name: 'Buat merchant', exact: true }).click(); await expect(partner).toHaveURL(base + '/dashboard');
    await page.goto(base + '/login'); await page.getByLabel('Email', { exact: true }).fill('demo.platform@kasiraja.test'); await page.getByLabel('Kata sandi', { exact: true }).fill('DemoPlatform2026!'); await page.getByRole('button', { name: 'Masuk ke KasirAja', exact: true }).click(); await expect(page).toHaveURL(base + '/platform/tenants');
    await page.goto(base + '/platform/referrals'); await page.getByRole('button', { name: 'Tambah kode', exact: true }).click(); const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Cari mitra / email pemilik', { exact: true }).fill(partnerEmail);  await dialog.locator('.v-select').filter({ hasText: 'Tenant mitra' }).click(); await page.getByRole('option', { name: partnerName + ' · ' + partnerEmail, exact: true }).click();
    await dialog.getByLabel('Kode referral', { exact: true }).fill(code); await dialog.getByLabel('Nama program', { exact: true }).fill(name); await dialog.getByRole('button', { name: 'Simpan perubahan', exact: true }).click(); await expect(dialog).toHaveCount(0);
    await register(buyer, buyerEmail); await buyer.getByLabel('Nama bisnis', { exact: true }).fill(buyerName); await buyer.getByLabel('Nama merchant', { exact: true }).fill('Cabang rujukan QA'); await buyer.getByLabel('Kode referral (opsional)', { exact: true }).fill(code); await buyer.screenshot({ path: path.join(output, 'onboarding-light.png'), animations: 'disabled' }); await buyer.getByRole('button', { name: 'Buat merchant', exact: true }).click(); await expect(buyer).toHaveURL(base + '/dashboard');
    await page.reload(); const codeRow = page.getByRole('row').filter({ hasText: code }); await expect(codeRow).toHaveCount(1); await codeRow.getByRole('button', { name: 'Ubah kode', exact: true }).click(); await dialog.getByLabel('Komisi (%)', { exact: true }).fill('20'); await dialog.getByLabel('Alasan perubahan', { exact: true }).fill('Tarif baru hanya untuk rujukan berikutnya'); await dialog.getByRole('button', { name: 'Simpan perubahan', exact: true }).click(); await expect(dialog).toHaveCount(0);
    const tenant = (await api('tenants?search=' + encodeURIComponent(buyerEmail), undefined, 'GET')).data.data[0].id;
    const plan = await api('plans', { name, price_minor: 14900000, billing_days: 30, user_limit: 20, merchant_limit: 5, product_limit: 1000, trial_days: 14, staff_invitations: true, is_default: false }); expect(plan.status).toBe(201);
    const paid = await api('tenants/' + tenant + '/activate', { subscription_plan_id: plan.data.id, periods: 1, request_key: randomBytes(16).toString('hex'), reference: 'SUB-' + run, payment_verified: true, expected_price_minor: 14900000, expected_billing_days: 30 }); expect(paid.status).toBe(201);
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await page.goto(base + '/platform/history');
        if (width < 960) {
            const panel = page.locator('.v-expansion-panel').first(); await panel.locator('.v-expansion-panel-title').click();
            await panel.getByRole('button', { name: 'Koreksi / refund', exact: true }).click();
        } else await page.getByRole('row').filter({ hasText: buyerName }).getByRole('button', { name: 'Koreksi / refund', exact: true }).click();
        await expect(dialog).toContainText('Rp 149.000');
        await dialog.getByLabel('Referensi bukti refund / koreksi', { exact: true }).fill('REFUND-' + run);
        await dialog.getByLabel('Alasan koreksi', { exact: true }).fill('Simulasi refund sintetis tanpa transfer riil');
        await dialog.getByLabel('Saya telah memeriksa pengembalian dana penuh ke pelanggan').check();
        await dialog.getByRole('button', { name: 'Tutup dialog', exact: true }).focus(); await page.keyboard.press('Shift+Tab');
        await expect(dialog.getByRole('button', { name: 'Catat pembalikan', exact: true })).toBeFocused();
        await page.screenshot({ path: path.join(output, 'refund-' + theme + '-' + width + '.png'), animations: 'disabled' });
        if (theme !== 'dark' || width !== 1440) { await dialog.getByRole('button', { name: 'Batal', exact: true }).click(); await expect(dialog).toHaveCount(0); }
    }
    const sent = page.waitForRequest(r => r.url().endsWith('/reverse') && r.method() === 'POST');
    await dialog.getByRole('button', { name: 'Catat pembalikan', exact: true }).click(); const refundRequest = await sent;
    await expect(dialog).toHaveCount(0); await expect(page.getByText('Pembayaran dibalik', { exact: true }).first()).toBeVisible();
    const replay = await api('subscription-payments/' + paid.data.id + '/reverse', JSON.parse(refundRequest.postData())); expect(replay.status).toBe(200);
    const commissions = await api('referral-commissions?search=' + code, undefined, 'GET'); expect(commissions.data.records.data[0].status).toBe('void');
    const ledger = await api('cashflow?search=Refund%20langganan%20%23' + paid.data.id, undefined, 'GET'); expect(ledger.data.entries.data).toHaveLength(1); expect(ledger.data.entries.data[0].source).toBe('subscription_refund');
    const blocked = await api('cashflow/entries/' + ledger.data.entries.data[0].id + '/void', { request_key: randomBytes(16).toString('hex'), reason: 'Tidak boleh manual' }); expect(blocked.status).toBe(409);
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 }); await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const section of ['history', 'reports']) {
            await page.goto(base + '/platform/' + section); await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            if (width < 960) await page.locator('.v-expansion-panel-title').first().click();
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.screenshot({ path: path.join(output, section + '-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
    }
    expect(errors).toEqual([]); console.log('Refund UI, komisi void, ledger terlindungi dan retry idempotent lulus; 19 screenshot.');
} catch (e) { await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }); throw e; }
finally {
    await browser.close();
    const cleanup = spawnSync('C:/Users/akbar/.config/herd/bin/php84/php.exe', ['-r', `
        require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        Illuminate\\Support\\Facades\\DB::transaction(function () {
            $emails=[getenv('REF_QA_PARTNER'),getenv('REF_QA_BUYER')]; $name=getenv('REF_QA_NAME'); $code=getenv('REF_QA_CODE');
            if (!preg_match('/^refpartner-qa-[a-f0-9-]{36}@example\\.test$/D',$emails[0]) || !preg_match('/^referred-qa-[a-f0-9-]{36}@example\\.test$/D',$emails[1]) || !preg_match('/^RQA[A-F0-9]{20}$/D',$code)) throw new RuntimeException('Invalid fixture');
            $users=Illuminate\\Support\\Facades\\DB::table('users')->whereIn('email',$emails)->get(); foreach($users as $user) if ($user->name!==$name || $user->is_platform_admin) throw new RuntimeException('QA owner mismatch');
            $ids=$users->pluck('id'); $tenants=Illuminate\\Support\\Facades\\DB::table('tenants')->whereIn('owner_id',$ids)->pluck('id'); $branches=Illuminate\\Support\\Facades\\DB::table('merchants')->whereIn('tenant_id',$tenants)->pluck('id');
            if (Illuminate\\Support\\Facades\\DB::table('merchant_memberships')->whereIn('merchant_id',$branches)->whereNotIn('user_id',$ids)->exists()) throw new RuntimeException('Shared QA tenant');
            $codes=Illuminate\\Support\\Facades\\DB::table('referral_codes')->where('code',$code)->whereIn('referrer_tenant_id',$tenants)->pluck('id');
            if (Illuminate\\Support\\Facades\\DB::table('tenant_referrals')->whereIn('referral_code_id',$codes)->whereNotIn('tenant_id',$tenants)->exists()) throw new RuntimeException('Shared referral code');
            $attrs=Illuminate\\Support\\Facades\\DB::table('tenant_referrals')->whereIn('tenant_id',$tenants)->pluck('id'); $cash=Illuminate\\Support\\Facades\\DB::table('referral_commissions')->whereIn('tenant_referral_id',$attrs)->whereNotNull('cash_entry_id')->pluck('cash_entry_id');
            $payments=Illuminate\\Support\\Facades\\DB::table('platform_subscription_events')->whereIn('tenant_id',$tenants)->pluck('id');
            $refundCash=Illuminate\\Support\\Facades\\DB::table('subscription_payment_reversals')->whereIn('payment_event_id',$payments)->whereNotNull('cash_entry_id')->pluck('cash_entry_id');
            Illuminate\\Support\\Facades\\DB::table('subscription_payment_reversals')->whereIn('payment_event_id',$payments)->delete();
            Illuminate\\Support\\Facades\\DB::table('platform_cash_entries')->whereIn('id',$refundCash)->where('source','subscription_refund')->delete();
            Illuminate\\Support\\Facades\\DB::table('referral_events')->whereIn('referral_code_id',$codes)->delete(); Illuminate\\Support\\Facades\\DB::table('referral_commissions')->whereIn('tenant_referral_id',$attrs)->delete(); Illuminate\\Support\\Facades\\DB::table('tenant_referrals')->whereIn('id',$attrs)->delete(); Illuminate\\Support\\Facades\\DB::table('referral_codes')->whereIn('id',$codes)->delete();
            Illuminate\\Support\\Facades\\DB::table('platform_cash_entries')->whereIn('id',$cash)->where('source','referral')->delete();
            $plans=Illuminate\\Support\\Facades\\DB::table('subscription_plans')->where('name',$name)->where('is_default',false)->pluck('id'); if (Illuminate\\Support\\Facades\\DB::table('tenant_subscriptions')->whereIn('subscription_plan_id',$plans)->whereNotIn('tenant_id',$tenants)->exists()) throw new RuntimeException('Shared QA plan');
            Illuminate\\Support\\Facades\\DB::table('platform_subscription_events')->whereIn('tenant_id',$tenants)->orWhereIn('subscription_plan_id',$plans)->delete(); Illuminate\\Support\\Facades\\DB::table('platform_management_events')->whereIn('tenant_id',$tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('model_has_roles')->where('model_type',App\\Models\\User::class)->whereIn('model_id',$ids)->delete(); Illuminate\\Support\\Facades\\DB::table('model_has_permissions')->where('model_type',App\\Models\\User::class)->whereIn('model_id',$ids)->delete(); Illuminate\\Support\\Facades\\DB::table('roles')->whereIn('merchant_id',$branches)->delete();
            Illuminate\\Support\\Facades\\DB::table('users')->whereIn('id',$ids)->update(['assigned_merchant_id'=>null]); Illuminate\\Support\\Facades\\DB::table('tenants')->whereIn('id',$tenants)->delete(); Illuminate\\Support\\Facades\\DB::table('subscription_plans')->whereIn('id',$plans)->delete(); Illuminate\\Support\\Facades\\DB::table('sessions')->whereIn('user_id',$ids)->delete(); Illuminate\\Support\\Facades\\DB::table('users')->whereIn('id',$ids)->delete();
        });
    `], { cwd: process.cwd(), env: { ...process.env, REF_QA_PARTNER: partnerEmail, REF_QA_BUYER: buyerEmail, REF_QA_NAME: name, REF_QA_CODE: code }, encoding: 'utf8' });
    if (cleanup.status !== 0) throw new Error('Pembersihan referral QA gagal: ' + cleanup.stderr + cleanup.stdout);
}
