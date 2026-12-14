const assert = require('node:assert/strict');
const { chromium, webkit } = require('playwright');
const fs = require('node:fs');
const host = process.env.THEOBROMA_URL || 'https://theobroma.uit-dev.ru';
const capture = process.env.MEDIA_CAPTURE_DIR;
(async () => {
  const browser = await (process.env.MEDIA_WEBKIT ? webkit : chromium).launch(process.env.MEDIA_WEBKIT ? {headless:true, ...(process.env.MEDIA_WEBKIT_EXECUTABLE ? {executablePath:process.env.MEDIA_WEBKIT_EXECUTABLE} : {})} : {channel:'chrome',headless:true});
  let scenarios = 0;
  try {
    const page = await browser.newPage();
    // Keep repeated UI checks out of analytics; WebKit also blocks its CORS calls.
    await page.route('**/*', route => /(^|\.)yandex\.ru$/.test(new URL(route.request().url()).hostname)
      ? route.fulfill({status:200,contentType:'application/javascript',body:''}) : route.continue());
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    let links;
    for (const width of [320,390,768,1024,1440]) {
      await page.setViewportSize({width,height:1000});
      assert.equal((await page.goto(host + '/media/', {waitUntil:'domcontentloaded'})).status(), 200);
      await page.evaluate(() => document.fonts.ready);
      const cookie = page.getByRole('button',{name:'Понятно',exact:true});
      if(await cookie.isVisible())await cookie.click();
      assert.equal((await page.locator('h1').innerText()).replace(/\s+/g,' '),'МЕДИА О НАС');
      assert.equal(await page.locator('.media-card').count(),12);
      links = await page.locator('.media-grid .media-card-link').evaluateAll(as => as.map(a => a.href));
      for(const img of await page.locator('.media-grid .media-card-image img').all()) { await img.scrollIntoViewIfNeeded(); await img.evaluate(i => i.decode()); }
      const metrics = await page.evaluate(() => ({
        width:document.documentElement.scrollWidth,
        columns:getComputedStyle(document.querySelector('.media-grid')).gridTemplateColumns.split(' ').length,
        cards:[...document.querySelectorAll('.media-grid .media-card')].map(c => {
          const img=c.querySelector('.media-card-image').getBoundingClientRect();const h=c.querySelector('h2');return {ratio:img.width/img.height,border:getComputedStyle(c).borderTopWidth,shadow:getComputedStyle(c).boxShadow,transform:getComputedStyle(h).textTransform,heading:parseFloat(getComputedStyle(h).fontSize),body:parseFloat(getComputedStyle(c.querySelector('.media-card-excerpt')).fontSize),clipped:h.scrollWidth>h.clientWidth+1};
        })
      }));
      assert(metrics.width <= width+1);
      assert.equal(metrics.columns,width<=600?1:width<1200?2:3);
      metrics.cards.forEach(c=>{assert(Math.abs(c.ratio-1.5)<.01);assert.equal(c.border,'0px');assert.equal(c.shadow,'none');assert.equal(c.transform,'none');assert(c.heading>=24 && c.heading<=26);assert(c.body>=14);assert(!c.clipped);});
      if(capture && [390,1440].includes(width)) { await page.evaluate(()=>scrollTo(0,0)); await page.mouse.move(0,0); await page.screenshot({path:`${capture}/media-${width}.png`,fullPage:true}); }
      scenarios++;
    }
    for (const width of [390,1440]) {
      await page.setViewportSize({width,height:1000});
      for(const url of links) {
        assert.equal((await page.goto(url,{waitUntil:'domcontentloaded'})).status(),200);
        await page.evaluate(()=>document.fonts.ready);
        await page.locator('.media-article-cover img').evaluate(i=>i.decode());
        assert.equal(await page.locator('h1').count(),1);
        assert.equal(await page.locator('.media-article-related .media-card').count(),3);
        const m=await page.evaluate(()=>{let cover=document.querySelector('.media-article-cover').getBoundingClientRect();let h=document.querySelector('h1');return {overflow:document.documentElement.scrollWidth>innerWidth+1,hOverflow:h.scrollWidth>h.clientWidth+1,font:parseFloat(getComputedStyle(h).fontSize),ratio:cover.width/cover.height,body:parseFloat(getComputedStyle(document.querySelector('.media-article-copy')).fontSize)};});
        assert(!m.overflow && !m.hOverflow);assert(m.font<=(width<600?30:42));assert(Math.abs(m.ratio-1.5)<.01);assert(m.body>=15);
        const source=page.locator('.media-article-source');
        if(await source.count()) {assert.match(await source.getAttribute('href'),/^https?:\/\//);assert.equal(await source.getAttribute('target'),'_blank');}
        if(capture && url.includes('molochnyy-shokolad-s-klubnikoy')) {for(const img of await page.locator('.media-card-image img').all()){await img.scrollIntoViewIfNeeded();await img.evaluate(i=>i.decode());}await page.evaluate(()=>scrollTo(0,0));await page.screenshot({path:`${capture}/article-${width}.png`,fullPage:true});}
        scenarios++;
      }
    }
    await page.goto(host+'/media/');
    await page.keyboard.press('Tab');
    await page.locator('.media-card-link').first().focus();
    assert.equal(await page.locator('.media-card-link').first().evaluate(a=>getComputedStyle(a.querySelector('.media-card-body')).backgroundColor),'rgb(243, 235, 228)');
    await page.keyboard.press('Enter');
    await page.locator('.media-article').waitFor();
    await page.getByRole('link',{name:'Все материалы',exact:true}).click();
    await page.locator('.media-grid').waitFor();
    await page.emulateMedia({reducedMotion:'reduce'});
    assert.equal(await page.locator('.media-card-image img').first().evaluate(i=>getComputedStyle(i).transitionDuration),'0s');
    assert.deepEqual(errors,[]);
    console.log(`${host}: ${scenarios} responsive page scenarios + keyboard navigation + reduced motion; no page errors`);
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
