import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
import path from 'node:path';
const out=path.resolve('docs/screenshots/checkout-polish');await mkdir(out,{recursive:true});
const browser=await chromium.launch({channel:'chrome'}),staff=await browser.newPage({viewport:{width:1440,height:1000}}),guest=await browser.newPage({viewport:{width:390,height:1000}});
const errors=[];for(const p of [staff,guest]){p.on('pageerror',e=>errors.push(e.message));p.on('console',m=>{if(/Failed to resolve component/.test(m.text()))errors.push(m.text());});}
const base='http://kasiraja2.test';
async function go(p,url){await p.goto(base+url);await p.waitForLoadState('networkidle');}
async function api(p,url,body,method='GET'){return p.evaluate(async({url,body,method})=>{const r=await fetch(url,{method,headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:body?JSON.stringify(body):undefined});const d=await r.json();if(!r.ok)throw new Error(JSON.stringify(d));if(d.csrf_token)document.querySelector('meta[name=csrf-token]').content=d.csrf_token;return d;},{url,body,method});}
async function shot(p,name){expect(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();await p.screenshot({path:path.join(out,name+'.png'),animations:'disabled'});}
try{
await go(staff,'/login');await staff.getByLabel('Email',{exact:true}).fill('loyalty@kasiraja.test');await staff.getByLabel('Kata sandi',{exact:true}).fill(process.env.KASIRAJA_DEMO_PASSWORD);await staff.getByRole('button',{name:'Masuk ke KasirAja',exact:true}).click();await staff.waitForURL('**/dashboard');
const merchant=(await api(staff,'/api/v1/merchant-context')).active_merchant_id;
const orders=(await api(staff,'/api/v1/pos/'+merchant+'/orders?per_page=100')).orders.data;const order=orders.find(o=>o.payment_status==='paid'&&o.method==='cash');expect(order).toBeTruthy();
await go(staff,'/orders');await shot(staff,'order-status-colors');
const chips=staff.locator('tbody tr td:nth-child(4) .v-chip');const colors=await chips.evaluateAll(nodes=>nodes.map(n=>getComputedStyle(n).color));expect(new Set(colors).size).toBeGreaterThan(1);
await staff.getByLabel('Cari nomor, pelanggan, atau meja',{exact:true}).fill(String(order.id));const row=staff.getByRole('row').filter({has:staff.getByText('#'+order.id,{exact:true})});await row.getByRole('button',{name:'Lihat pesanan',exact:true}).click();const dialog=staff.getByRole('dialog');await expect(dialog).not.toContainText('Pembayaran & pembagian tagihan');await shot(staff,'regular-order-without-split');expect(errors).toEqual([]);console.log('PASS: distinct status colors and regular paid order hides unused split section.');
}finally{await browser.close();}
