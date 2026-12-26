import {chromium,expect} from '@playwright/test';
import {writeFile} from 'node:fs/promises';
const base='https://rejify.akbararkana.com',browser=await chromium.launch({channel:'chrome'}),p=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[],pages=[],apiFailures=[];
p.on('pageerror',e=>errors.push(e.message));p.on('response',r=>{if(r.url().includes('/api/v1/')&&r.status()>=400)apiFailures.push({path:new URL(r.url()).pathname,status:r.status()})});
try{
 await p.goto(base+'/login');await p.locator('input[name=email]').fill('budi.santoso@rejify.test');await p.locator('input[name=password]').fill('CobaRejify2026!');await p.locator('button[type=submit]').click();await p.waitForURL(u=>u.pathname!='/login');
 for(const path of ['dashboard','products','ingredients','recipes','customers','tables','reservations','assets','orders','shifts','reports','subscription']){
  await p.goto(base+'/'+path);await p.waitForTimeout(600);await expect(p.locator('.materialize-page')).toBeVisible();pages.push(path);
  if(path==='subscription'){await expect(p.getByTestId('gateway-account').getByRole('alert')).toContainText('sedang disiapkan');await p.getByTestId('gateway-account').scrollIntoViewIfNeeded();await p.screenshot({path:'docs/screenshots/rejify/xendit-review-subscription.png'})}
 }
 expect(errors).toEqual([]);expect(apiFailures).toEqual([]);await writeFile('docs/evidence/staging/xendit-review-demo.json',JSON.stringify({account:'budi.santoso@rejify.test',pages,runtimeErrors:errors,apiFailures,providerConfigured:false},null,2));console.log('PASS seeded reviewer account: 12 module pages, zero API/runtime errors, Xendit setup pending shown');
}finally{await browser.close()}
