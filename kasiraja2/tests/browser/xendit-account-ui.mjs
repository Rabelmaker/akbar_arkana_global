import {chromium,expect} from '@playwright/test';
const browser=await chromium.launch({channel:'chrome'}),p=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[];
let account=null,ready=true,attempts=0,refreshes=0;
p.on('pageerror',e=>errors.push(e.message));
await p.route('**/api/**',async route=>{
 const path=new URL(route.request().url()).pathname;
 if(path==='/api/v1/billing/account'){
  const data=route.request().postDataJSON();expect(data.entity_type).toBe('CORPORATION');expect(data.consent).toBe(true);attempts++;
  if(attempts===1)return route.fulfill({status:503,json:{message:'Koneksi uji belum tersedia. Coba lagi.'}});
  account={business_id:'test-account-fixture',status:'LIVE'};return route.fulfill({json:account});
 }
 if(path==='/api/v1/billing/account/refresh'){refreshes++;return route.fulfill({json:{}})}
 const json=path.endsWith('/billing')?{sandbox:false,mode:'test',gateway_ready:ready,account,plans:[],payments:[],entitlements:{active:true,subscription:{name:'Pro',status:'active',ends_at:'2027-01-31 00:00:00'}}}:path.endsWith('/session')?{id:1,name:'Admin Uji',email:'admin@fixture.test'}:path.endsWith('/merchant-context')?{merchants:[{id:1,name:'Toko Uji',tenant_id:1,timezone:'Asia/Jakarta'}],active_merchant_id:1,owns_active_tenant:true,permissions:[]}:{};
 return route.fulfill({json});
});
try{
 await p.goto('http://kasiraja2.test/login');await p.waitForSelector('input[name=email]');await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push('/subscription'));
 const card=p.getByTestId('gateway-account');const connect=card.getByRole('button',{name:'Hubungkan akun Xendit',exact:true});await expect(connect).toBeDisabled();await card.getByRole('checkbox').check();await connect.click();await expect(card.getByRole('alert')).toContainText('Koneksi uji');await expect(card.getByRole('checkbox')).toBeChecked();await connect.click();await expect(card.getByText('Akun uji siap',{exact:true})).toBeVisible();
 await card.getByRole('button',{name:'Periksa status akun',exact:true}).click();await expect.poll(()=>refreshes).toBe(1);
 for(const locale of ['id','en'])for(const theme of ['light','dark'])for(const width of [390,768,1440]){await p.setViewportSize({width,height:1000});await p.evaluate(({theme,locale})=>{const prefs=document.querySelector('#app').__vue_app__.config.globalProperties.$pinia._s.get('preferences');prefs.theme=theme;prefs.locale=locale},{theme,locale});await card.scrollIntoViewIfNeeded();await p.waitForTimeout(150);expect(await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth)).toBeLessThanOrEqual(1);await p.screenshot({path:`docs/screenshots/rejify/xendit-account-${width}-${theme}-${locale}.png`})}
 ready=false;await p.goto('http://kasiraja2.test/login');await p.waitForSelector('input[name=email]');await p.evaluate(()=>{const app=document.querySelector('#app').__vue_app__.config.globalProperties;app.$pinia._s.get('preferences').locale='id';app.$router.push('/subscription')});await expect(p.getByTestId('gateway-account').getByRole('alert')).toContainText('sedang disiapkan');expect(errors).toEqual([]);console.log('PASS Xendit test connection, consent, inline failure/retry, status, twelve layouts and unconfigured state');
}finally{await browser.close()}
