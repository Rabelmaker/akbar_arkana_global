import {chromium,expect} from '@playwright/test';
import {spawnSync} from 'node:child_process';
import {mkdir,writeFile} from 'node:fs/promises';
const base=process.argv.find(a=>a.startsWith('--base='))?.slice(7)??'http://kasiraja2.test';
const suffix=base.startsWith('https')?'staging':'local';
const out='docs/screenshots/rejify/two-factor';await mkdir(out,{recursive:true});
const browser=await chromium.launch({channel:'chrome'});
const p=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[];
p.on('pageerror',e=>errors.push(e.message));
let started=false;
async function api(path,body,method=body?'POST':'GET'){
 return p.evaluate(async({path,body,method})=>{
  const send=()=>fetch(path,{method,headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]')?.content??''},body:body?JSON.stringify(body):undefined});
  let r=await send();if(r.status===419){const fresh=await fetch('/session/csrf',{headers:{Accept:'application/json'}}).then(r=>r.json());document.querySelector('meta[name=csrf-token]').content=fresh.csrf_token;r=await send()}
  return {status:r.status,data:await r.json().catch(()=>({}))};
 },{path,body,method});
}
async function login(){await p.goto(base+'/login');await p.locator('input[name=email]').fill('dian.puspita@rejify.test');await p.locator('input[name=password]').fill('CobaRejify2026!');await p.locator('button[type=submit]').click();await p.waitForURL(u=>u.pathname!='/login')}
const card=()=>p.getByTestId('account-two-factor');const dialog=()=>p.getByRole('dialog').filter({visible:true}).last();
async function password(value='CobaRejify2026!'){await dialog().getByLabel('Konfirmasi kata sandi',{exact:true}).fill(value);await dialog().getByRole('button',{name:'Lanjutkan',exact:true}).click()}
function otp(key){const r=spawnSync('cmd.exe',['/d','/s','/c','herd php tests/browser/account-two-factor-otp.php'],{input:key,encoding:'utf8'});if(r.status!==0)throw Error('OTP helper failed');const value=r.stdout.trim();if(!/^\d{6}$/.test(value))throw Error('OTP helper returned invalid format');return value}
try{
 await login();await p.goto(base+'/settings/profile');await expect(card().getByRole('button',{name:'Aktifkan 2FA',exact:true})).toBeVisible();
 const initial=await api('/api/v1/account/security');expect(initial.status).toBe(200);expect(initial.data.enabled||initial.data.pending).toBe(false);
 await card().getByRole('button',{name:'Aktifkan 2FA',exact:true}).click();await password('incorrect-password');await expect(dialog().getByRole('alert')).toBeVisible();started=true;await password();
 const originalKey=await dialog().locator('code').innerText();started=true;await expect(dialog().locator('.qr-code svg')).toBeVisible();
 await p.screenshot({path:`${out}/${suffix}-setup-masked.png`,mask:[dialog().locator('code'),dialog().locator('.qr-code')]});
 await dialog().getByRole('button',{name:'Batal',exact:true}).click();await expect(card().getByText('Menunggu konfirmasi',{exact:true})).toBeVisible();
 await card().getByRole('button',{name:'Lanjutkan pengaturan',exact:true}).click();await password();const resumedKey=await dialog().locator('code').innerText();expect(resumedKey===originalKey).toBe(true);
 await dialog().getByLabel('Kode verifikasi',{exact:true}).fill(otp(resumedKey));await dialog().getByRole('button',{name:'Verifikasi dan aktifkan',exact:true}).click();await expect(dialog().locator('.recovery-grid code')).toHaveCount(8);const oldCodes=await dialog().locator('.recovery-grid code').allTextContents();
 await dialog().getByRole('button',{name:'Buat kode pemulihan baru',exact:true}).click();await password();await expect(dialog().locator('.recovery-grid code')).toHaveCount(8);const codes=await dialog().locator('.recovery-grid code').allTextContents();expect(codes[0]!==oldCodes[0]).toBe(true);await dialog().getByRole('button',{name:'Kode sudah disimpan',exact:true}).click();await expect(card().getByText('Aktif',{exact:true})).toBeVisible();
 for(const locale of ['id','en'])for(const width of [390,768,1440])for(const theme of ['light','dark']){await p.setViewportSize({width,height:1000});await p.evaluate(({theme,locale})=>{const prefs=document.querySelector('#app').__vue_app__.config.globalProperties.$pinia._s.get('preferences');prefs.theme=theme;prefs.locale=locale},{theme,locale});await card().scrollIntoViewIfNeeded();await p.waitForTimeout(180);expect(await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth)).toBeLessThanOrEqual(1);await p.screenshot({path:`${out}/${suffix}-enabled-${width}-${theme}-${locale}.png`})}
 await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$pinia._s.get('preferences').locale='id');await p.setViewportSize({width:1440,height:1000});await api('/logout',{});await login();expect(new URL(p.url()).pathname).toBe('/two-factor-challenge');await p.getByRole('button',{name:'Gunakan kode pemulihan',exact:true}).click();await p.locator('input[name=recovery_code]').fill(codes[0]);await p.locator('button[type=submit]').click();await p.waitForURL(u=>u.pathname!='/two-factor-challenge');await p.goto(base+'/settings/profile');
 await card().getByRole('button',{name:'Nonaktifkan 2FA',exact:true}).click();await dialog().getByLabel('Konfirmasi kata sandi',{exact:true}).fill('CobaRejify2026!');await dialog().getByRole('button',{name:'Nonaktifkan 2FA',exact:true}).click();await expect(card().getByText('Belum aktif',{exact:true})).toBeVisible();started=false;
 await api('/logout',{});await login();expect(new URL(p.url()).pathname).not.toBe('/two-factor-challenge');expect(errors).toEqual([]);
 await writeFile(`docs/evidence/staging/two-factor-${suffix}.json`,JSON.stringify({base,passed:true,checks:['password validation','QR setup','pending setup cancellation and resume','TOTP confirmation','recovery code regeneration','recovery login','self disable','password-only login after disable'],viewports:[390,768,1440],themes:['light','dark'],locales:['id','en'],runtimeErrors:errors},null,2));
 console.log('PASS optional 2FA profile lifecycle and twelve viewport/theme/language combinations:',suffix);
}finally{
 if(started){try{const r=await api('/user/confirm-password',{password:'CobaRejify2026!'});if(r.status===201||r.status===200){await api('/user/two-factor-authentication',undefined,'DELETE')}}catch{}}
 await browser.close();
}
