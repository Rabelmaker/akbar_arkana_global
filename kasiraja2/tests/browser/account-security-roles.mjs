import {chromium,expect} from '@playwright/test';
import {readFile,writeFile} from 'node:fs/promises';
const access=JSON.parse(await readFile('.cache/rejify-staging-access.json','utf8'));
const base='https://rejify.akbararkana.com';
const browser=await chromium.launch({channel:'chrome'}),results=[],errors=[];
try{
 for(const [role,email,password] of [['super-admin',access.admin_email,access.admin_password],['store-admin','budi.santoso@rejify.test','CobaRejify2026!'],['member','eko.prasetyo@rejify.test','CobaRejify2026!']]){
  const context=await browser.newContext({viewport:{width:1440,height:1000}}),p=await context.newPage();p.on('pageerror',e=>errors.push(e.message));
  await p.goto(base+'/login');await p.locator('input[name=email]').fill(email);await p.locator('input[name=password]').fill(password);await p.locator('button[type=submit]').click();await p.waitForURL(u=>u.pathname!='/login');
  if(new URL(p.url()).pathname==='/two-factor-challenge'){results.push({role,existingTwoFactorChallengePreserved:true,profileNotTestedWithoutUserOtp:true});await context.close();continue}
  await p.goto(base+'/settings/profile');const card=p.getByTestId('account-two-factor');await expect(card.getByText('Autentikasi dua faktor',{exact:true})).toBeVisible();
  const status=await p.evaluate(()=>fetch('/api/v1/account/security',{headers:{Accept:'application/json'}}).then(async r=>({status:r.status,data:await r.json()})));expect(status.status).toBe(200);
  if(role==='super-admin'){
   await expect(p.getByRole('link',{name:'Ringkasan platform',exact:true})).toBeVisible();
   const health=await p.evaluate(()=>fetch('/api/v1/platform/health',{headers:{Accept:'application/json'}}).then(async r=>({status:r.status,data:await r.json()})));expect(health.status).toBe(200);expect(health.data.mfa_required).toBe(false);
  }
  await card.scrollIntoViewIfNeeded();await p.screenshot({path:`docs/screenshots/rejify/two-factor/staging-${role}-profile.png`});results.push({role,profile:true,status:status.data});await context.close();
 }
 expect(errors).toEqual([]);await writeFile('docs/evidence/staging/two-factor-roles.json',JSON.stringify({results,runtimeErrors:errors},null,2));console.log('PASS profile security roles:',results.map(r=>r.role).join(', '));
}finally{await browser.close()}
