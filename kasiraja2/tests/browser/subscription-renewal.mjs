import {chromium, expect} from '@playwright/test';
import {readFile, writeFile, mkdir} from 'node:fs/promises';
const base = process.env.RENEWAL_BASE_URL ?? 'https://rejify.akbararkana.com';
const ownerEmail = process.env.RENEWAL_OWNER_EMAIL ?? 'budi.santoso@rejify.test';
const ownerPassword = process.env.RENEWAL_OWNER_PASSWORD ?? 'CobaRejify2026!';
const access = JSON.parse(await readFile('.cache/rejify-staging-access.json', 'utf8'));
const browser = await chromium.launch({channel:'chrome'});
const errors = [], failures = [];
const report = {base, ownerEmail, checks:[], errors, failures};
const observe = page => {
    page.on('pageerror', e => errors.push(e.message));
    page.on('response', r => {if(r.url().includes('/api/v1/') && r.status() >= 400) failures.push({path:new URL(r.url()).pathname,status:r.status()});});
};
async function login(page, email, password) {
    await page.goto(base+'/login');
    await page.locator('input[name=email]').fill(email);
    await page.locator('input[name=password]').fill(password);
    await page.locator('button[type=submit]').click();
    await page.waitForURL(u=>u.pathname !== '/login');
}
try {
    const owner = await browser.newPage({viewport:{width:1440,height:1000}}); observe(owner);
    await login(owner, ownerEmail, ownerPassword);
    await owner.goto(base+'/subscription');
    await expect(owner.getByRole('button',{name:'Ajukan perpanjangan Pro',exact:true})).toBeEnabled();
    const billing = () => owner.evaluate(async () => (await fetch('/api/v1/billing',{headers:{Accept:'application/json'}})).json());

    const before = await billing();
    await owner.getByRole('button',{name:'Ajukan perpanjangan Pro',exact:true}).click();
    await expect(owner.locator('.swal2-popup')).toContainText('Masa aktif berubah setelah pembayaran diverifikasi');
    const requested = owner.waitForResponse(r=>r.url().endsWith('/api/v1/billing/renewal-requests') && r.request().method()==='POST');
    await owner.getByRole('button',{name:'Ajukan',exact:true}).click();
    expect((await requested).status()).toBe(200);
    await expect(owner.locator('.swal2-popup')).toContainText('Permintaan perpanjangan tercatat');
    await owner.getByRole('button',{name:'OK',exact:true}).click();
    const pending = await billing();
    expect(pending.entitlements.subscription.ends_at).toBe(before.entitlements.subscription.ends_at);
    report.checks.push('owner request does not activate access');
    const admin = await browser.newPage({viewport:{width:1440,height:1000}}); observe(admin);
    await login(admin, access.admin_email, access.admin_password);
    await admin.goto(base+'/platform/tenants');
    await admin.getByLabel('Cari toko atau email admin').fill('admin@kasiraja.test');
    await expect(admin.locator('tr').filter({hasText:'admin@kasiraja.test'})).toBeVisible();
    await admin.locator('button[aria-label="Aktivasi / perpanjang"]:visible').first().click();
    await expect(admin.getByRole('dialog').locator('.v-select__selection-text')).toHaveText('Pro');
    await expect(admin.getByRole('dialog')).toContainText('1 bulan / periode');
    await admin.getByRole('dialog').getByRole('button',{name:'Batal',exact:true}).click();
    report.checks.push('legacy owner preselects current monthly Pro');
    await admin.getByLabel('Cari toko atau email admin').fill(ownerEmail);
    await expect(admin.locator('tr').filter({hasText:ownerEmail})).toBeVisible();
    await admin.locator('button[aria-label="Aktivasi / perpanjang"]:visible').first().click();
    const dialog = admin.getByRole('dialog');
    await expect(dialog.locator('.v-select__selection-text')).toHaveText('Pro');
    await dialog.getByLabel('Referensi bukti pembayaran').fill('DEMO-BROWSER-RENEWAL-'+Date.now());
    await dialog.getByLabel('Catatan verifikasi').fill('Synthetic browser acceptance; no real payment.');
    await dialog.getByLabel('Saya sudah memeriksa bukti pembayaran dan nominalnya').check();
    const activated = admin.waitForResponse(r=>r.url().endsWith('/activate') && r.request().method()==='POST');
    await dialog.getByRole('button',{name:'Aktifkan langganan',exact:true}).click();
    const activation = await activated;
    expect(activation.status()).toBe(201);
    const event = await activation.json();
    const duplicate = await admin.request.post(activation.url(),{headers:{...activation.request().headers(),Origin:base},data:activation.request().postDataJSON()});
    expect(duplicate.status()).toBe(200); expect((await duplicate.json()).id).toBe(event.id);
    const after = await billing();
    expect(after.entitlements.subscription.status).toBe('active');
    expect(after.entitlements.subscription.ends_at).not.toBe(before.entitlements.subscription.ends_at);
    report.checks.push('manual activation succeeds','duplicate activation is idempotent');
    report.after = {status:after.entitlements.subscription.status,ends_at:after.entitlements.subscription.ends_at};
    await owner.reload();
    await mkdir('docs/evidence/renewal',{recursive:true});
    await owner.screenshot({path:'docs/evidence/renewal/owner-active.png',fullPage:true});
    await admin.screenshot({path:'docs/evidence/renewal/platform-renewal.png',fullPage:true});
    expect(errors).toEqual([]); expect(failures).toEqual([]);
    await writeFile('docs/evidence/renewal/browser.json',JSON.stringify(report,null,2));
    console.log(JSON.stringify(report));
} catch (error) {
    const message = String(error).replaceAll(access.admin_password, '[redacted]').replaceAll(ownerPassword, '[redacted]');
    throw new Error(message);
} finally {await browser.close();}


