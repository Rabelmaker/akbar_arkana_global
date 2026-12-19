import {chromium,expect} from '@playwright/test';
import {randomUUID,randomBytes} from 'node:crypto';
import {mkdir,writeFile} from 'node:fs/promises';
const base='http://kasiraja2.test',run=randomUUID(),browser=await chromium.launch({channel:'chrome'}),context=await browser.newContext(),page=await context.newPage({viewport:{width:1440,height:1000}}),errors=[],frames=[];
page.on('websocket',ws=>ws.on('framereceived',f=>frames.push(String(f.payload))));
await page.addInitScript(()=>{localStorage.setItem('kasiraja.order-sound','1');window.__toneCount=0;const AC=window.AudioContext;if(AC){const original=AC.prototype.createOscillator;AC.prototype.createOscillator=function(...args){window.__toneCount++;return original.apply(this,args);};}});
page.on('pageerror',e=>errors.push(e.message));page.on('console',m=>{if(m.text().includes('Failed to resolve component'))errors.push(m.text());});
await page.addInitScript(()=>sessionStorage.setItem('kasiraja.skip-store-setup','1'));
async function api(url,body,method='POST'){const r=await page.evaluate(async({url,body,method})=>{const r=await fetch(url,{method,headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:body===undefined?undefined:JSON.stringify(body)});return {status:r.status,body:r.status===204?null:await r.json()};},{url,body,method});expect(r.status,JSON.stringify(r.body)).toBeLessThan(300);if(r.body?.csrf_token)await page.evaluate(token=>document.querySelector('meta[name="csrf-token"]').content=token,r.body.csrf_token);return r.body;}
await mkdir('docs/screenshots/portion-ui',{recursive:true});
try{
 await page.goto(base+'/register');await page.getByLabel('Nama',{exact:true}).fill('QA Per Porsi '+run);await page.getByLabel('Email',{exact:true}).fill('portion-'+run+'@example.test');const password=randomBytes(20).toString('hex')+'-QA';await page.getByLabel('Kata sandi',{exact:true}).fill(password);await page.getByLabel('Konfirmasi kata sandi',{exact:true}).fill(password);await page.getByRole('button',{name:'Buat akun rejify',exact:true}).click();await expect(page.getByRole('heading',{name:'Siapkan bisnis Anda'})).toBeVisible();
 await api('/api/v1/onboarding',{tenant_name:'Voucher QA '+run,merchant_name:'Toko QA Per Porsi',timezone:'Asia/Jakarta',locale:'id'});await page.goto(base+'/dashboard');const ctx=await api('/api/v1/merchant-context',undefined,'GET'),shop=ctx.active_merchant_id;await api('/api/v1/store-guide/'+shop,{step_key:'welcome',finished:false,dismissed:true,skipped:[]},'PUT');

 const cat=(await api('/api/v1/catalog/'+shop+'/categories',{name:'Makanan QA',parent_id:null,menu_kind:'food'})).id;
 const product=(await api('/api/v1/catalog/'+shop+'/products',{name:'Menu QA dengan nama panjang untuk menguji pembungkusan teks',sku:'PORTION-QA',category_id:cat,selling_price:'10000',cost_price:'3000',opening_stock:100,type:'retail',is_active:true,configuration:{packaging:[{fulfillment:'dine_in',inventory_item_id:null,quantity:1},{fulfillment:'takeaway',inventory_item_id:null,quantity:1}]}})).id;
 const link=await api('/api/v1/menu-links/'+shop,{label:'Menu QA'}),token=link.url.split('/').pop(),customer=await api('/api/v1/customer/'+token+'/register',{name:'Pelanggan QA',phone:'0812'+String(Date.now()).slice(-8),pin:'654321',pin_confirmation:'654321'});
 await api('/api/v1/cash/'+shop+'/shifts',{request_id:randomBytes(16).toString('hex'),name:'Shift porsi QA',opening_amount:'0'});
 const items=[{product_id:product,quantity:2,addon_ids:[]}],quote=await api('/api/v1/pos/'+shop+'/quote',{items}),order=await api('/api/v1/pos/'+shop+'/checkout',{items,customer_id:customer.customer.id,request_id:randomBytes(16).toString('hex'),method:'cash',paid:true,received_amount:String(quote.total_minor/100),expected_total_minor:quote.total_minor});
 const ingredient=(await api('/api/v1/operations/'+shop+'/ingredients',{name:'Susu sederhana QA',unit:'ml',opening_purchase:{request_id:randomBytes(16).toString('hex'),quantity:'1',package_size:'1000',unit:'ml',total_cost:'31000',occurred_at:new Date().toISOString()}})).id;
 await api('/api/v1/ingredients/'+shop+'/'+ingredient+'/conversions',{conversions:[{code:'kotak',quantity:'1',unit:'l'},{code:'dus',quantity:'12',unit:'kotak'}]},'PUT');
 const asset=await api('/api/v1/assets/'+shop,{name:'Gelas QA',good:10,cost_price:'15000'});await api('/api/v1/assets/'+shop+'/'+asset.id+'/audit',{action:'maintenance',source:'good',quantity:1,reason:'Servis QA'});await api('/api/v1/assets/'+shop+'/'+asset.id+'/audit',{action:'finish_maintenance',source:'damaged',quantity:1,reason:'Hasil QA'});
 await api('/api/v1/promotions/'+shop+'/discounts',{name:'Promo bersyarat QA',type:'percentage',value:'10',min_purchase:'50000',product_scope:'selected',product_ids:[product],is_active:true});

 await page.goto(base+'/ingredients');await page.getByRole('button',{name:'Tambah',exact:true}).click();await page.getByLabel('Catat pembelian awal',{exact:true}).check();
 const mode=page.locator('.purchase-mode');await expect(mode).toBeVisible();
 const gap=await mode.evaluate(e=>{const b=e.querySelectorAll('button');return b[1].getBoundingClientRect().left-b[0].getBoundingClientRect().right;});expect(gap).toBeGreaterThanOrEqual(11);
 await page.getByLabel('Satuan isi',{exact:true}).click();await expect(page.getByRole('option',{name:'Gram (g)',exact:true})).toBeVisible();expect(await page.getByRole('option').allTextContents()).not.toEqual(expect.arrayContaining([expect.stringMatching(/^(Berat|Volume|Hitungan|Kemasan).* ·/)]));await page.keyboard.press('Escape');
 for(const width of [390,1440]){await page.setViewportSize({width,height:1000});await page.screenshot({path:`docs/screenshots/portion-ui/unit-labels-${width}.png`,animations:'disabled'});}
 console.log('PASS unit labels without group prefixes, purchase mode gap 12px, 390/1440.');
}catch(e){console.error(e);throw e;}finally{await browser.close();}
