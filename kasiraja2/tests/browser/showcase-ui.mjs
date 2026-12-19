import {chromium,expect} from '@playwright/test'
import {mkdir} from 'node:fs/promises'
const browser=await chromium.launch({channel:'chrome'}),out='docs/screenshots/rejify/showcase';await mkdir(out,{recursive:true});const errors=[]
try{
 for(const [email,routes] of [['budi.santoso@rejify.test',['products','categories','ingredients','recipes','customers','orders','cashflow','reservations','assets','staff']],['dian.puspita@rejify.test',['marketing']]]){
  const ctx=await browser.newContext({viewport:{width:1440,height:1000}}),p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));await p.addInitScript(()=>{sessionStorage.setItem('kasiraja.skip-store-setup','1');sessionStorage.setItem('kasiraja.sidebar-intro-seen','1')});
  await p.goto('http://kasiraja2.test/login');await p.locator('input[name=email]').fill(email);await p.locator('input[name=password]').fill('CobaRejify2026!');await p.locator('form').getByRole('button',{name:'Masuk ke rejify',exact:true}).click();await p.waitForURL(u=>!u.pathname.includes('/login'),{timeout:15000});
  for(const route of routes){await p.goto('http://kasiraja2.test/'+route);await expect(p.locator('main h1')).toBeVisible({timeout:15000});await p.waitForTimeout(500);if(route==='products')await expect(p.getByText('Kopi Susu',{exact:true}).first()).toBeVisible();for(const width of [1440,390]){await p.setViewportSize({width,height:1000});await p.waitForTimeout(350);await p.screenshot({animations:'disabled',path:`${out}/${route}-${width}.png`})}console.log('PASS actual fixture',route)}
  await ctx.close()
 }
 expect(errors).toEqual([]);console.log('PASS showcase actual named login; no runtime errors')
}finally{await browser.close()}
