import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';

const base = process.env.KASIRAJA_TEST_URL ?? 'http://kasiraja2.test';
const qaEmail = process.env.KASIRAJA_GALLERY_QA_EMAIL;
const password = process.env.KASIRAJA_ADMIN_PASSWORD;
const photo = process.env.KASIRAJA_QA_PRODUCT_PHOTO;
if (!password || !photo) throw new Error('Missing QA password or image fixture path');
const output = process.env.KASIRAJA_QA_OUTPUT ?? 'storage/app/visual-qa';
await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.KASIRAJA_BROWSER_PATH });
try {
    const desktop = await browser.newContext({ viewport: { width: 1440, height: 1000 }, colorScheme: 'light' });
    const page = await desktop.newPage();
    if (qaEmail) {
        await page.goto(base + '/register', { waitUntil: 'domcontentloaded' });
        await page.getByLabel('Nama', { exact: true }).fill('Gallery QA');
        await page.getByLabel('Email', { exact: true }).fill(qaEmail);
        await page.getByLabel('Kata sandi', { exact: true }).fill(password);
        await page.getByLabel('Konfirmasi kata sandi', { exact: true }).fill(password);
        await page.getByRole('button', { name: 'Buat akun KasirAja' }).click();
        await page.getByLabel('Nama bisnis').fill('Gallery QA ' + qaEmail);
        await page.getByLabel('Nama merchant').fill('Cabang QA');
        await page.getByRole('button', { name: 'Buat merchant' }).click();
    } else {
        await page.goto(base + '/login', { waitUntil: 'domcontentloaded' });
        await page.getByLabel('Email', { exact: true }).fill('admin@kasiraja.test');
        await page.getByLabel('Kata sandi', { exact: true }).fill(password);
        await page.getByRole('button', { name: 'Masuk ke KasirAja' }).click();
    }
    await expect(page).toHaveURL(base + '/dashboard');
    
    const merchant = await page.getByLabel('Merchant aktif').inputValue();
    const csrf = await page.locator('meta[name=csrf-token]').getAttribute('content');
    const post = async (path, data) => {
        const response = await page.request.post(base + '/api/v1/catalog/' + merchant + '/' + path, {
            headers: { Origin: base, Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, data,
        });
        expect(response.status(), await response.text()).toBe(201);
        return response.json();
    };
    const category = await post('categories', { name: 'Peralatan', parent_id: null, sort_order: 0, archived: false });
    const product = await post('products', { name: 'Peralatan Demo', sku: 'FOTO-001', category_id: category.id, selling_price: '98000.50', type: 'retail', is_active: true });
    await page.goto(base + '/products/' + product.id + '/edit', { waitUntil: 'domcontentloaded' });
    const section = page.getByRole('region', { name: 'Foto produk' });
    const image = section.getByRole('img', { name: 'Foto Peralatan Demo' });
    await section.locator('input[type=file]').setInputFiles(photo);
    await expect(image).toHaveAttribute('src', /^blob:/);
    await section.getByRole('button', { name: 'Simpan foto' }).click();
    await expect(section.getByRole('status')).toContainText('Foto produk tersimpan.');
    await expect(image).toHaveAttribute('src', /^\/catalog-media\//);
    const first = await image.getAttribute('src');
    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(image).toHaveAttribute('src', first);
    await section.locator('input[type=file]').setInputFiles(photo);
    await section.getByRole('button', { name: 'Ganti foto utama' }).click();
    await expect(image).not.toHaveAttribute('src', first);
    await expect(section.getByRole('status')).toContainText('Foto produk tersimpan.');
    expect((await page.request.get(base + first)).status()).toBe(404);
    const formerPrimary = await image.getAttribute('src');
    await section.locator('input[type=file]').setInputFiles(photo);
    await section.getByRole('button', { name: 'Tambahkan ke galeri' }).click();
    await expect(section.getByRole('status')).toContainText('Foto produk tersimpan.');
    await expect(section.getByRole('listitem')).toHaveCount(2);
    await expect(image).toHaveAttribute('src', formerPrimary);
    await section.getByRole('button', { name: 'Jadikan utama' }).click();
    await expect(section.getByRole('status')).toContainText('Foto utama diperbarui.');
    await expect(image).not.toHaveAttribute('src', formerPrimary);
    await section.screenshot({ path: output + '/product-photo-gallery-desktop.png' });

    const verifyList = async (target, file) => {
        await target.goto(base + '/products', { waitUntil: 'domcontentloaded' });
        const row = target.getByRole('row').filter({ hasText: 'Peralatan Demo' });
        await expect(row).toBeVisible();
        await expect(row.locator('.catalog-product-price')).toContainText('98.000,50');
        const thumb = row.locator('.catalog-product-thumb img');
        await expect.poll(() => thumb.evaluate((element) => element.naturalWidth)).toBeGreaterThan(0);
        await expect(row.getByRole('link', { name: 'Ubah' })).toBeVisible();
        expect(await target.locator('.table-responsive').evaluate((element) => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
        expect(await target.locator('html').evaluate((element) => element.scrollWidth)).toBeLessThanOrEqual(target.viewportSize().width);
        if (file.includes('mobile')) await expect(target.locator('.catalog-products thead th').first()).toHaveCSS('background-color', 'rgb(37, 37, 37)');
        await target.screenshot({ path: output + '/' + file });
    };
    await verifyList(page, 'product-list-photo-desktop-light.png');
    const mobile = await browser.newContext({ viewport: { width: 390, height: 844 }, colorScheme: 'dark', storageState: await desktop.storageState() });
    await verifyList(await mobile.newPage(), 'product-list-photo-mobile-dark.png');

    await page.goto(base + '/products/' + product.id + '/edit', { waitUntil: 'domcontentloaded' });
    await section.getByRole('button', { name: 'Hapus foto' }).click();
    await expect(section.getByRole('status')).toContainText('Foto produk dihapus.');
    await expect(image).toHaveAttribute('src', formerPrimary);
    await expect(section.getByRole('listitem')).toHaveCount(1);
    await section.getByRole('button', { name: 'Hapus foto', exact: true }).click();
    await expect(image).toHaveCount(0);
    await page.goto(base + '/products', { waitUntil: 'domcontentloaded' });
    await expect(page.getByRole('row').filter({ hasText: 'Peralatan Demo' }).locator('.catalog-product-thumb i')).toBeVisible();
    console.log('Unggah, tambah galeri, pilih utama, hapus, dan thumbnail desktop/mobile lulus.');
} finally {
    await browser.close();
}



