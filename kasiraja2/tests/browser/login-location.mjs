import { chromium, expect } from '@playwright/test'

const origin = 'http://kasiraja2.test'
const browser = await chromium.launch({channel:'chrome',args:['--unsafely-treat-insecure-origin-as-secure='+origin]})
try {
  for (const mode of ['off','denied','allowed']) {
    const page = await browser.newPage({
      permissions: mode === 'denied' ? [] : ['geolocation'],
      geolocation: {latitude:-6.2,longitude:106.8,accuracy:50}
    })
    await page.route(origin+'/login', async route => {
      if (route.request().method()==='GET') return route.continue()
      await route.fulfill({status:422,json:{message:'Fixture'}})
    })
    await page.goto(origin+'/login')
    await page.locator('input[name=email]').fill('fixture@example.test')
    await page.locator('input[name=password]').fill('synthetic-value')
    if (mode !== 'off') await page.locator('input[type=checkbox]').first().check({force:true})
    const request = page.waitForRequest(r=>r.method()==='POST' && r.url()===origin+'/login',{timeout:10000})
    await page.locator('button[type=submit]').click()
    const data = (await request).postDataJSON()
    if (mode === 'allowed') expect(data).toMatchObject({share_location:true,lat:-6.2,lng:106.8,accuracy:50})
    else for (const key of ['lat','lng','accuracy','share_location']) expect(data).not.toHaveProperty(key)
    console.log('PASS location',mode)
    await page.close()
  }
} finally { await browser.close() }
