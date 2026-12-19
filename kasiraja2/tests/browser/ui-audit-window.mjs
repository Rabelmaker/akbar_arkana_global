import {chromium} from '@playwright/test'
import {readFile,writeFile} from 'node:fs/promises'
const b=await chromium.launchPersistentContext('.cache/ui-audit-profile',{channel:'chrome',headless:false,viewport:null,args:['--window-size=1440,1000']})
const p=b.pages()[0]??await b.newPage()
await p.addInitScript(()=>{setInterval(()=>document.title='rejify UI audit',200);localStorage.setItem('kasiraja.locale','id');sessionStorage.setItem('kasiraja.skip-store-setup','1')})
 await p.route('**/api/**',async route=>{
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const empty={data:[],current_page:1,last_page:1,total:0}
 let json=({plans:[{id:1,name:'Pro',price_minor:14900000,billing_days:30,period_unit:'month',merchant_limit:1,user_limit:5,product_limit:100,recommended:true}],
 stores:{...empty,data:[{id:1,tenant_id:1,name:'Toko Contoh Nama Panjang untuk Verifikasi Tata Letak',owner:'Admin Contoh',email:'owner@example.test',members:4,timezone:'Asia/Jakarta'}]},profile:{tenant:{id:1,owner_id:1,name:'Toko Contoh',owner:'Admin Contoh',email:'owner@example.test'},stores:[{id:1,name:'Toko Contoh',timezone:'Asia/Jakarta'}],members:{...empty,data:[{id:2,name:'Anggota Contoh',email:'staff@example.test',merchant_id:1}],total:1},roles:[{id:2,name:'staff'}],subscription:{name:'Pro',status:'active',ends_at:'2027-01-31 00:00:00',user_limit:5,product_limit:100},products:12,ai:0,payments:[],activity:[]},
 branches:empty,admins:{branch:{id:1,name:'Fixture'},members:empty,invitations:empty},sandbox:{plans:[]},
 cashflow:{entries:empty,date:'2026-12-16',timezone:'Asia/Jakarta',totals:{income_minor:0,expense_minor:0,net_minor:0}},
 'subscription-report':{daily:[],start:'2026-12-01',end:'2026-12-16',timezone:'Asia/Jakarta',as_of:'2026-12-16T00:00:00Z',current:{active_tenants:0,trial_tenants:0,expired_tenants:0},totals:{amount_minor:0,refund_minor:0,net_minor:0,payments:0,refunds:0,paying_tenants:0}},security:{data:[],total:0},session:{id:1,name:'Admin Fixture',email:'admin@example.test',is_platform_admin:true},
 'merchant-context':{merchants:[],permissions:[],is_platform_admin:true},
 dashboard:{stores:26,tenants:26,active:17,trial:6,expired:3,revenue_minor:345000000,pending:2,failed:1,ai_today:126,monthly:57000000,activity:[],plans:[{name:'Starter',total:7},{name:'Pro',total:16}],incidents:0},
 analytics:{series:Array.from({length:30},(_,i)=>({day:new Date(Date.UTC(2026,10,17+i)).toISOString().slice(0,10),new:i%6,revenue:500000+i*40000+(i%7)*85000})),mrr:52500000,expiring:Array.from({length:12},(_,i)=>({name:'Toko '+i,ends_at:'2026-12-20 00:00:00'}))},
 accounts:{data:[{id:1,name:'Fixture',email:'one@example.test',shops:[{id:1,name:'Fixture Shop'}]}]},
 health:{database_ms:2,beats:{},queue:'database',free_gb:12},
 notices:{announcements:[],maintenance:null}})[key]??{data:[],last_page:1}
 if(key==='trial')json={enabled:true,days:14,plan_code:'pro'}
 if(key==='merchant-context')json={active_merchant_id:1,merchants:[{id:1,name:'Toko Audit',timezone:'Asia/Jakarta'}],permissions:['customers.view','customers.create','customers.update','customers.delete','customers.restore','loyalty.view','merchant.settings.manage','catalog.manage','pos.use'],is_platform_admin:true}
 await route.fulfill({json})
 })

await p.goto('http://kasiraja2.test/login');await p.waitForSelector('input[name=email]');await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push('/platform/trial'))
console.log('READY rejify UI audit')
let last=''
for(;;){
 try{const raw=await readFile('.cache/ui-audit-command.json','utf8');if(raw!==last){last=raw;const c=JSON.parse(raw);if(c.quit)break;if(c.reload){await p.goto('http://kasiraja2.test/login');await p.waitForSelector('input[name=email]')}if(c.path)await p.evaluate(path=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push(path),c.path);if(c.theme)await p.evaluate(t=>{localStorage.setItem('kasiraja.theme',t);location.reload()},c.theme);if(c.screenshot){await p.waitForTimeout(500);await p.screenshot({path:c.screenshot,animations:'disabled',fullPage:!!c.fullPage})}await writeFile('.cache/ui-audit-result.json',JSON.stringify({id:c.id,ok:true}));}}
 catch(e){if(e.code!=='ENOENT')console.log(String(e).slice(0,350))}
 await new Promise(r=>setTimeout(r,200))
}
await b.close()
