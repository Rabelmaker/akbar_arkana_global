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
 for(const route of ['/','/login','/register']){
 for(const theme of ['light','dark'])for(const width of [390,1440]){
 await page.setViewportSize({width,height:900})
 await page.emulateMedia({colorScheme:theme});await page.goto(base+route)
 await page.evaluate(t=>localStorage.setItem('kasiraja.theme',t),theme)
 await page.reload()
 const logo=page.locator(route==='/'?'nav img':'.brand-logo').filter({visible:true})
 await expect(logo).toHaveCount(1)
 await expect(logo).toHaveAttribute('src','/branding/rejify/rejify-'+(route==='/'?'light':theme)+'.svg')
 await logo.evaluate(i=>i.decode())
 await expect(await logo.evaluate(i=>i.currentSrc)).toContain('rejify-'+theme+'.svg')
 await expect(page.getByText('Checkout made simple.',{exact:true}).filter({visible:true})).toBeVisible()
 await page.screenshot({path:'.cache/rejify-'+route.slice(1)+theme+width+'.png'})
 }}
 await page.getByLabel('Nama',{exact:true}).fill('QA Per Porsi '+run);await page.getByLabel('Email',{exact:true}).fill('portion-'+run+'@example.test');const password=randomBytes(20).toString('hex')+'-QA';await page.getByLabel('Kata sandi',{exact:true}).fill(password);await page.getByLabel('Konfirmasi kata sandi',{exact:true}).fill(password);await page.getByRole('button',{name:'Buat akun rejify',exact:true}).click();await expect(page.getByRole('heading',{name:'Siapkan bisnis Anda'})).toBeVisible();
 await api('/api/v1/onboarding',{tenant_name:'Voucher QA '+run,merchant_name:'Toko QA Per Porsi',timezone:'Asia/Jakarta',locale:'id'});await page.goto(base+'/dashboard');const ctx=await api('/api/v1/merchant-context',undefined,'GET'),shop=ctx.active_merchant_id;await api('/api/v1/store-guide/'+shop,{step_key:'welcome',finished:false,dismissed:true,skipped:[]},'PUT');

await expect(page.locator('.nav-brand img:visible')).toHaveCount(1)
await page.locator('.nav-brand img:visible').evaluate(i=>i.decode())
await page.screenshot({path:'.cache/rejify-sidebar.png'})
expect(errors).toEqual([])
console.log('PASS branding')
}finally{await browser.close()}