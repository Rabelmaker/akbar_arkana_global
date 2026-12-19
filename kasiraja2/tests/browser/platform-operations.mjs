import {chromium,expect} from '@playwright/test'
const browser=await chromium.launch({channel:'chrome'})
const errors=[]
const scaled=process.argv.includes('--scaled')
const only=process.argv.find(a=>a.startsWith('--only='))?.slice(7).split(',')
const widths=process.argv.includes('--quick')?[1440,390]:scaled?[1536,1152]:[1440,1280,1024,768,390]
try{
for(const theme of ['light','dark']) for(const locale of (process.argv.includes('--quick')?['id']:['id','en'])){
 const p=await browser.newPage({deviceScaleFactor:scaled?1.25:1,viewport:{width:1440,height:960}})
 p.on('pageerror',e=>{if(!errors.length)console.log(e.stack);errors.push(e.message)})
 await p.addInitScript(({theme,locale})=>{localStorage.setItem('kasiraja.theme',theme);localStorage.setItem('kasiraja.locale',locale)},{theme,locale})
 await p.route('**/api/**',async route=>{
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const empty={data:[],current_page:1,last_page:1,total:0}
 const json=({plans:[{id:1,name:'Pro',price_minor:14900000,billing_days:30,period_unit:'month',merchant_limit:1,user_limit:5,product_limit:100,recommended:true}],
 stores:{...empty,data:[{id:1,tenant_id:1,name:'Toko Contoh Nama Panjang untuk Verifikasi Tata Letak',owner:'Admin Contoh',email:'owner@example.test',members:4,timezone:'Asia/Jakarta'}]},profile:{tenant:{id:1,owner_id:1,name:'Toko Contoh',owner:'Admin Contoh',email:'owner@example.test'},stores:[{id:1,name:'Toko Contoh',timezone:'Asia/Jakarta'}],members:{...empty,data:[{id:2,name:'Anggota Contoh',email:'staff@example.test',merchant_id:1}],total:1},roles:[{id:2,name:'staff'}],subscription:{name:'Pro',status:'active',ends_at:'2027-01-31 00:00:00',user_limit:5,product_limit:100},products:12,ai:0,payments:[],activity:[]},
 branches:empty,admins:{branch:{id:1,name:'Fixture'},members:empty,invitations:empty},sandbox:{plans:[]},
 cashflow:{entries:empty,date:'2026-12-16',timezone:'Asia/Jakarta',totals:{income_minor:0,expense_minor:0,net_minor:0}},
 'subscription-report':{daily:[],start:'2026-12-01',end:'2026-12-16',timezone:'Asia/Jakarta',as_of:'2026-12-16T00:00:00Z',current:{active_tenants:0,trial_tenants:0,expired_tenants:0},totals:{amount_minor:0,refund_minor:0,net_minor:0,payments:0,refunds:0,paying_tenants:0}},security:{data:[],total:0},session:{id:1,name:'Admin Fixture',email:'admin@example.test',is_platform_admin:true},
 'merchant-context':{merchants:[],permissions:[],is_platform_admin:true},
 dashboard:{stores:26,tenants:26,active:17,trial:6,expired:3,revenue_minor:345000000,pending:2,failed:1,ai_today:126,monthly:57000000,activity:Array.from({length:8},(_,i)=>({id:i+1,action:'store.example_'+i,created_at:'2026-12-18 09:00:00'})),plans:[{name:'Starter',total:7},{name:'Pro',total:16}],incidents:0},
 analytics:{series:Array.from({length:30},(_,i)=>({day:new Date(Date.UTC(2026,10,17+i)).toISOString().slice(0,10),new:i%6,revenue:500000+i*40000+(i%7)*85000})),mrr:52500000,expiring:Array.from({length:12},(_,i)=>({name:'Toko '+i,ends_at:'2026-12-20 00:00:00'}))},
 accounts:{data:[{id:1,name:'Fixture',email:'one@example.test',shops:[{id:1,name:'Fixture Shop'}]}]},
 health:{database_ms:2,beats:{},queue:'database',free_gb:12},
 notices:{announcements:[],maintenance:null}})[key]??{data:[],last_page:1}
 await route.fulfill({json})
 })
 await p.goto('http://kasiraja2.test/login')
 await p.waitForSelector('input[name=email]')
 await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push('/platform/overview'))
 const menu=p.locator('.sidebar-menu')
 await expect(menu).toBeVisible({timeout:10000})
 for(const width of widths){
 await p.setViewportSize({width,height:scaled?Math.round(width*9/16):960})
 if(width>=1280){
 await p.locator('.nav-brand .v-btn').click()
 await expect(p.locator('.compact-nav')).toBeVisible()
 await p.waitForTimeout(350)
 const rects=await menu.locator('.v-list-item').evaluateAll(es=>es.map(e=>e.getBoundingClientRect().toJSON()))
 expect(rects.length).toBeGreaterThan(15)
 for(const [i,b] of rects.entries()){
 expect(b.height).toBeCloseTo(44,0);expect(b.width).toBeCloseTo(44,0)
 if(i)expect(b.y-rects[i-1].bottom).toBeCloseTo(8,0)
 }
 if(width===1440 && locale==='id')await p.screenshot({path:'docs/screenshots/rejify/platform-rail-'+theme+'.png'})
 await p.keyboard.press('Tab')
 await menu.locator('.v-list-item').first().focus()
 await expect(p.locator('.v-tooltip .v-overlay__content:visible').first()).toBeVisible()
 await p.locator('.materialize-navigation .text-center .v-btn').first().click()
 }
 for(const key of (only??['overview','health','stores','accounts','sessions','reconciliation','security','plans','tenants','history','payments','audit','announcements','maintenance','trial','seo','ai','branches','branches/1/admins','cashflow','reports','referrals','sandbox'])){
 await p.evaluate(path=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push(path),'/platform/'+key)
 await expect(p.locator('.materialize-page h1')).toBeVisible()
 await p.waitForTimeout(160)
 await expect(p.getByRole('button',{name:/^(Perbarui|Refresh)$/})).toHaveCount(0)
 if(key==='overview'){await expect(p.locator('.platform-activity')).toHaveCount(5);await expect(p.locator('a[href="/platform/audit"]')).toHaveCount(2);await expect(p.getByText('Toko 5',{exact:true})).toHaveCount(0);await expect(p.getByText('Toko 0',{exact:true})).toHaveCount(1)}
 if(key==='reports')await expect(p.getByText(/Maksimal 92|Maximum 92/)).toHaveCount(0);
 if(key==='stores'){
 await p.getByRole('button',{name:locale==='id'?'Profil':'Profile',exact:true}).first().click()
 await expect(p.getByRole('dialog')).toBeVisible()
 if(locale==='id'&&[390,1440].includes(width))for(const label of ['Ringkasan','Langganan','Anggota','Pembayaran','Aktivitas']){
  await p.getByRole('tab',{name:label,exact:true}).click()
  await p.screenshot({animations:'disabled',path:`docs/screenshots/rejify/profile-tab-${label}-${width}-${theme}.png`})
 }

 await p.getByRole('tab',{name:locale==='id'?'Anggota':'Members',exact:true}).click()
 await p.getByRole('button',{name:locale==='id'?'Kelola':'Manage',exact:true}).click()
 await expect(p.getByRole('dialog').getByLabel(locale==='id'?'Kata sandi Super Admin':'Super Admin password')).toBeVisible()
 if(locale==='id'&&[390,1440].includes(width))await p.screenshot({path:'docs/screenshots/rejify/platform-profile-'+width+'-'+theme+'.png'})
 await p.getByRole('dialog').getByRole('button',{name:locale==='id'?'Tutup dialog':'Close dialog',exact:true}).click()
 await expect(p.getByRole('dialog')).not.toBeVisible()
 await p.getByRole('button',{name:locale==='id'?'Tangguhkan':'Suspend',exact:true}).first().click()
 await expect(p.locator('.modern-dialog')).toBeVisible()
 await expect(p.getByRole('dialog').getByLabel(locale==='id'?'Alasan':'Reason')).toBeVisible()
 if(locale==='id'&&[390,1440].includes(width))await p.screenshot({animations:'disabled',path:'docs/screenshots/rejify/access-'+width+'-'+theme+'.png'})
 await p.getByRole('dialog').getByRole('button',{name:locale==='id'?'Tutup dialog':'Close dialog',exact:true}).click()

 }
 if(key==='stores'&&width===1440&&locale==='id')await p.screenshot({path:'docs/screenshots/rejify/platform-stores-'+theme+'.png'})
 if(key==='overview'&&locale==='id'&&[390,1440].includes(width))await p.screenshot({path:'docs/screenshots/rejify/platform-overview-'+width+'-'+theme+'.png'})
 if(only&&locale==='id')await p.screenshot({animations:'disabled',path:`docs/screenshots/rejify/stage-${key}-${width}-${theme}.png`})
 expect(await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth),key+' '+width).toBeLessThanOrEqual(1)
 }
 }
 await p.close()
}
expect(errors).toEqual([])
console.log('PASS platform rail, tooltips, pages',only??'all 23','2 languages and themes',widths)
}finally{await browser.close()}
