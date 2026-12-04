import { chromium, expect } from '@playwright/test';
import { mkdir, readFile, unlink, writeFile } from 'node:fs/promises';
import path from 'node:path';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const vite = process.env.KASIRAJA_VITE_URL ?? 'http://127.0.0.1:5187';
const template = process.env.KASIRAJA_MATERIALIZE_PATH ?? 'D:/template/themeforest-materialize-material-design-admin-template-v13.2.0/materialize-material-design-admin-template-13.2.0/vue-laravel-version/typescript-version/full-version';
const output = path.resolve('docs/screenshots/materialize');
const reference = path.resolve('.cache/materialize-design-reference');
await Promise.all([mkdir(output, { recursive: true }), mkdir(reference, { recursive: true })]);

// Render the original full-version demo components for the visual comparison.
// The explicit ref import replaces the template's auto-import Vite plugin.
for (const [file, source] of Object.entries({
    'ReferenceForm.vue': 'views/demos/forms/form-layout/DemoFormLayoutVerticalForm.vue',
    'ReferenceTable.vue': 'views/demos/forms/tables/simple-table/DemoSimpleTableBasic.vue',
    'ReferenceDialog.vue': 'views/demos/components/dialog/DemoDialogForm.vue',
})) {
    const original = await readFile(path.join(template, 'resources/ts', source), 'utf8');
    await writeFile(path.join(reference, file), original.replace(/(<script[^>]*>)/, "$1\nimport { ref } from 'vue'"));
}
await writeFile(path.join(reference, 'index.html'), '<html><head><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/materialize/fonts/remixicon/remixicon.css"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap"></head><body><div id="app"></div><script type="module" src="./main.ts"></script></body></html>');
await writeFile(path.join(reference, 'Reference.vue'), `<script setup lang="ts">
import ReferenceForm from './ReferenceForm.vue';
import ReferenceTable from './ReferenceTable.vue';
import ReferenceDialog from './ReferenceDialog.vue';
</script>
<template><VApp class="materialize-app"><VMain><div class="materialize-page">
<h1 class="text-h5 mb-6">Materialize full version · komponen sumber</h1>
<VRow><VCol cols="12" md="5"><VCard title="Vertical form"><VCardText><ReferenceForm /></VCardText></VCard></VCol>
<VCol cols="12" md="7"><VCard title="Basic table"><ReferenceTable /></VCard><div class="mt-6"><ReferenceDialog /></div></VCol></VRow>
</div></VMain></VApp></template>`);
await writeFile(path.join(reference, 'main.ts'), `import {createApp} from 'vue';
import Reference from './Reference.vue';
import {materialize} from '/resources/js/kasiraja/materialize/plugin.ts';
import DialogCloseBtn from '/resources/js/kasiraja/materialize/DialogCloseBtn.vue';
import '/resources/scss/materialize-vue.scss';
materialize.theme.global.name.value = new URLSearchParams(location.search).get('theme') ?? 'light';
createApp(Reference).component('DialogCloseBtn',DialogCloseBtn).use(materialize).mount('#app');`);

const product = {
    id: 1, name: 'Kopi Susu Uji', sku: 'KOPI-UJI', barcode: null, description: 'Produk sintetis',
    selling_price: '25000', cost_price: '10000', type: 'recipe', is_active: true,
    category_id: 1, category_name: 'Minuman', subcategory_id: 2, subcategory_name: 'Kopi',
    classification_archived: false, branch_selling_price: null, branch_is_available: true,
    effective_selling_price: '25000', effective_available: true, photo_url: null, thumbnail_url: null,
};
const categories = [
    { id: 1, parent_id: null, name: 'Minuman', name_en: 'Beverages', code: 'MIN', sort_order: 0, archived_at: null },
    { id: 2, parent_id: 1, name: 'Kopi', name_en: 'Coffee', code: 'KOP', sort_order: 1, archived_at: null },
];
const group = { id: 1, name: 'Topping', min_selections: 0, max_selections: 2, is_active: true, options: [{ id: 1, name: 'Espresso', price_delta: '5000', is_active: true }] };
const resources = {
    tables: [{ id: 1, name: 'Meja 01', capacity: 4, archived_at: null }],
    ingredients: [{ id: 1, name: 'Biji kopi', unit: 'g', stock_units: 12500000, archived_at: null }],
    packaging: [{ id: 2, name: 'Gelas 250 ml', unit: 'pcs', stock_units: 2400000, archived_at: null }],
    customers: [{ id: 1, name: 'Pelanggan Uji', phone: '080000000000', email: 'pelanggan@example.test', archived_at: null }],
    recipes: [{ id: 1, product_id: 1, product_name: product.name, inventory_item_id: 1, inventory_name: 'Biji kopi', quantity: '18.0000', archived_at: null }],
};
const permissions = ['catalog.manage', 'merchant.settings.manage', 'products.categories.manage', 'roles.manage', 'staff.manage', 'pos.use'];
const pagination = data => ({ data, current_page: 1, last_page: 1 });

async function fixtures(page) {
    let active = 1;
    await page.route('**/api/v1/**', async route => {
        const request = route.request();
        const url = new URL(request.url());
        const pathname = url.pathname;
        let json;
        if (pathname.endsWith('/merchant-context')) {
            if (request.method() === 'PUT') active = request.postDataJSON().merchant_id;
            json = { merchants: [{ id: 1, name: 'Demo Cabang' }, { id: 2, name: 'Demo Pusat' }], active_merchant_id: active, permissions, owns_active_tenant: true };
        } else if (pathname.includes('/insights/')) {
            const today = { date: '2026-12-01', paid_count: 2, orders_count: 3, pending_count: 1,
                subtotal_minor: 6000000, discount_minor: 100000, sales_minor: 5900000, refund_minor: 0,
                net_sales_minor: 5900000, income_minor: 5900000, expense_minor: 500000, net_cashflow_minor: 5400000 };
            json = { start: today.date, end: today.date, timezone: 'Asia/Jakarta', daily: [today], totals: today,
                today, active_shifts: 1, empty_stock_count: 0, empty_stock: [], recent_orders: [],
                methods: Object.fromEntries(['cash', 'transfer', 'qris_static'].map(method => [method, { sales_minor: 0, refund_minor: 0, income_minor: 0, expense_minor: 0 }])) };
        } else if (pathname.includes('/pos/') && pathname.endsWith('/catalog')) {
            json = { products: pagination([{ id: 1, name: product.name, sku: 'KOP-01', category_name: 'Minuman', subcategory_name: null,
                price_minor: 2500000, thumbnail_url: null, variants: [], groups: [] }]), categories: [{ id: 1, name: 'Minuman', parent_name: null }], current_shift: { id: 1, name: 'Pagi sintetis' }, can_checkout: true };
        } else if (pathname.endsWith('/recipe-options')) {
            json = { products: [{ id: 1, name: product.name }], inventory: [{ id: 1, name: 'Biji kopi', unit: 'g' }] };
        } else if (pathname.includes('/operations/')) {
            const resource = pathname.split('/')[5];
            if (pathname.endsWith('/movements')) json = pagination([{ id: 1, delta_units: 12500000, balance_units: 12500000, unit: 'g', note: 'Saldo awal sintetis', created_at: '2026-12-01 08:00:00' }]);
            else json = pagination(resources[resource] ?? []);
        } else if (pathname.endsWith('/categories')) json = { categories, can_manage: true };
        else if (/\/products\/1$/.test(pathname)) json = product;
        else if (pathname.endsWith('/products')) json = { products: [product], last_page: 1, quota: { enabled: true, used: 1, limit: 100 } };
        else if (pathname.endsWith('/variants')) json = { variants: [{ id: 1, name: 'Reguler', sku: 'REG-UJI', barcode: null, selling_price: null, cost_price: null, effective_selling_price: '25000', is_active: true, effective_active: true }] };
        else if (pathname.endsWith('/photos')) json = { photo_url: null, photos: [], limit: 5 };
        else if (/products\/1\/addon-groups/.test(pathname)) json = { group_ids: [1] };
        else if (pathname.endsWith('/addon-groups')) json = { groups: [group] };
        else if (pathname.endsWith('/tenant-merchants')) json = { merchants: [{ id: 1, name: 'Demo Cabang', timezone: 'Asia/Jakarta' }, { id: 2, name: 'Demo Pusat', timezone: 'Asia/Jakarta' }], quota: { plan: 'Starter', enabled: true, limit: 3, used: 2 } };
        else if (pathname.endsWith('/merchant-roles')) json = { roles: [{ id: 1, name: 'Admin', permissions, editable: false }, { id: 2, name: 'Kasir', permissions: ['pos.use'], editable: true }], permissions };
        else if (pathname.endsWith('/merchant-profile')) json = { id: active, name: 'Demo Cabang', timezone: 'Asia/Jakarta', address: 'Jalan Contoh 1', province: '', city: '', district: '', postal_code: '', phone: '', whatsapp: '', email: '', website: '' };
        else if (pathname.endsWith('/merchant-invitations')) json = { roles: [{ id: 2, name: 'staff' }], quota: { plan: 'Starter', enabled: true, status: 'trial', limit: 10, used: 2 } };
        else if (pathname.endsWith('/merchant-members')) json = { members: [{ id: 1, name: 'Pengguna Uji', email: 'staff@example.test', roles: [{ id: 2, name: 'staff' }], editable: true }] };
        else if (pathname.endsWith('/session')) json = { id: 1, name: 'Admin Uji', email: 'admin@example.test' };
        else return route.fulfill({ status: 404, json: { message: 'Fixture tidak tersedia' } });
        await route.fulfill({ json });
    });
}

const browser = await chromium.launch({ channel: process.env.KASIRAJA_BROWSER_CHANNEL ?? 'chrome' });
const browserErrors = [];
try {
    for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
        await page.route('**/materialize/fonts/remixicon/**', async route => {
            const name = path.basename(new URL(route.request().url()).pathname);
            const body = await readFile(path.resolve('public/materialize/fonts/remixicon', name));
            await route.fulfill({ body, contentType: name.endsWith('.css') ? 'text/css' : 'application/octet-stream' });
        });
        await page.goto(vite + '/.cache/materialize-design-reference/index.html?theme=' + theme);
        await expect(page.getByRole('heading', { name: 'Materialize full version · komponen sumber' })).toBeVisible();
        await page.screenshot({ path: path.join(output, 'reference-' + theme + '.png'), fullPage: true });
        await page.getByRole('button', { name: 'Open Dialog' }).click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await page.waitForTimeout(400);
        await page.screenshot({ path: path.join(output, 'reference-dialog-' + theme + '.png'), animations: 'disabled' });
        await page.close();
    }

    if (!process.env.KASIRAJA_REFERENCE_ONLY) {
    for (const theme of ['light', 'dark']) for (const width of [390, 768, 1440]) {
        const page = await browser.newPage({ viewport: { width, height: 1000 } });
        page.on('pageerror', error => browserErrors.push(error.message));
        await page.addInitScript(theme => localStorage.setItem('kasiraja.theme', theme), theme);
        await fixtures(page);
        await page.goto(base + '/tables');
        await expect(page.getByRole('heading', { name: 'Manajemen meja' })).toBeVisible();
        await expect(page.locator('.v-application')).toHaveClass(new RegExp('v-theme--' + theme));

        if (!process.env.KASIRAJA_ACCOUNTS_ONLY) {
        for (const [name, slug] of [
            ['Kelola merchant', 'merchants'], ['Dasbor', 'dashboard'], ['Kasir', 'pos'],
            ['Manajemen meja', 'tables'], ['Bahan baku', 'ingredients'], ['Kemasan', 'packaging'],
            ['Resep', 'recipes'], ['Pelanggan', 'customers'], ['Kategori', 'categories'],
            ['Subkategori', 'subcategories'], ['Add-on', 'add-ons'], ['Produk', 'products'],
            ['Undang staf', 'staff'], ['Peran dan izin', 'roles'], ['Pengaturan merchant', 'merchant/settings'],
        ]) {
            if (width < 1280) await page.getByRole('button', { name: 'Buka navigasi' }).click();
            const navigationLink = page.getByRole('link', { name, exact: true });
            try {
                await navigationLink.click({ timeout: 5000 });
            } catch (error) {
                await page.screenshot({ path: path.join(output, 'navigation-failure.png') });
                console.log(await page.locator('body').innerText());
                console.log(await page.locator('.v-navigation-drawer').ariaSnapshot());
                throw error;
            }
            await expect(page).toHaveURL(base + '/' + slug);
            await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            await page.waitForTimeout(250);
            if (slug === 'dashboard') await page.waitForTimeout(1000);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), slug + ' overflows').toBeTruthy();
            await page.screenshot({ path: path.join(output, slug.replace('/', '-') + '-' + theme + '-' + width + '.png'), fullPage: true });

            if (['tables', 'ingredients', 'recipes', 'customers', 'packaging', 'categories', 'subcategories', 'add-ons'].includes(slug)) {
                if (width < 960) {
                    await expect(page.getByRole('table')).toHaveCount(0);
                    const accordion = page.locator('.v-expansion-panel-title').first();
                    if (await accordion.getAttribute('aria-expanded') !== 'true') await accordion.click();
                }
                await page.getByRole('button', { name: 'Ubah', exact: true }).first().click();
                await expect(page.getByRole('dialog')).toBeVisible();
                await page.waitForTimeout(400);
                await page.screenshot({ path: path.join(output, slug + '-dialog-' + theme + '-' + width + '.png'), animations: 'disabled' });
                const dialogBox = await page.getByRole('dialog').boundingBox();
                expect(dialogBox.x).toBeGreaterThanOrEqual(0);
                expect(dialogBox.x + dialogBox.width).toBeLessThanOrEqual(width + 1);
                await page.getByRole('button', { name: 'Tutup dialog', exact: true }).click();
                await expect(page.getByRole('dialog')).toHaveCount(0);
                await expect(page.locator('.v-dialog .v-overlay__scrim')).toHaveCount(0);
            }
        }
        }
        await page.getByRole('button', { name: 'Akun', exact: true }).click();
        await page.getByRole('link', { name: 'Profil saya', exact: true }).click();
        for (const [name, tab] of [['Profil', 'profile'], ['Keamanan', 'security'], ['Tampilan', 'appearance']]) {
            await page.getByRole('link', { name, exact: true }).click();
            await expect(page).toHaveURL(base + '/settings/' + tab);
            await expect(page.locator('.v-progress-linear:visible')).toHaveCount(0);
            await page.waitForTimeout(400);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'account ' + tab + ' overflows').toBeTruthy();
            await page.screenshot({ path: path.join(output, 'account-' + tab + '-' + theme + '-' + width + '.png'), fullPage: true, animations: 'disabled' });
        }
        for (const [slug, title] of [['login', 'Masuk ke KasirAja'], ['register', 'Buat akun KasirAja'], ['forgot-password', 'Lupa kata sandi?']]) {
            await page.goto(base + '/' + slug);
            await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible();
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), slug + ' overflows').toBeTruthy();
            if (width >= 960) {
                await expect.poll(() => page.locator('.auth-illustration:visible').evaluate(image => image.complete && image.naturalWidth > 0)).toBeTruthy();
            }
            await page.screenshot({ path: path.join(output, slug + '-' + theme + '-' + width + '.png'), fullPage: true });
        }
        await page.close();
        console.log('Tampilan', theme, width, 'lulus');
    }

    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    await fixtures(page);
    await page.goto(base + '/products/new');
    await expect(page.getByLabel('Nama produk', { exact: true })).toBeVisible();
    await page.screenshot({ path: path.join(output, 'product-editor-light.png'), fullPage: true });
    await page.goto(base + '/products/1/edit');
    await expect(page.getByLabel('Nama produk', { exact: true })).toHaveValue(product.name);
    await page.getByRole('button', { name: 'Tambah varian' }).click();
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.waitForTimeout(400);
    await page.screenshot({ path: path.join(output, 'product-variant-dialog-light.png'), animations: 'disabled' });
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await page.close();
    expect(browserErrors).toEqual([]);
    console.log('Referensi sumber, dialog, accordion, dan editor produk lulus.');
    }
} finally {
    await browser.close();
    await Promise.all(['ReferenceForm.vue', 'ReferenceTable.vue', 'ReferenceDialog.vue', 'Reference.vue', 'index.html', 'main.ts']
        .map(file => unlink(path.join(reference, file))));
}
