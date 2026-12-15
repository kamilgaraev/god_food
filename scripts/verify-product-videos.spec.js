const assert=require('node:assert/strict');
const {chromium,webkit}=require('playwright');
const url=process.env.PRODUCT_VIDEO_URL;
if(!url)throw new Error('PRODUCT_VIDEO_URL must point to a DEV fixture with two photos and two videos');
(async()=>{
 const browser=await (process.env.WEBKIT_EXECUTABLE?webkit:chromium).launch(process.env.WEBKIT_EXECUTABLE?{headless:true,executablePath:process.env.WEBKIT_EXECUTABLE}:{channel:'chrome',headless:true});
 let scenarios=0;
 try{
  const page=await browser.newPage();
  await page.route('**/*',r=>/(^|\.)yandex\.ru$/.test(new URL(r.request().url()).hostname)?r.fulfill({status:200,contentType:'application/javascript',body:''}):r.continue());
  const errors=[];page.on('pageerror',e=>errors.push(e.message));
  for(const width of [390,768,1440]){
   await page.setViewportSize({width,height:1000});
   const mediaRequests=[];const track=r=>{if(/\.mp4(?:\?|$)/.test(r.url()))mediaRequests.push(r.url());};page.on('request',track);
   await page.goto(url,{waitUntil:'domcontentloaded'});
   const root=page.locator('.product-detail-page:visible');await root.waitFor();
   assert.equal(await root.locator('[data-product-gallery-video]').count(),2);
   assert.equal(mediaRequests.length,0,'videos must not download before selection');page.off('request',track);
   const video=root.locator('[data-product-video]');
   const frameBefore=await root.locator('.product-detail-image').boundingBox();
   await root.locator('[data-product-gallery-video]').first().click();
   await page.waitForFunction(()=>{const v=document.querySelector('.commerce-modal-product video');return v && !v.paused && v.currentTime>.1;});
   assert(await video.evaluate(v=>v.controls && v.playsInline));
   assert(await root.locator('[data-product-image-zoom]').isHidden());
   assert.equal(await root.locator('[data-product-gallery-video][aria-pressed="true"]').count(),1);
   const framePlaying=await root.locator('.product-detail-image').boundingBox();assert(Math.abs(frameBefore.height-framePlaying.height)<1);
   await video.evaluate(v=>v.pause());assert(await video.evaluate(v=>v.paused));
   await video.evaluate(v=>v.play());
   await root.locator('[data-product-gallery-video]').nth(1).click();
   await page.waitForFunction(()=>document.querySelector('.commerce-modal-product video')?.currentTime>.1);
   await root.locator('[data-product-gallery-image]').last().click();
   assert(await video.isHidden());assert(await video.evaluate(v=>v.paused && !v.hasAttribute('src')));
   assert(await root.locator('[data-product-image-zoom]').isVisible());
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   if(width===390){
    await page.route('**/*.mp4',r=>r.abort('failed'));
    await root.locator('[data-product-gallery-video]').first().click();
    await root.locator('[data-product-video-retry]').waitFor({state:'visible'});
    assert.match(await root.locator('[data-product-video-state]').innerText(),/Не удалось/);
    await page.unroute('**/*.mp4');
    await root.locator('[data-product-video-retry]').click();
    await page.waitForFunction(()=>document.querySelector('.commerce-modal-product video')?.currentTime>.1);
    assert(await root.locator('[data-product-video-state]').isHidden());
    await page.screenshot({path:`/private/tmp/product-video-${process.env.WEBKIT_EXECUTABLE?'webkit':'chrome'}-390.png`});
   }
   scenarios++;
  }
  await page.goto(new URL('/catalog/',url).href);
  const link=page.locator('[data-product-modal-link]').first();await link.evaluate((a,u)=>a.href=u,url);await link.click();
  const root=page.locator('.commerce-modal-product');await root.locator('[data-product-gallery-video]').first().click();
  await page.waitForFunction(()=>document.querySelector('.commerce-modal-product video')?.currentTime>.1);
  const old=await root.locator('video').elementHandle();
  await page.locator('.commerce-modal-close').click();
  await page.locator('#commerce-modal').waitFor({state:'hidden'});
  assert(await old.evaluate(v=>v.paused && !v.hasAttribute('src')),'closing must release detached media');
  assert.deepEqual(errors,[]);
  console.log(`${scenarios} viewport scenarios: photo/video switching, playback, pause, deferred download, error/retry; AJAX modal close/release passed`);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
