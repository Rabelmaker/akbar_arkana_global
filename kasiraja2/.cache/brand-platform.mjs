import {chromium,expect} from '@playwright/test'
const browser=await chromium.launch({channel:'chrome'}),page=await browser.newPage({viewport:{width:1440,height:960}}),base='http://kasiraja2.test'
try{
await page.goto(base+'/login')
await expect(page.locator('.preferences-fields')).toHaveCount(0)
await page.screenshot({path:'.cache/new-login.png'})
    await page.goto(base + '/login'); await page.getByLabel('Email', { exact: true }).fill('demo.platform@kasiraja.test'); await page.getByLabel('Kata sandi', { exact: true }).fill('DemoPlatform2026!'); await page.getByRole('button', { name: 'Masuk ke rejify', exact: true }).click(); 
await page.waitForURL('**/platform**')
for(const theme of ['light','dark']){
await page.evaluate(t=>localStorage.setItem('kasiraja.theme',t),theme)
await page.goto(base+'/platform/security')
await expect(page.getByRole('heading',{name:'Pusat keamanan'})).toBeVisible()
await page.locator('.nav-brand a').click()
await expect(page).toHaveURL(base+'/platform/overview')
await expect(page.getByText('Status layanan')).toBeVisible()
await expect(page.getByText('Database',{exact:true})).toBeVisible();await page.screenshot({path:'.cache/platform-'+theme+'.png'})
await page.getByLabel('Ringkas sidebar').click()
await page.locator('.collapsed-brand svg').waitFor()
await page.waitForTimeout(400)
console.log(theme,await page.locator('.collapsed-brand svg g').evaluate(g=>getComputedStyle(g).fill))
await page.locator('.collapsed-brand').click()
await expect(page).toHaveURL(base+'/platform/overview')
await page.getByLabel('Perluas sidebar').click()
}
}finally{await browser.close()}