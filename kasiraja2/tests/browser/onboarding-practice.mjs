import {chromium,expect} from '@playwright/test';
const browser=await chromium.launch({channel:'chrome'});const base='http://kasiraja2.test';
try{for(const skip of [false,true]){
 const page=await browser.newPage({viewport:{width:390,height:1000}});page.setDefaultTimeout(10000);const errors=[];let guide={version:2,step_key:null,finished:false,dismissed:false,skipped:[],steps:[]},writes=[];
 page.on('pageerror',e=>errors.push(e.message));
 await page.route('**/api/**',async r=>{const p=new URL(r.request().url()).pathname,m=r.request().method();if(m!=='GET')writes.push(p);let json={};let status=200;
 if(p.startsWith('/api/v1/customer/')&&p.endsWith('/session'))json={customer:null};
 else if(p.startsWith('/api/v1/menu/'))json={merchant_id:1,branch:{name:'Fixture',timezone:'Asia/Jakarta'},tax:{tax_rate_bps:0},tables:[],products:{data:[],current_page:1,last_page:1},categories:[]};
 else if(p==='/api/v1/onboarding'){json={tenant_id:1,merchant_id:1};status=201;}
 else if(p.includes('merchant-context'))json={merchants:[{id:1,name:'Toko Awal Fixture',tenant_id:1,timezone:'Asia/Jakarta'}],active_merchant_id:1,owns_active_tenant:true,is_platform_admin:false,permissions:['pos.use','settings.view']};
 else if(p.includes('store-guide')){if(m==='PUT')guide={...guide,...r.request().postDataJSON()};json=guide;}
 else if(p.includes('insights'))json={start:'2026-12-04',end:'2026-12-04',timezone:'Asia/Jakarta',daily:[],totals:{sales_minor:0,refund_minor:0,net_sales_minor:0,paid_count:0},today:{sales_minor:0,refund_minor:0,net_sales_minor:0,paid_count:0},methods:{},stock_alerts:[],recent_orders:[]};
 else if(p==='/api/v1/merchant-profile')json={id:1,name:'Toko Fixture',timezone:'Asia/Jakarta',logo_url:null,payment_qr_url:null,province_code:null,city_code:null,district_code:null,address:'',phone:'',email:'',website:'',whatsapp:'',postal_code:'',province:null,city:null,district:null};
 else if(p==='/api/v1/regions')json=[];
 else if(p==='/api/v1/session')json={id:1,name:'Owner Fixture',email:'fixture@example.test'};
 else {status=503;json={message:'Data fixture tidak diperlukan untuk pengujian tur.'};}
 await r.fulfill({status,json});});
 await page.goto(base+'/menu/'+('b'.repeat(64)));await expect(page.locator('.public-menu')).toBeVisible();await page.evaluate(async()=>{await document.querySelector('#app').__vue_app__.config.globalProperties.$router.push('/onboarding');});await expect(page.getByRole('region',{name:'Tur pembuatan toko'})).toBeVisible();
 if(skip)await page.getByRole('button',{name:'Lewati tur',exact:true}).click();else{await page.getByRole('button',{name:'Lanjut',exact:true}).click();await expect(page.getByRole('heading',{name:'Pilih waktu dan buat toko'})).toBeVisible();}
 await page.screenshot({path:'docs/screenshots/shopping-tour/'+(skip?'onboarding-skipped-mobile':'onboarding-form-mobile')+'.png'});await page.getByLabel('Nama bisnis',{exact:true}).fill('Bisnis Fixture');await page.getByLabel('Nama toko',{exact:true}).fill('Toko Fixture');await page.getByRole('button',{name:'Buat toko',exact:true}).click();
 await page.waitForURL(skip?'**/dashboard':'**/merchant/settings');
 if(skip){await page.waitForTimeout(800);await expect(page.locator('.practice-tour')).toHaveCount(0);}else{await expect(page.locator('.practice-tour')).toBeVisible();await expect(page.locator('.practice-tour')).toContainText('Kenalkan toko Anda');await page.getByRole('button',{name:'Lewati seluruh tur',exact:true}).click();await expect(page.locator('.practice-tour')).toHaveCount(0);expect(guide.dismissed).toBeTruthy();await page.screenshot({path:'docs/screenshots/shopping-tour/onboarding-mobile.png'});}
 expect(writes.some(p=>p.includes('/checkout')||p.includes('/products'))).toBeFalsy();expect(errors).toEqual([]);await page.close();
}console.log('PASS: first store coach, automatic practice tour after creation, skip prevents auto tour, and no fabricated business actions.');}finally{await browser.close();}
