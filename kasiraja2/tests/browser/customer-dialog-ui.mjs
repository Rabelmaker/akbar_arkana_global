import {chromium,expect} from '@playwright/test'
const b=await chromium.launch({channel:'chrome'})
try{for(const theme of ['light','dark'])for(const width of [390,768,1440]){
 const p=await b.newPage({viewport:{width,height:960}});await p.addInitScript(t=>{localStorage.setItem('kasiraja.theme',t);sessionStorage.setItem('kasiraja.skip-store-setup','1')},theme)
 await p.route('**/api/**',r=>{const u=r.request().url();const empty={data:[],current_page:1,last_page:1};return r.fulfill({json:u.includes('merchant-context')?{active_merchant_id:1,merchants:[{id:1,name:'Toko Fixture',timezone:'Asia/Jakarta'}],permissions:['customers.view','customers.create','customers.update','customers.delete','customers.restore','loyalty.view'],owns_active_tenant:false}:u.includes('/operations/1/customers')?{...empty,data:[{id:1,name:'Pelanggan Contoh Nama Panjang',phone:'0812345678',email:'customer@example.test',loyalty_balance:4}]}:u.endsWith('/session')?{id:1,name:'Admin Fixture'}:empty})})
 await p.goto('http://kasiraja2.test/login');await p.waitForSelector('input[name=email]');await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push('/customers'))
 if(width<960)await p.locator('.v-expansion-panel-title').first().click()
 const edit=p.getByRole('button',{name:'Ubah',exact:true}).filter({visible:true}).first();await expect(edit).toBeVisible();await edit.click()
 await expect(p.getByRole('dialog').getByLabel('Nama',{exact:true})).toBeVisible();await expect(p.locator('.modern-dialog')).toBeVisible()
 await p.screenshot({animations:'disabled',path:`docs/screenshots/rejify/customer-editor-${width}-${theme}.png`})
 expect(await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth)).toBeLessThanOrEqual(1)
 await p.close()
}console.log('PASS customer icon actions and modern editor 390/768/1440 both themes')}finally{await b.close()}
