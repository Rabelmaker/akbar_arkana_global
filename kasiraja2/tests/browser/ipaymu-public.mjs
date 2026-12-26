import { chromium, expect } from '@playwright/test';
import { mkdir } from 'node:fs/promises';
const browser = await chromium.launch({channel:'chrome'});
const dir = 'docs/evidence/ipaymu';
await mkdir(dir,{recursive:true});
try {
    for (const [env,base] of Object.entries({local:'http://kasiraja2.test',staging:'https://rejify.akbararkana.com'})) {
        const page = await browser.newPage();
        await page.goto(base);
        const paths = ['faq','refund','syarat-ketentuan','kontak'];
        for(const slug of paths) await expect(page.locator('footer a[href="/'+slug+'"]')).toBeVisible();
        for(const slug of paths) {
            const response = await page.goto(base+'/'+slug);
            expect(response.status()).toBe(200);
            await expect(page.locator('main a[href="mailto:admin@akbararkana.com"]')).toBeVisible();
            for(const width of [390,768,1440]) {
                await page.setViewportSize({width,height:860});
                expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
            }
            await page.screenshot({path:dir+'/'+env+'-'+slug+'.png',fullPage:true});
            console.log(env,slug,response.status());
        }
        const invalid = await page.request.post(base+'/api/v1/gateway/ipaymu',{data:{status_code:1},headers:{Accept:'application/json'}});
        console.log(env,'invalid callback',invalid.status());
        expect(invalid.status()).toBe(401);
        await page.close();
    }
} finally { await browser.close(); }
