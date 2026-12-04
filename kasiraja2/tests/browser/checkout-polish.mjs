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
let merchant,rule;
try {
await go(staff,'/login');await staff.getByLabel('Email',{exact:true}).fill('loyalty@kasiraja.test');await staff.getByLabel('Kata sandi',{exact:true}).fill(process.env.KASIRAJA_DEMO_PASSWORD);await staff.getByRole('button',{name:'Masuk ke KasirAja',exact:true}).click();await staff.waitForURL('**/dashboard');
merchant=(await api(staff,'/api/v1/merchant-context')).active_merchant_id;
rule=await api(staff,'/api/v1/loyalty/'+merchant+'/settings');
await api(staff,'/api/v1/loyalty/'+merchant+'/settings',{enabled:false,mode:rule.mode,points:rule.points,step:String(rule.step_minor/100),minimum:String(rule.minimum_minor/100)},'PUT');
for(const theme of ['light','dark'])for(const width of [390,768,1440]){
await staff.setViewportSize({width,height:1000});await staff.evaluate(t=>localStorage.setItem('kasiraja.theme',t),theme);
await go(staff,'/tables');await expect(staff.getByRole('heading',{name:'QR universal',exact:true})).toBeVisible();await shot(staff,'tables-'+theme+'-'+width);
await go(staff,'/reports');await expect(staff.locator('.v-row.mb-2').first().locator('.v-card')).toHaveCount(4);await shot(staff,'report-'+theme+'-'+width);
await go(staff,'/pos');const card=staff.locator('.v-card').filter({has:staff.getByRole('heading',{name:'Air Mineral',exact:true})});await card.getByRole('button',{name:'Tambah',exact:true}).click();await staff.getByRole('button',{name:'Checkout',exact:true}).click();const d=staff.getByRole('dialog');await d.getByLabel('Nomor HP pelanggan',{exact:true}).fill('081299887766');await d.getByRole('button',{name:'Daftarkan pelanggan',exact:true}).click();await expect(d.getByLabel('Nama pelanggan baru',{exact:true})).toBeVisible();expect(await d.innerText()).not.toMatch(/\bpoin\b/i);await shot(staff,'customer-gap-'+theme+'-'+width);await d.getByRole('button',{name:'Batal',exact:true}).click();
}
await staff.setViewportSize({width:1440,height:1000});await go(staff,'/tables');await staff.getByRole('button',{name:'Tambah meja',exact:true}).click();const name='Teras Browser '+Date.now();await staff.getByLabel('Nama meja',{exact:true}).fill(name);await staff.getByRole('button',{name:'Buat meja & QR',exact:true}).click();await staff.locator('.swal2-confirm').click();await expect(staff.getByRole('dialog')).toContainText(name);await expect(staff.getByRole('dialog').getByRole('link',{name:'Unduh QR',exact:true})).toBeVisible();await shot(staff,'new-table-qr');await staff.keyboard.press('Escape');await staff.getByRole('button',{name:'Hapus '+name,exact:true}).click();await staff.locator('.swal2-confirm').click();await staff.locator('.swal2-confirm').click();await expect(staff.getByRole('heading',{name,exact:true})).toHaveCount(0);
expect(errors).toEqual([]);console.log('PASS: 18 responsive screenshots, disabled loyalty, form spacing, four report cards, automatic table QR and delete.');
} catch(e) {console.log(errors);await shot(staff,'failure');throw e;} finally {if(rule&&merchant)await api(staff,'/api/v1/loyalty/'+merchant+'/settings',{enabled:rule.enabled,mode:rule.mode,points:rule.points,step:String(rule.step_minor/100),minimum:String(rule.minimum_minor/100)},'PUT');await browser.close();}
