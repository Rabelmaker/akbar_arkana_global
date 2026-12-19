import {chromium,expect} from '@playwright/test'
const browser=await chromium.launch({channel:'chrome'})
try {
for(const width of [390,768,1440]) for(const theme of ['light','dark']) for(const locale of ['id','en']) {
 const p=await browser.newPage({viewport:{width,height:960}}),errors=[],calls=[]
 p.on('pageerror',e=>errors.push(e.message))
 await p.addInitScript(({theme,locale})=>{localStorage.setItem('kasiraja.theme',theme);localStorage.setItem('kasiraja.locale',locale)},{theme,locale})
 await p.route('**/api/**',async route=>{
  const path=new URL(route.request().url()).pathname
  if(path.endsWith('/sandbox')||path.endsWith('/sandbox/enter'))calls.push(path)
  const json=path.endsWith('/session')?{id:9,name:'Marketing Fixture',email:'marketing@example.test',account_type:'marketing'}:path.endsWith('/referral')?{code:'RJMARKETINGTEST',url:'http://kasiraja2.test/register?ref=RJMARKETINGTEST',referred:3,commissions:[{status:'pending',amount_minor:4500000}]}:path.endsWith('/merchant-context')?{merchants:[],permissions:[],account_type:'marketing'}:{}
  await route.fulfill({json})
 })
 await p.goto('http://kasiraja2.test/login')
 await p.waitForSelector('input[name=email]')
 await p.evaluate(()=>document.querySelector('#app').__vue_app__.config.globalProperties.$router.push('/marketing'))
 await expect(p.getByText('RJMARKETINGTEST',{exact:true})).toBeVisible()
 await expect(p.getByText('pending',{exact:true})).toBeVisible()
 expect(await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth)).toBeLessThanOrEqual(1)
 if(locale==='id'&&[390,1440].includes(width))await p.screenshot({path:`docs/screenshots/rejify/marketing-${width}-${theme}.png`,fullPage:true})
 await p.route('**/dashboard',r=>r.fulfill({contentType:'text/html',body:'<h1>Demo fixture</h1>'}))
 await p.getByRole('button',{name:locale==='id'?'Masuk demo':'Enter demo',exact:true}).click()
 await expect(p.getByRole('heading',{name:'Demo fixture'})).toBeVisible()
 expect(calls).toEqual(['/api/v1/platform/sandbox','/api/v1/platform/sandbox/enter'])
 expect(errors).toEqual([])
 await p.close()
}
console.log('PASS marketing referral, commissions and isolated demo entry; 390/768/1440, ID/EN, light/dark')
} finally {await browser.close()}
