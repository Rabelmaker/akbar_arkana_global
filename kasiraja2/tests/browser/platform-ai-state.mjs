import {chromium,expect} from '@playwright/test'
import {mkdir,writeFile,readFile} from 'node:fs/promises'
const out='docs/screenshots/rejify/platform-modal-audit';await mkdir(out,{recursive:true})
const browser=await chromium.launch({channel:'chrome'}),p=await browser.newPage({viewport:{width:1440,height:960}}),cases=[],issues=[],errors=[]
let failNextOverride=false;
p.setDefaultTimeout(4000);p.on('pageerror',e=>errors.push(e.message))
 await p.route('**/api/**',async route=>{
 if(process.argv.includes('--validation')&&['POST','PUT'].includes(route.request().method()))return route.fulfill({status:422,json:{message:'Validasi audit: nilai belum dapat disimpan.'}});
 const key=new URL(route.request().url()).pathname.split('/').pop()
 const empty={data:[],current_page:1,last_page:1,total:0}
 if(route.request().method()==='PUT'){if(route.request().url().includes('/ai-tenants/')){if(failNextOverride){failNextOverride=false;return route.fulfill({status:422,json:{message:'Validasi toko uji'}})}return route.fulfill({json:{ok:true}});}}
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

 const record={id:1,tenant_id:1,code:'RJFIXTURE',name:'Referral fixture',partner_name:'Partner Audit',partner_email:'partner@example.test',rate_bps:1000,referred_count:2,referrer_tenant_id:1,status:'pending',code_snapshot:'RJFIXTURE',tenant_name:'Toko Audit',amount_minor:1490000,source_amount_minor:14900000,created_at:'2026-12-17 00:00:00',title:'Pengumuman audit',message:'Pemeliharaan terjadwal',starts_at:'2026-12-17T00:00:00Z',enabled:true,total:2,last_seen:1797500000,can_revoke:true,user_name:'Akun Fixture',name:'Akun Fixture'}
 if(['referrals','announcements','sessions','ai-usage'].includes(key))json={...empty,data:[{...record,requests:2,input_tokens:120,output_tokens:80,remaining:123,effective_limit:125}]}
 if(key==='referral-commissions')json={records:{...empty,data:[record]},totals:{pending_minor:1490000,paid_minor:0}}
 if(key==='detail')json={attributions:empty,events:empty}
 if(key==='cashflow')json={entries:{...empty,data:[{...record,title:'Hosting fixture',source:'manual',direction:'out',method:'transfer',category:'hosting',occurred_at:'2026-12-17 03:00:00',actor_name:'Admin Audit'}]},date:'2026-12-17',local_now:'2026-12-17T10:00',timezone:'Asia/Jakarta',totals:{income_minor:0,expense_minor:1490000,net_minor:-1490000}}
 if(key==='search')json={...empty,data:[{...record,risk:'warning',kind:'login_success',ip:'127.0.0.1',platform:'Windows',browser:'Chrome',device:'Windows Â· Chrome',status:200,state:'open'}]}
 if(key==='1'&&route.request().url().includes('/security/'))json={...record,kind:'login_success',ip:'127.0.0.1',route:'POST login',user_id:1,device:'Windows Â· Chrome',risk:'medium',geo:null}
 if(key==='subscription-history')json={...empty,data:[{id:1,kind:'payment_verified',tenant_name:'Toko Audit',actor_name:'Admin Audit',amount_minor:14900000,reference:'FIXTURE-PAID',created_at:'2026-12-17 03:00:00',after_snapshot:'{}'}]}
 if(key==='reversal-preview')json={payment:{amount_minor:14900000,reference:'FIXTURE-PAID'},restore:{status:'trial',ends_at:'2026-12-31 00:00:00'},plan_name:'Pro',commission:null}
 if(key==='preview')json={ends_at:'2027-01-31 00:00:00',total_minor:14900000,period_unit:'month'}
 if(key==='tenants')json={...empty,data:[{id:1,name:'Toko Audit',owner_name:'Pemilik Audit',email:'owner@example.test',branch_count:1,status:'active',subscription_plan_id:1,plan_name:'Pro',ends_at:'2027-01-31 00:00:00'}]}
 if(key==='sandbox')json={tenant:{id:1},merchant:{id:1,name:'Demo Audit'},plans:[{id:1,name:'Pro'}]}
 if(key==='1'&&route.request().url().includes('/cashflow/'))json={entry:{...record,title:'Hosting fixture',source:'manual',direction:'out',method:'transfer',category:'hosting',occurred_at:'2026-12-17 03:00:00',actor_name:'Admin Audit'},previous:null,next:null}
 if(key==='1'&&route.request().url().includes('/ai-tenants/'))json={enabled:true,waiter_enabled:true,translations_enabled:true,daily_limit:125};
 if(key==='ai')json={enabled:true,waiter_enabled:true,translations_enabled:true,configured:true,model:'Fixture',store_daily_limit:200,global_daily_limit:2000,translation_daily_limit:500}

 await route.fulfill({json})
 })


try{
 await p.goto('http://kasiraja2.test/login');await p.waitForSelector('input[name=email]');await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push('/platform/ai'));
 const model=p.getByLabel('Model Qwen',{exact:true});await expect(model).toHaveValue('Fixture');await model.fill('Global belum disimpan');
 await p.getByRole('button',{name:'Atur toko',exact:true}).first().click();let d=p.getByRole('dialog',{name:'Override AI toko',exact:true});await expect(d.getByLabel('Batas toko / hari',{exact:true})).toHaveValue('125');await expect(model).toHaveValue('Global belum disimpan');await d.getByRole('button',{name:'Batal',exact:true}).click();await expect(model).toHaveValue('Global belum disimpan');
 await p.getByRole('button',{name:'Atur toko',exact:true}).first().click();await d.getByLabel('Batas toko / hari',{exact:true}).fill('150');failNextOverride=true;await d.getByRole('button',{name:'Simpan',exact:true}).click();await expect(d.getByRole('alert')).toContainText('Validasi toko uji');await expect(model).toHaveValue('Global belum disimpan');await d.getByRole('button',{name:'Simpan',exact:true}).click();await expect(d).not.toBeVisible();await expect(model).toHaveValue('Global belum disimpan');
 await p.getByRole('button',{name:'OK',exact:true}).click().catch(()=>{});
 for(const theme of ['light','dark'])for(const width of [390,768,1440]){await p.evaluate(t=>document.querySelector('#app').__vue_app__.config.globalProperties.$pinia._s.get('preferences').theme=t,theme);await p.setViewportSize({width,height:960});await p.evaluate(()=>window.scrollTo(0,0));await p.waitForTimeout(300);await expect(p.locator('header.page-heading').getByLabel('Aktifkan layanan AI')).toBeVisible();await p.screenshot({path:`docs/screenshots/rejify/ai-state-${width}-${theme}.png`})}
 expect(errors).toEqual([]);console.log('PASS global unsaved AI retained across cancel/save; header switch; six viewport/theme combinations');
}finally{await browser.close()}
