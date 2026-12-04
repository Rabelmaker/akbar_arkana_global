import {chromium,expect} from '@playwright/test';
import {mkdir} from 'node:fs/promises';
const browser=await chromium.launch({channel:'chrome'}),page=await browser.newPage();
const errors=[];page.on('pageerror',e=>errors.push(e.message));page.on('console',m=>{if(/Failed to resolve component/.test(m.text()))errors.push(m.text());});
async function go(url){await page.goto('http://kasiraja2.test'+url);await page.waitForLoadState('networkidle');}
async function api(url,body,method='GET'){return page.evaluate(async({url,body,method})=>{const r=await fetch(url,{method,headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:body?JSON.stringify(body):undefined});const d=await r.json();if(d.csrf_token)document.querySelector('meta[name=csrf-token]').content=d.csrf_token;if(!r.ok)throw Error(JSON.stringify(d));return d;},{url,body,method});}
try{
await go('/login');await page.getByLabel('Email',{exact:true}).fill('loyalty@kasiraja.test');await page.getByLabel('Kata sandi',{exact:true}).fill(process.env.KASIRAJA_DEMO_PASSWORD);await page.getByRole('button',{name:'Masuk ke KasirAja',exact:true}).click();await page.waitForURL('**/dashboard');
const merchant=(await api('/api/v1/merchant-context')).active_merchant_id;const link=(await api('/api/v1/menu-links/'+merchant)).default_link;const menu=new URL(link.url).pathname,token=menu.split('/').pop();

await mkdir('docs/screenshots/ai-live-chat',{recursive:true});
await page.route('**/api/v1/menu/'+token+'/ai',r=>r.fulfill({json:{configured:true,waiter_enabled:true,translations_enabled:true}}));
await page.route('**/api/v1/menu/'+token+'/ai/translations',r=>r.fulfill({json:{translations:{}}}));
await page.route('**/api/v1/menu/'+token+'/ai/waiter',async r=>{const body=r.request().postDataJSON();await new Promise(resolve=>setTimeout(resolve,300));return r.fulfill({json:{reply:body.message.includes('English')?'I recommend Americano for a smooth black coffee.':'Saya sarankan Americano untuk kopi hitam tanpa susu.',products:[{id:1,name:'Americano',price_minor:2200000}]}});});
for(const theme of ['light','dark'])for(const width of [390,768,1440]){
 await page.setViewportSize({width,height:950});await page.evaluate(t=>{localStorage.setItem('kasiraja.theme',t);localStorage.setItem('kasiraja.locale','id');},theme);await go(menu);
 await page.getByRole('button',{name:'Tanya pelayan AI',exact:true}).click();await expect(page.getByRole('dialog')).toBeVisible();
 const input=page.getByRole('textbox',{name:'Tanyakan menu',exact:true});await input.fill('Saya ingin kopi tanpa susu.');await input.press('Enter');await expect(page.getByText('Saya sarankan Americano untuk kopi hitam tanpa susu.',{exact:true})).toBeVisible();
 await input.fill('Please answer in English. What coffee would you recommend?');await input.press('Enter');await expect(page.getByText('I recommend Americano for a smooth black coffee.',{exact:true})).toBeVisible();
 await page.waitForTimeout(350);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
 const box=await page.getByRole('dialog').boundingBox();expect(box.x).toBeGreaterThanOrEqual(0);expect(box.x+box.width).toBeLessThanOrEqual(width+1);expect(box.y+box.height).toBeLessThanOrEqual(950);
 await page.screenshot({path:`docs/screenshots/ai-live-chat/chat-${theme}-${width}.png`,animations:'disabled'});
 await page.getByRole('button',{name:'Tutup dialog',exact:true}).click();await page.getByRole('button',{name:'Tanya pelayan AI',exact:true}).click();await expect(page.getByText('I recommend Americano for a smooth black coffee.',{exact:true})).toBeVisible();await page.getByRole('dialog').getByRole('button',{name:/Americano.*harga dasar/}).last().click();await expect(page.getByRole('dialog')).toHaveCount(0);
}
expect(errors).toEqual([]);console.log('PASS: live chat bubbles, Enter send, bilingual replies, retained conversation, product navigation, six theme/viewport checks, no page errors.');
}catch(e){console.log(errors);console.log((await page.locator('body').innerText()).slice(-2500));throw e;}finally{await browser.close();}
