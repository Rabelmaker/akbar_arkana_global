import { chromium, expect } from '@playwright/test';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdir } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const run = randomUUID();
const email = 'cash-qa-' + run + '@example.test';
const owner = 'Kasir QA ' + run;
const output = path.resolve('docs/screenshots/cash-desk');
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const failures = [];
page.on('pageerror', error => failures.push(error.message));

async function select(label, title) {
    await page.getByRole('dialog').locator('.v-select').filter({ hasText: label }).click();
    await page.getByRole('option', { name: title, exact: true }).click();
}

async function api(url, body, method = 'POST') {
    const result = await page.evaluate(async ({ url, body, method }) => {
        const response = await fetch(url, {
            method, headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        return { status: response.status, body: await response.json() };
    }, { url, body, method });
    expect(result.status, JSON.stringify(result.body)).toBeLessThan(300);
    return result.body;
}

async function saveEntry(title, amount, direction = 'Pengeluaran') {
    await page.getByRole('button', { name: 'Catat cashflow', exact: true }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Judul catatan', { exact: true }).fill(title);
    if (direction === 'Pemasukan') await select('Jenis', direction);
    await dialog.getByLabel('Nominal', { exact: true }).fill(amount);
    await select('Perhitungan shift', 'Pagi QA · ' + owner);
    await dialog.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.locator('.v-dialog .v-overlay__scrim')).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: title })).toBeVisible();
}

try {
    await page.goto(base + '/register');
    await page.getByLabel('Nama', { exact: true }).fill(owner);
    await page.getByLabel('Email', { exact: true }).fill(email);
    const password = randomBytes(20).toString('hex') + '-QA';
    await page.getByLabel('Kata sandi', { exact: true }).fill(password);
    await page.getByLabel('Konfirmasi kata sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Buat akun KasirAja', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Siapkan bisnis Anda' })).toBeVisible();
    await page.getByLabel('Nama bisnis', { exact: true }).fill('Cash Desk QA ' + run);
    await page.getByLabel('Nama merchant', { exact: true }).fill('Cabang Sintetis QA');
    await page.getByRole('button', { name: 'Buat merchant', exact: true }).click();
    await expect(page).toHaveURL(base + '/dashboard');
    await page.goto(base + '/shifts');
    await page.getByRole('button', { name: 'Buka shift', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Nama shift', { exact: true }).fill('Pagi QA');
    await page.getByRole('dialog').getByLabel('Saldo awal tunai', { exact: true }).fill('100000');
    await page.getByRole('dialog').getByRole('button', { name: 'Buka shift', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Pagi QA Aktif' })).toBeVisible();
    await page.goto(base + '/cashflow');
    await saveEntry('Pemasukan QA', '25000.01', 'Pemasukan');
    await saveEntry('Operasional QA', '5000');
    await page.getByRole('row').filter({ hasText: 'Operasional QA' })
        .getByRole('button', { name: 'Koreksi catatan', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Nominal', { exact: true }).fill('7000');
    await page.getByRole('dialog').getByLabel('Alasan koreksi', { exact: true }).fill('Nominal nota disesuaikan');
    await page.getByRole('dialog').getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: 'Operasional QA' })).toHaveCount(2);
    await expect(page.getByRole('row').filter({ hasText: 'Dibatalkan' })).toHaveCount(1);
    await saveEntry('Catatan batal QA', '1000');
    await page.getByRole('row').filter({ hasText: 'Catatan batal QA' })
        .getByRole('button', { name: 'Batalkan catatan', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Alasan pembatalan', { exact: true }).fill('Catatan uji dibatalkan');
    await page.getByRole('dialog').getByRole('button', { name: 'Batalkan catatan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.goto(base + '/shifts');
    await page.getByRole('button', { name: 'Ganti shift', exact: true }).click();
    const closing = page.getByRole('dialog');
    await expect(closing).toContainText('118.000,01');
    await closing.getByLabel('Kas fisik yang dihitung', { exact: true }).fill('118000.01');
    await closing.getByLabel('Nama shift berikutnya', { exact: true }).fill('Siang QA');
    await closing.getByLabel('Saldo awal shift berikutnya', { exact: true }).fill('50000');
    await page.screenshot({ path: path.join(output, 'closing-desktop.png'), animations: 'disabled' });
    await closing.getByRole('button', { name: 'Ganti shift', exact: true }).click();
    await expect(closing).toHaveCount(0);
    await expect(page.getByRole('heading', { name: 'Siang QA Aktif' })).toBeVisible();
    await page.getByRole('row').filter({ hasText: 'Pagi QA' }).getByRole('button', { name: 'Lihat shift' }).click();
    await expect(page.getByRole('dialog')).toContainText('118.000,01');
    await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    await expect(page.locator('.v-dialog .v-overlay__scrim')).toHaveCount(0);

    const context = await api('/api/v1/merchant-context', undefined, 'GET');
    const merchant = context.active_merchant_id;
    const catalog = '/api/v1/catalog/' + merchant;
    const operations = '/api/v1/operations/' + merchant;
    const category = await api(catalog + '/categories', { name: 'Kopi', parent_id: null, sort_order: 0, archived: false });
    const product = await api(catalog + '/products', { name: 'Kopi Susu QA', sku: 'QA-KOPI', category_id: category.id,
        selling_price: '25000.01', cost_price: '10000', type: 'recipe', is_active: true });
    const ingredient = await api(operations + '/ingredients', { name: 'Biji kopi QA', unit: 'g' });
    await api(operations + '/recipes', { product_id: product.id, inventory_item_id: ingredient.id, quantity: '18.0001' });
    await api(operations + '/inventory/' + ingredient.id + '/movements', { request_id: randomBytes(16).toString('hex'),
        direction: 'in', quantity: '100', note: 'Fixture sintetis' });
    await api(catalog + '/products/' + product.id + '/variants', { name: 'Besar', sku: 'QA-BESAR', selling_price: '30000.01', is_active: true });

    await page.goto(base + '/pos');
    await page.getByRole('button', { name: 'Tambah', exact: true }).click();
    await select('Varian', 'Besar · Rp 30.000,01');
    await page.getByRole('dialog').getByLabel('Jumlah', { exact: true }).fill('2');
    await page.screenshot({ path: path.join(output, 'pos-options-desktop.png'), animations: 'disabled' });
    await page.getByRole('button', { name: 'Tambahkan ke keranjang', exact: true }).click();
    await page.getByRole('button', { name: 'Checkout', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Uang diterima', { exact: true }).fill('70000');
    await page.screenshot({ path: path.join(output, 'pos-checkout-desktop.png'), animations: 'disabled' });
    await page.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click();
    await expect(page.getByRole('dialog', { name: 'Checkout', exact: true })).toHaveCount(0);
    await expect(page.getByRole('dialog')).toContainText('9.999,98');
    await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    const orders = await api('/api/v1/pos/' + merchant + '/orders', undefined, 'GET');
    const order = orders.orders.data[0];
    expect(order.total_minor).toBe(6000002);
    const shifts = await api('/api/v1/cash/' + merchant + '/shifts', undefined, 'GET');
    expect(shifts.current.summary.expected_cash_minor).toBe(11000002);
    await page.goto(base + '/orders');
    await page.getByRole('button', { name: 'Lihat pesanan', exact: true }).first().click();
    await expect(page.getByRole('dialog')).toContainText('Kopi Susu QA');
    await page.getByRole('button', { name: 'Mulai siapkan', exact: true }).click();
    await page.getByRole('button', { name: 'Tandai siap', exact: true }).click();
    await page.getByRole('button', { name: 'Selesaikan pesanan', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Selesai');
    await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();

    await page.goto(base + '/discounts');
    await page.getByRole('button', { name: 'Tambah diskon', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Nama promosi', { exact: true }).fill('Diskon QA');
    await page.getByRole('dialog').getByLabel('Persentase', { exact: true }).fill('10');
    await page.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.getByRole('row').filter({ hasText: 'Diskon QA' }).getByRole('button', { name: 'Ubah promosi', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Persentase', { exact: true }).fill('12.5');
    await page.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: 'Diskon QA' })).toContainText('12.5%');
    await page.getByRole('button', { name: 'Arsipkan promosi', exact: true }).click();
    await page.getByRole('button', { name: 'Arsipkan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByRole('row').filter({ hasText: 'Diskon QA' })).toContainText('Diarsipkan');
    await page.getByRole('button', { name: 'Pulihkan promosi', exact: true }).click();
    await page.getByRole('button', { name: 'Pulihkan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.goto(base + '/vouchers');
    await page.getByRole('button', { name: 'Tambah voucher', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Nama promosi', { exact: true }).fill('Voucher QA');
    await page.getByRole('dialog').getByLabel('Kode voucher', { exact: true }).fill('QA-1000');
    await select('Jenis potongan', 'Nominal');
    await page.getByRole('dialog').getByLabel('Nominal potongan', { exact: true }).fill('1000');
    await page.getByRole('dialog').getByLabel('Kuota penggunaan (opsional)', { exact: true }).fill('1');
    await page.screenshot({ path: path.join(output, 'voucher-editor-desktop.png'), animations: 'disabled' });
    await page.getByRole('button', { name: 'Simpan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.goto(base + '/pos');
    await page.getByRole('button', { name: 'Tambah', exact: true }).click();
    await page.getByRole('button', { name: 'Tambahkan ke keranjang', exact: true }).click();
    await page.getByRole('button', { name: 'Checkout', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Kode voucher (opsional)', { exact: true }).fill('qa-1000');
    await page.getByRole('button', { name: 'Terapkan promosi', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('24.000,01');
    await page.getByRole('dialog').getByLabel('Lunas', { exact: true }).uncheck();
    await page.getByRole('button', { name: 'Buat pesanan', exact: true }).click();
    await expect(page.getByRole('dialog', { name: 'Checkout', exact: true })).toHaveCount(0);
    await page.getByRole('dialog').getByRole('link', { name: 'Lihat pesanan', exact: true }).click();
    await page.getByRole('button', { name: 'Lihat pesanan', exact: true }).first().click();
    await page.getByRole('button', { name: 'Terima pembayaran', exact: true }).click();
    await select('Metode pembayaran', 'QRIS statis');
    await page.getByRole('dialog').getByLabel('Pembayaran sudah diterima dan diverifikasi', { exact: true }).check();
    await page.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Lunas');
    await page.getByRole('button', { name: 'Pengembalian penuh', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Alasan', { exact: true }).fill('Pengembalian fixture sintetis');
    await page.getByRole('button', { name: 'Catat pengembalian', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Dikembalikan');
    await page.screenshot({ path: path.join(output, 'order-refund-desktop.png'), animations: 'disabled' });
    await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    const ledger = await api('/api/v1/cash/' + merchant + '/entries', undefined, 'GET');
    const automatic = ledger.entries.data.filter(entry => entry.order_id);
    expect(automatic).toHaveLength(3);
    expect(automatic.every(entry => !entry.can_edit)).toBeTruthy();

    await api('/api/v1/promotions/' + merchant + '/vouchers', { name: 'Kuota bersamaan QA', code: 'QA-RACE', type: 'fixed',
        value: '1000', min_purchase: '0', max_discount: null, max_uses: 1, start_date: null, end_date: null, is_active: true });
    const race = await page.evaluate(async ({ merchant, product, ids }) => Promise.all(ids.map(async request_id => {
        const response = await fetch('/api/v1/pos/' + merchant + '/checkout', {
            method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: JSON.stringify({ request_id, items: [{ product_id: product, variant_id: null, addon_ids: [], quantity: 1 }],
                method: 'transfer', paid: true, voucher_code: 'QA-RACE', expected_total_minor: 2400001 }),
        });
        return response.status;
    })), { merchant, product: product.id, ids: [randomBytes(16).toString('hex'), randomBytes(16).toString('hex')] });
    expect(race.sort()).toEqual([201, 422]);

    const dashboard = await api('/api/v1/insights/' + merchant + '/dashboard', undefined, 'GET');
    expect(dashboard.today.sales_minor).toBe(10800004);
    expect(dashboard.today.refund_minor).toBe(2400001);
    expect(dashboard.today.net_sales_minor).toBe(8400003);
    expect(dashboard.today.net_cashflow_minor).toBe(10200004);
    const report = await api('/api/v1/insights/' + merchant + '/reports?start=' + dashboard.today.date + '&end=' + dashboard.today.date, undefined, 'GET');
    expect(report.totals.net_sales_minor).toBe(dashboard.today.net_sales_minor);
    expect(report.totals.net_cashflow_minor).toBe(dashboard.today.net_cashflow_minor);
    await page.goto(base + '/reports');
    const downloading = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Ekspor CSV', exact: true }).click();
    const download = await downloading;
    expect(download.suggestedFilename()).toMatch(/^laporan-.*\.csv$/);
    const csvStream = await download.createReadStream();
    let csv = '';
    for await (const chunk of csvStream) csv += chunk.toString();
    expect(csv).toContain('108000.04,24000.01,84000.03');

    const publicTable = await api(operations + '/tables', { name: 'Meja QR QA', capacity: 2 });
    await page.goto(base + '/customer-menu');
    await page.getByRole('button', { name: 'Publikasikan menu', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Nama tautan', { exact: true }).fill('Menu meja QA');
    await select('Meja (opsional)', 'Meja QR QA');
    await page.getByRole('button', { name: 'Publikasikan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveAccessibleName('QR dan tautan menu');
    const publicUrl = await page.getByRole('dialog').getByLabel('Tautan pelanggan', { exact: true }).inputValue();
    const qrImage = page.getByRole('dialog').getByAltText('QR menu pelanggan', { exact: true });
    await expect.poll(() => qrImage.evaluate(image => image.complete && image.naturalWidth > 0)).toBeTruthy();
    await page.screenshot({ path: path.join(output, 'customer-menu-qr-desktop.png'), animations: 'disabled' });
    await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    const guest = await browser.newContext({ viewport: { width: 390, height: 1000 } });
    const customer = await guest.newPage();
    customer.on('pageerror', error => failures.push(error.message));
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await customer.setViewportSize({ width, height: 1000 });
        await customer.goto(publicUrl);
        await customer.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await customer.reload();
        await expect(customer.getByRole('heading', { name: 'Cabang Sintetis QA', exact: true })).toBeVisible();
        await expect(customer.getByText('Meja QR QA', { exact: true })).toBeVisible();
        await expect(customer.getByRole('heading', { name: 'Kopi Susu QA', exact: true })).toBeVisible();
        expect(await customer.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
        await customer.screenshot({ path: path.join(output, 'public-menu-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
    }
    await customer.getByLabel('Anggaran per item', { exact: true }).fill('20000');
    
    await expect(customer.getByRole('heading', { name: 'Kopi Susu QA', exact: true })).toHaveCount(0);
    await customer.getByLabel('Anggaran per item', { exact: true }).fill('');
    
    await customer.getByRole('button', { name: 'Lihat pilihan', exact: true }).click();
    await expect(customer.getByRole('dialog')).toContainText('Rp');
    await customer.getByRole('dialog').getByRole('button', { name: 'Tambah ke pesanan', exact: true }).click();
    await expect(customer.getByRole('dialog')).toHaveCount(0);
    await customer.getByLabel('Nama pemesan', { exact: true }).fill('Nadia QR QA');
    await customer.getByLabel('Catatan (opsional)', { exact: true }).fill('Contoh pemesanan pelanggan');
    const submission = customer.waitForResponse(response => response.url().endsWith('/orders') && response.request().method() === 'POST');
    await customer.getByRole('button', { name: 'Kirim pesanan ke kasir', exact: true }).click();
    const submittedResponse = await submission;
    expect(submittedResponse.status()).toBe(201);
    const submitted = await submittedResponse.json();
    const statusPage = await guest.newPage();
    statusPage.on('pageerror', error => failures.push(error.message));
    await statusPage.goto(submitted.tracking_url);
    await expect(statusPage.getByText('Menunggu konfirmasi', { exact: true })).toBeVisible();
    await statusPage.screenshot({ path: path.join(output, 'customer-order-pending.png'), animations: 'disabled' });
    await page.goto(base + '/customer-orders');
    await page.getByRole('button', { name: 'Lihat permintaan', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Terima pesanan', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Diterima kasir');
    await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    await page.goto(base + '/orders');
    await page.getByRole('button', { name: 'Lihat pesanan', exact: true }).first().click();
    await page.getByRole('button', { name: 'Terima pembayaran', exact: true }).click();
    await page.getByRole('dialog').getByLabel('Uang diterima', { exact: true }).fill('30000');
    await page.getByRole('button', { name: 'Simpan pembayaran', exact: true }).click();
    await expect(page.getByRole('dialog')).toContainText('Lunas');
    await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await statusPage.setViewportSize({ width, height: 1000 });
        await statusPage.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await statusPage.reload();
        await expect(statusPage.getByText('Diterima kasir', { exact: true })).toBeVisible();
        await expect(statusPage.getByText('Lunas', { exact: true })).toBeVisible();
        expect(await statusPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
        await statusPage.screenshot({ path: path.join(output, 'customer-status-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
    }
    await page.goto(base + '/customer-menu');
    await page.getByRole('button', { name: 'Cabut tautan', exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'Cabut tautan', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await customer.reload();
    await expect(customer.getByRole('alert').filter({ hasText: 'Menu tidak tersedia' })).toBeVisible();
    await statusPage.reload();
    await expect(statusPage.getByText('Lunas', { exact: true })).toBeVisible();
    await guest.close();

    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.evaluate(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        for (const slug of ['shifts', 'cashflow', 'pos', 'orders', 'discounts', 'vouchers', 'dashboard', 'reports', 'customer-menu', 'customer-orders']) {
            await page.goto(base + '/' + slug);
            await expect(page.getByRole('heading', { name: { shifts: 'Shift kasir', cashflow: 'Cashflow harian', pos: 'Kasir', orders: 'Pesanan', discounts: 'Diskon', vouchers: 'Voucher', dashboard: 'Dasbor cabang', reports: 'Laporan penjualan', 'customer-menu': 'Menu pelanggan', 'customer-orders': 'Pesanan pelanggan' }[slug], exact: true })).toBeVisible();
            if (slug === 'customer-orders') {
                await page.locator('.v-select').filter({ hasText: 'Status permintaan' }).click();
                await page.getByRole('option', { name: 'Diterima', exact: true }).click();
                await expect(page.locator('.v-table tbody tr').filter({ hasText: 'Nadia QR QA' })).toHaveCount(1);
            }
            await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            await expect(page.locator('.v-application')).toHaveClass(new RegExp('v-theme--' + theme));
            await expect(page.locator('.materialize-navbar').getByLabel('Cabang aktif', { exact: true })).toBeVisible();
            await expect(page.getByLabel('Cari fitur', { exact: true })).toHaveCount(0);
            if (width === 1440) {
                const centered = await page.locator('.nav-brand').evaluate(element => {
                    const parent = element.getBoundingClientRect();
                    const logo = element.querySelector('.app-brand-link').getBoundingClientRect();
                    return Math.abs(logo.x + logo.width / 2 - parent.x - parent.width / 2) < 2 && logo.width >= 116 && logo.width <= 124;
                });
                expect(centered).toBeTruthy();
                expect(await page.locator('.sidebar-menu').evaluate(element => parseFloat(getComputedStyle(element).paddingBottom))).toBeGreaterThanOrEqual(64);
            }
            if (width < 960 && slug !== 'pos') {
                await expect(page.getByRole('table')).not.toBeVisible();
                await page.locator('.v-expansion-panel-title').first().click();
            }
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBeTruthy();
            await page.evaluate(() => window.scrollTo(0, 0));
            await page.screenshot({ path: path.join(output, slug + '-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
    }
    expect(failures).toEqual([]);
    await page.setViewportSize({ width: 390, height: 1000 });
    await page.goto(base + '/dashboard');
    await page.getByRole('button', { name: 'Buka navigasi', exact: true }).click();
    await expect(page.getByRole('region', { name: 'KATALOG & STOK', exact: true })).toBeVisible();
    await page.screenshot({ path: path.join(output, 'sidebar-mobile-top.png'), animations: 'disabled' });
    await page.locator('.v-navigation-drawer__content').evaluate(element => element.scrollTop = element.scrollHeight);
    await page.screenshot({ path: path.join(output, 'sidebar-mobile-bottom.png'), animations: 'disabled' });
    console.log('API nyata lulus: operasional, pesanan QR, penerimaan kasir, pembayaran, pelacakan status tamu, pencabutan, serta 72 tampilan responsif.');
} catch (failure) {
    await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true, animations: 'disabled' });
    console.error('Kesalahan UI:', failures);
    throw failure;
} finally {
    await browser.close();
    // Remove only this run's synthetic tenant and user, after verifying ownership.
    const cleanup = spawnSync('C:/Users/akbar/.config/herd/bin/php84/php.exe', ['-r', `
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
        Illuminate\\Support\\Facades\\DB::transaction(function () {
            $email = getenv('KASIRAJA_CASH_QA_EMAIL');
            if (!preg_match('/^cash-qa-[a-f0-9-]{36}@example\\.test$/D', $email)) throw new RuntimeException('Invalid QA identity');
            $user = Illuminate\\Support\\Facades\\DB::table('users')->where('email', $email)->first();
            if (!$user) return;
            if ($user->name !== getenv('KASIRAJA_CASH_QA_NAME')) throw new RuntimeException('QA owner mismatch');
            $tenants = Illuminate\\Support\\Facades\\DB::table('tenants')->where('owner_id', $user->id)->pluck('id');
            $merchants = Illuminate\\Support\\Facades\\DB::table('merchants')->whereIn('tenant_id', $tenants)->pluck('id');
            if (Illuminate\\Support\\Facades\\DB::table('merchant_memberships')->whereIn('merchant_id', $merchants)->where('user_id', '<>', $user->id)->exists()) throw new RuntimeException('Shared QA tenant');
            foreach (Illuminate\\Support\\Facades\\DB::table('cashflow_entries')->whereIn('merchant_id', $merchants)->orderByDesc('id')->pluck('id') as $id) {
                Illuminate\\Support\\Facades\\DB::table('cashflow_entries')->where('id', $id)->delete();
            }
            Illuminate\\Support\\Facades\\DB::table('customer_order_requests')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sales_orders')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('public_menu_links')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('dining_tables')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sales_promotions')->whereIn('merchant_id', $merchants)->delete();
            $inventory = Illuminate\\Support\\Facades\\DB::table('inventory_items')->whereIn('merchant_id', $merchants)->pluck('id');
            Illuminate\\Support\\Facades\\DB::table('inventory_movements')->whereIn('inventory_item_id', $inventory)->delete();
            Illuminate\\Support\\Facades\\DB::table('recipe_components')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('product_stock_items')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('inventory_items')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('products')->whereIn('tenant_id', $tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('product_categories')->whereIn('tenant_id', $tenants)->delete();
            foreach (Illuminate\\Support\\Facades\\DB::table('cashier_shifts')->whereIn('merchant_id', $merchants)->orderBy('id')->pluck('id') as $id) {
                Illuminate\\Support\\Facades\\DB::table('cashier_shifts')->where('id', $id)->delete();
            }
            Illuminate\\Support\\Facades\\DB::table('model_has_permissions')->where('model_type', App\\Models\\User::class)->where('model_id', $user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('model_has_roles')->where('model_type', App\\Models\\User::class)->where('model_id', $user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('roles')->whereIn('merchant_id', $merchants)->delete();
            Illuminate\\Support\\Facades\\DB::table('users')->where('id', $user->id)->update(['assigned_merchant_id' => null]);
            Illuminate\\Support\\Facades\\DB::table('tenants')->whereIn('id', $tenants)->delete();
            Illuminate\\Support\\Facades\\DB::table('sessions')->where('user_id', $user->id)->delete();
            Illuminate\\Support\\Facades\\DB::table('users')->where('id', $user->id)->delete();
        });
    `], { cwd: process.cwd(), env: { ...process.env, KASIRAJA_CASH_QA_EMAIL: email, KASIRAJA_CASH_QA_NAME: owner }, encoding: 'utf8' });
    if (cleanup.status !== 0) throw new Error('Pembersihan fixture QA gagal. ' + cleanup.stderr + cleanup.stdout);
}
