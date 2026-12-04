import {chromium,expect} from '@playwright/test';
import {mkdir} from 'node:fs/promises';
const browser=await chromium.launch({channel:'chrome'});
await mkdir('docs/screenshots/platform-saas',{recursive:true});
try {
 for(const width of [390,768,1440]) {
  const page=await browser.newPage({viewport:{width,height:1000}});
  for(const path of ['/','/pricing']) {
   await page.goto('http://kasiraja2.test'+path);
   await expect(page.locator('h1')).toBeVisible();
   await expect(page.locator('link[rel="canonical"]')).toHaveCount(1);
   await expect(page.locator('meta[property="og:title"]')).toHaveCount(1);
   await expect(page.locator('script[type="application/ld+json"]')).toHaveCount(1);
   expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
   await page.screenshot({path:`docs/screenshots/platform-saas/public-${path==='/'?'home':'pricing'}-${width}.png`,fullPage:true});
  }
  await page.close();
 }
 const page=await browser.newPage();
 const robots=await (await page.request.get('http://kasiraja2.test/robots.txt')).text();
 expect(robots).toContain('Disallow: /menu/');expect(robots).toContain('/sitemap.xml');
 const sitemap=await (await page.request.get('http://kasiraja2.test/sitemap.xml')).text();expect(sitemap).toContain('/pricing');expect(sitemap).not.toContain('/menu/');
 await page.goto('http://kasiraja2.test/menu/'+('b'.repeat(64)));await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content',/noindex/);
 console.log('PASS: server-rendered public pages and SEO, responsive 390/768/1440, dynamic robots/sitemap, private noindex.');
} finally {await browser.close();}
