import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
const out=path.resolve('docs/screenshots/self-service');await mkdir(out,{recursive:true});
const browser=await chromium.launch({channel:'chrome'}),staff=await browser.newPage({viewport:{width:1440,height:1000}}),guest=await browser.newPage({viewport:{width:390,height:1000}});
const errors=[];for(const p of [staff,guest]){p.on('pageerror',e=>errors.push(e.message));p.on('console',m=>{if(/Failed to resolve component/.test(m.text()))errors.push(m.text());});}
const base='http://kasiraja2.test';
async function go(p,url){await p.goto(base+url);await p.waitForLoadState('networkidle');}
async function api(p,url,body,method='GET'){return p.evaluate(async({url,body,method})=>{const r=await fetch(url,{method,headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:body?JSON.stringify(body):undefined});const d=await r.json();if(!r.ok)throw new Error(JSON.stringify(d));if(d.csrf_token)document.querySelector('meta[name=csrf-token]').content=d.csrf_token;return d;},{url,body,method});}
async function shot(p,name){expect(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();await p.screenshot({path:path.join(out,name+'.png'),animations:'disabled'});}
try{
await go(staff,'/login');await staff.getByLabel('Email',{exact:true}).fill('loyalty@kasiraja.test');await staff.getByLabel('Kata sandi',{exact:true}).fill(process.env.KASIRAJA_DEMO_PASSWORD);await staff.getByRole('button',{name:'Masuk ke KasirAja',exact:true}).click();await staff.waitForURL('**/dashboard');
const merchant=(await api(staff,'/api/v1/merchant-context')).active_merchant_id;
const links=await api(staff,'/api/v1/menu-links/'+merchant);const menu=new URL(links.default_link.url).pathname,token=menu.split('/').pop();
await go(guest,menu);
for(const theme of (process.env.SKIP_VISUAL?[]:['light','dark']))for(const width of [390,768,1440]){
for(const p of [staff,guest]){await p.setViewportSize({width,height:1000});await p.evaluate(t=>localStorage.setItem('kasiraja.theme',t),theme);}
await go(staff,'/pos');await expect(staff.getByRole('heading',{name:'Kasir',exact:true})).toBeVisible();await shot(staff,'pos-'+theme+'-'+width);
await go(staff,'/merchant/settings');await staff.getByRole('tab',{name:'Poin pelanggan',exact:true}).click();await shot(staff,'loyalty-'+theme+'-'+width);
await go(staff,'/tables?tab=menu');await expect(staff.getByRole('heading',{name:'QR universal',exact:true})).toBeVisible();await shot(staff,'tables-menu-'+theme+'-'+width);
await go(guest,menu);await expect(guest.getByRole('heading',{name:'Air Mineral',exact:true})).toBeVisible();await shot(guest,'public-'+theme+'-'+width);
}
await guest.setViewportSize({width:390,height:1000});
await api(guest,'/api/v1/customer/'+token+'/register',{name:'Pelanggan Browser',phone:'089'+String(Date.now()).slice(-9),pin:'926418',pin_confirmation:'926418'},'POST');await go(guest,menu);
const card=guest.locator('.v-card').filter({has:guest.getByRole('heading',{name:'Air Mineral',exact:true})});await card.getByRole('button',{name:'Lihat pilihan',exact:true}).click();await guest.getByRole('button',{name:'Tambah ke pesanan',exact:true}).click();
await expect(guest.getByRole('heading',{name:'Pesanan Anda',exact:true})).toBeVisible();
await guest.getByRole('button',{name:'Periksa pesanan & checkout',exact:true}).click();await expect(guest.getByRole('heading',{name:'Periksa rincian sebelum pembayaran'})).toBeVisible();await shot(guest,'review-mobile');
await guest.getByRole('button',{name:'Konfirmasi & lanjut pembayaran',exact:true}).click();await guest.waitForURL('**/self-order/**');await expect(guest.getByRole('heading',{name:'Pembayaran & pembagian tagihan'})).toBeVisible();await shot(guest,'tracking-mobile');
const tracking=guest.url(),ownerToken=tracking.split('/').pop();let order=await api(guest,'/api/v1/self-order/'+ownerToken);
await guest.getByRole('link',{name:'Bayar bagian ini',exact:true}).click();await expect(guest.getByRole('button',{name:'Setujui nominal & tampilkan QRIS'})).toBeVisible();await guest.getByRole('button',{name:'Setujui nominal & tampilkan QRIS'}).click();await guest.locator('input[type=file]').setInputFiles(path.resolve('public/kasiraja-light.png'));await shot(guest,'proof-mobile');await guest.getByRole('button',{name:'Kirim bukti pembayaran',exact:true}).click();await guest.locator('.swal2-confirm').click();await expect(guest.getByText('Bukti sedang diperiksa kasir. Anda tidak perlu membayar ulang.')).toBeVisible();
await go(staff,'/orders');await api(staff,'/api/v1/pos/'+merchant+'/orders/'+order.id+'/parts/'+order.parts[0].id+'/pay',{request_id:crypto.randomUUID().replaceAll('-',''),method:'qris_static',approve:true},'POST');
await go(guest,new URL(tracking).pathname);await expect(guest.getByText('Lunas',{exact:true}).first()).toBeVisible();await shot(guest,'paid-mobile');
await go(staff,'/orders');await staff.getByRole('row').filter({hasText:'#'+order.id}).getByRole('button',{name:'Lihat pesanan',exact:true}).click();await expect(staff.getByRole('dialog')).toContainText('Pembayaran & pembagian tagihan');await shot(staff,'cashier-payment-detail');
expect(errors).toEqual([]);console.log('PASS: 24 responsive screenshots + review, QRIS proof, cashier confirmation, paid tracking; no browser errors.');
}catch(e){console.log('Browser errors:',errors);console.log((await guest.locator('body').innerText()).slice(-6000));await shot(guest,'failure-guest');await shot(staff,'failure-staff');throw e;}finally{await browser.close();}
