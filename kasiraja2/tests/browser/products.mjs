import { chromium, expect } from '@playwright/test';
const base = process.env.KASIRAJA_TEST_URL ?? 'http://127.0.0.1:8092';
const password = process.env.KASIRAJA_ADMIN_PASSWORD;
if (!password) throw new Error('Missing QA Admin password');
const browser = await chromium.launch({ executablePath: process.env.KASIRAJA_BROWSER_PATH });
try {
    const page = await browser.newPage();
    await page.goto(base + '/login');
    await page.getByLabel('Email', { exact: true }).fill('admin@kasiraja.test');
    await page.getByLabel('Kata sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: 'Masuk ke KasirAja' }).click();
    await expect(page).toHaveURL(base + '/dashboard');
    const merchant = await page.getByLabel('Merchant aktif').inputValue();
    const create = async (name, parentId = null) => {
        const csrf = await page.locator('meta[name=csrf-token]').getAttribute('content');
        const result = await page.request.post(base + '/api/v1/catalog/' + merchant + '/categories', {
            headers: { Origin: base, Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            data: { name, parent_id: parentId, sort_order: 0, archived: false },
        });
        expect(result.status(), await result.text()).toBe(201);
        return (await result.json()).id;
    };
    const root = await create('Minuman QA');
    await create('Kopi QA', root);
    await create('Makanan QA');

    await page.getByRole('link', { name: 'Produk', exact: true }).click();
    await page.getByRole('link', { name: 'Tambah produk' }).click();
    await page.getByLabel('Nama produk').fill('Kopi Katalog QA');
    await page.getByLabel('SKU', { exact: true }).fill('qa-kopi-01');
    await page.getByLabel('Harga jual', { exact: true }).fill('12500.05');
    await page.getByLabel('Kategori utama').selectOption({ label: 'Minuman QA' });
    await page.getByLabel('Subkategori', { exact: true }).selectOption({ label: 'Kopi QA' });
    await page.getByRole('button', { name: 'Simpan produk' }).click();
    const row = page.getByRole('row').filter({ hasText: 'Kopi Katalog QA' });
    await expect(row).toContainText('Minuman QA / Kopi QA');
    await expect(row).toContainText('QA-KOPI-01');

    await row.getByRole('link', { name: 'Ubah' }).click();
    await expect(page.getByRole('heading', { name: 'Ubah produk' })).toBeVisible();
    await expect(page.getByLabel('Harga jual', { exact: true })).toHaveValue('12500.05');
    await page.getByLabel('Kategori utama').selectOption({ label: 'Makanan QA' });
    await expect(page.getByLabel('Subkategori', { exact: true }).locator('option:checked')).toHaveText('Tanpa subkategori');
    await page.getByRole('button', { name: 'Simpan produk' }).click();
    await expect(row).toContainText('Makanan QA');
    await expect(row).not.toContainText('Kopi QA');
    await page.reload();
    await expect(row).toContainText('Makanan QA');
    await row.getByRole('link', { name: 'Ubah' }).click();
    await page.getByRole('button', { name: 'Tambah varian' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Nama varian').fill('Ukuran besar');
    await dialog.getByLabel('SKU', { exact: true }).fill('qa-kopi-lg');
    await dialog.getByRole('button', { name: 'Simpan varian' }).click();
    const variant = page.getByRole('row').filter({ hasText: 'Ukuran besar' });
    await expect(variant).toContainText('harga produk');
    await expect(variant).toContainText('QA-KOPI-LG');

    await variant.getByRole('button', { name: 'Ubah varian' }).click();
    await dialog.getByLabel('Harga jual varian').fill('20000.50');
    await dialog.getByLabel('Varian aktif').uncheck();
    await dialog.getByRole('button', { name: 'Simpan varian' }).click();
    await expect(variant).toContainText('Nonaktif');
    await expect(variant).not.toContainText('harga produk');
    await page.reload();
    await variant.getByRole('button', { name: 'Ubah varian' }).click();
    await expect(dialog.getByLabel('Harga jual varian')).toHaveValue('20000.50');
    await expect(dialog.getByLabel('Varian aktif')).not.toBeChecked();
    await page.keyboard.press('Escape');
    await page.getByRole('link', { name: 'Add-on', exact: true }).click();
    await page.getByRole('button', { name: 'Tambah grup' }).click();
    await dialog.getByLabel('Nama grup').fill('Topping QA');
    await dialog.getByLabel('Minimum', { exact: true }).fill('1');
    await dialog.getByLabel('Nama opsi').fill('Madu QA');
    await dialog.getByLabel('Harga tambahan').fill('1500.25');
    await dialog.getByRole('button', { name: 'Simpan grup' }).click();
    const group = page.getByRole('row').filter({ hasText: 'Topping QA' });
    await expect(group).toContainText('Aktif');
    await group.getByRole('button', { name: 'Ubah', exact: true }).click();
    await expect(dialog.getByLabel('Harga tambahan')).toHaveValue('1500.25');
    await page.keyboard.press('Escape');

    await page.getByRole('link', { name: 'Produk', exact: true }).click();
    await row.getByRole('link', { name: 'Ubah' }).click();
    await page.getByLabel('Topping QA').check();
    await page.getByRole('button', { name: 'Simpan add-on' }).click();
    await expect(page.getByRole('status')).toContainText('Add-on produk tersimpan.');
    await page.reload();
    await expect(page.getByLabel('Topping QA')).toBeChecked();
    const branchPrice = page.getByLabel('Harga jual cabang', { exact: true });
    const availability = page.getByLabel('Tersedia di cabang ini');
    await branchPrice.fill('17500.75');
    await availability.uncheck();
    await page.getByRole('button', { name: 'Simpan pengaturan cabang' }).click();
    await expect(page.getByRole('status')).toContainText('Pengaturan cabang tersimpan.');
    await page.reload();
    await expect(branchPrice).toHaveValue('17500.75');
    await expect(availability).not.toBeChecked();
    const picker = page.getByLabel('Merchant aktif');
    await picker.selectOption({ label: 'Demo Pusat' });
    await expect(branchPrice).toHaveValue('');
    await expect(availability).toBeChecked();
    console.log('Produk, klasifikasi, varian, add-on, dan harga per cabang lulus.');
} finally {
    await browser.close();
}




