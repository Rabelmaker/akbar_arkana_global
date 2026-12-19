import {chromium,expect} from '@playwright/test'
import {randomUUID,randomBytes} from 'node:crypto'
import {mkdir,writeFile,readFile} from 'node:fs/promises'
const base='http://kasiraja2.test',run=randomUUID(),out='docs/screenshots/rejify/modal-audit';await mkdir(out,{recursive:true})
const browser=await chromium.launch({channel:'chrome'}),p=await browser.newPage({viewport:{width:1440,height:960},...(process.argv.includes('--reuse')?{storageState:'.cache/ui-audit-store-auth.json'}:{})}),errors=[],cases=[],issues=[]
p.setDefaultTimeout(3500);
p.on('pageerror',e=>errors.push(e.message));await p.addInitScript(()=>{sessionStorage.setItem('kasiraja.skip-store-setup','1');sessionStorage.setItem('kasiraja.sidebar-intro-seen','1')})
async function api(url,body,method='POST'){return p.evaluate(async({url,body,method})=>{const r=await fetch(url,{method,headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:body?JSON.stringify(body):undefined});return {status:r.status,data:await r.json()}},{url,body,method})}
async function close(){for(let i=0;i<4;i++){const dialog=p.getByRole('dialog').filter({visible:true}).last();if(!await dialog.count())return;const x=dialog.getByRole('button',{name:'Tutup dialog',exact:true});if(await x.count()){await x.press('Enter');await expect(dialog).not.toBeVisible()} else {await p.keyboard.press('Escape');await p.waitForTimeout(100);if(await dialog.isVisible()){const cancel=dialog.getByRole('button',{name:/^(Batal|Tutup|Kembali)$/}).first();if(await cancel.count()){await cancel.press('Enter');await expect(dialog).not.toBeVisible()} else throw Error('Dialog has no dismiss control')}}}}
try{
 if(!process.argv.includes('--reuse')){
 await p.goto(base+'/login');await p.waitForSelector('input[name=email]');await p.locator('input[name=email]').fill('dian.puspita@rejify.test');await p.locator('input[name=password]').fill('CobaRejify2026!');await p.locator('button[type=submit]').click();await p.waitForURL(u=>u.pathname!=='/login');
 await p.goto(base+'/marketing');let r=await api('/api/v1/platform/sandbox',{});expect(r.status,JSON.stringify(r.data)).toBe(200);r=await api('/api/v1/platform/sandbox/enter',{});expect(r.status).toBe(200);await p.context().storageState({path:'.cache/ui-audit-store-auth.json'});}
 const routes=(process.argv.find(a=>a.startsWith('--only='))?.slice(7).split(',')??['customers','ingredients','packaging','recipes','products','products/new','categories','subcategories','add-ons','discounts','vouchers','tables','staff','reservations','assets','orders','shifts','cashflow','pos','merchant/settings','settings/security','subscription'])
 for(const path of routes){
  await p.setViewportSize({width:1440,height:960});await p.goto(base+'/'+(path==='staff-roles'?'staff?tab=roles':path));await p.waitForTimeout(500)
  await p.screenshot({path:`${out}/${path.replaceAll('/','-')}-page.png`});console.log('PAGE',path,await p.url());
  try{await close()}catch{}
  const main=p.locator('.materialize-page');const all=await main.getByRole('button').evaluateAll(bs=>bs.filter(b=>b.getClientRects().length&&!b.disabled).map(b=>b.getAttribute('aria-label')||b.innerText.trim()))
  const names=[...new Set(all)].filter(n=>/^(Tambah|Ubah|Detail|Pengaturan|Kelola|Atur|Lihat|Riwayat|Bantuan|Reset|Hapus|Arsipkan|Catat|Buka|Tutup shift|Pratinjau|Mutasi|Pulihkan|Tinjau|Undang|Audit|Lihat & unduh QR|Pratinjau|Preview)/i.test(n)).slice(0,12)
  for(const name of names){
   try{
    await p.setViewportSize({width:1440,height:960});await p.waitForTimeout(350);
    await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$pinia._s.get('preferences').theme='light');
    console.log('OPEN',path,name);
    const target=main.getByRole('button',{name,exact:true}).filter({visible:true}).first();if(!await target.isEnabled())continue;await target.click({timeout:4000});await p.waitForTimeout(300)
    const dialog=p.getByRole('dialog').filter({visible:true}).last();if(!await dialog.count())continue
    const title=await dialog.locator('h2,.v-card-title').first().innerText({timeout:1000}).catch(()=>name)
    const key=path.replaceAll('/','-')+'-'+cases.filter(c=>c.path===path).length
    for(const theme of ['light','dark'])for(const width of [1440,390,768]){
      await p.setViewportSize({width,height:960});await p.evaluate(t=>{document.querySelector('#app').__vue_app__.config.globalProperties.$pinia._s.get('preferences').theme=t},theme)
      await p.waitForTimeout(180);expect(await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth)).toBeLessThanOrEqual(1)
      await p.screenshot({animations:'disabled',path:`${out}/${key}-${width}-${theme}.png`})
      const lastButton=dialog.getByRole('button').last();if(await lastButton.count())await lastButton.scrollIntoViewIfNeeded()
    }
    cases.push({path,trigger:name,title,key});await close();await p.setViewportSize({width:1440,height:960});await p.waitForTimeout(300)
   }catch(e){issues.push({path,trigger:name,error:String(e).slice(0,600)});try{await close()}catch{} }
  }
  console.log(path,':',cases.filter(c=>c.path===path).length,'dialogs;',names.length,'triggers')
 }
 const prior=await readFile(out+'/store-inventory.json','utf8').then(JSON.parse).catch(()=>({cases:[],issues:[],errors:[]}));
 await writeFile(out+'/store-inventory.json',JSON.stringify({account:'dian.puspita@rejify.test',cases:[...prior.cases.filter(c=>!routes.includes(c.path)),...cases],issues:[...prior.issues.filter(c=>!routes.includes(c.path)),...issues],errors:[...prior.errors,...errors]},null,2))
 console.log('AUDIT',cases.length,'dialogs;',issues.length,'issues;',errors.length,'runtime errors')
 expect(issues).toEqual([]);expect(errors).toEqual([])
}finally{await browser.close()}
