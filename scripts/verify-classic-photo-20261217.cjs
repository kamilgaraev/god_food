const assert = require('node:assert/strict');
const {chromium}=require('playwright');
require('node:fs').mkdirSync('/private/tmp/theobroma-classic-portrait-20261217', {recursive:true});
(async()=>{const browser=await chromium.launch({channel:'chrome',headless:true});let checks=0;
try {for(const host of process.argv.slice(2)){const page=await browser.newPage();page.setDefaultTimeout(20000);
await page.route('**/*',r=>/wc-ajax=checkout/.test(r.request().url())?r.abort():r.continue());
for(const width of [390,1440]){await page.setViewportSize({width,height:1000});
let response=await page.goto(host+'/catalog/?product_group=chocolate-sets',{waitUntil:'domcontentloaded'});assert.equal(response.status(),200);
let card=page.locator('.home-product-card').filter({hasText:'Классика'});assert.equal(await card.count(),1);
const img=card.locator('.home-product-card__image img');await img.evaluate(i=>i.decode());assert.match(await img.getAttribute('src'),/classic-portrait-20261217/);
const ratio=await img.evaluate(i=>{const r=i.getBoundingClientRect();return r.width/r.height});assert(Math.abs(ratio-.8)<.01);
assert.match(await card.locator('.home-product-card__price').innerText(),/2\s?200/);await page.screenshot({path:'/private/tmp/theobroma-classic-portrait-20261217/'+new URL(host).hostname+'-catalog-'+width+'.png',animations:'disabled'});checks++;
const url=await card.locator('.home-product-card__image').getAttribute('href');response=await page.goto(url,{waitUntil:'domcontentloaded'});assert.equal(response.status(),200);
const detail=page.locator('.product-detail-page:visible');await detail.waitFor();const image=detail.locator('[data-product-main-image]');const size=await image.evaluate(async i=>{await i.decode();return {w:i.naturalWidth,h:i.naturalHeight,src:i.currentSrc,fit:getComputedStyle(i).objectFit}});assert(Math.abs(size.w/size.h-.8)<.01);assert.match(size.src,/classic-portrait-20261217/);assert.equal(size.fit,'contain');
assert.match(await detail.locator('.product-detail-price').innerText(),/2\s?200/);assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await page.screenshot({path:'/private/tmp/theobroma-classic-portrait-20261217/'+new URL(host).hostname+'-detail-'+width+'.png',animations:'disabled'});checks++;}
await page.close();console.log(host+': passed catalog/detail at 390/1440');}console.log('Passed '+checks+' live checks');}finally{await browser.close()}})().catch(e=>{console.error(e);process.exitCode=1});
