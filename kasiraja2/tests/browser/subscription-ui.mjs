import {chromium,expect} from '@playwright/test'
const browser=await chromium.launch({channel:'chrome'})
try {
for(const width of [390,768,1440]) for(const theme of ['light','dark']) {
 const p=await browser.newPage({viewport:{width,height:960}}),errors=[]
 p.on('pageerror',e=>errors.push(e.message))
 await p.addInitScript(theme=>localStorage.setItem('kasiraja.theme',theme),theme)
 await p.route('**/api/**',async route=>{
 const path=new URL(route.request().url()).pathname,key=path.split('/').pop(),empty={data:[],current_page:1,last_page:1,total:0}
 const json=({session:{id:1,is_platform_admin:true,name:'Admin Fixture'},'merchant-context':{merchants:[],permissions:[],is_platform_admin:true},plans:[{id:1,name:'Pro',price_minor:14900000,billing_days:30,period_unit:'month',merchant_limit:1,user_limit:5,product_limit:100,trial_days:14,features:'[]'}],tenants:{...empty,data:[{id:1,name:'Toko Uji',owner_name:'Admin',email:'admin@example.test',status:'trial',subscription_plan_id:1,plan_name:'Pro'}]},preview:{ends_at:'2027-02-28 00:00:00',total_minor:14900000,period_unit:'month'}})[key]??{}
 await route.fulfill({json})
 })
 await p.goto('http://kasiraja2.test/login');await p.waitForSelector('input[name=email]')
 await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push('/platform/plans'))
 await p.getByRole('button',{name:'Tambah paket',exact:true}).click()
 await expect(p.getByRole('dialog').getByLabel('Durasi per periode')).toHaveValue('1 bulan kalender')
 await p.getByRole('dialog').getByRole('button',{name:'Tutup dialog'}).click()
 await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push('/platform/tenants'))
 if(width<960)await p.locator('.v-expansion-panel-title').click()
 await p.getByRole('button',{name:'Aktivasi / perpanjang',exact:true}).filter({visible:true}).click()
 const dialog=p.getByRole('dialog')
 await expect(dialog.getByLabel('Tanggal mulai')).toHaveAttribute('type','date')
 await dialog.getByLabel('Tanggal mulai').fill('2027-01-31')
 await expect(dialog.getByText(/Berlaku sampai/)).toContainText('2027')
 await expect(dialog.getByText(/1 bulan \/ periode/)).toBeVisible()
 expect(await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth)).toBeLessThanOrEqual(1)
 await p.waitForTimeout(400)
 await p.screenshot({path:`docs/screenshots/rejify/payment-${width}-${theme}.png`})
 const submit=dialog.getByRole('button',{name:'Aktifkan langganan',exact:true})
 await submit.scrollIntoViewIfNeeded()
 await expect(submit).toBeVisible()
 await p.screenshot({path:`docs/screenshots/rejify/payment-footer-${width}-${theme}.png`})
 await dialog.getByRole('button',{name:'Tutup dialog'}).click()
 expect(errors).toEqual([]);await p.close()
}
console.log('PASS monthly plan and activation dialogs, date picker and server preview; 390/768/1440 light/dark')
} finally {await browser.close()}
