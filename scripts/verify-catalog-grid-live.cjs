const assert = require('node:assert/strict');
const {chromium,webkit} = require('playwright');
const host=process.env.THEOBROMA_URL || 'https://theobroma.uit-dev.ru';
(async()=>{
 const browser=await (process.env.WEBKIT_EXECUTABLE?webkit:chromium).launch(process.env.WEBKIT_EXECUTABLE?{headless:true,executablePath:process.env.WEBKIT_EXECUTABLE}:{channel:'chrome',headless:true});
 let scenarios=0;
 try {
  const page=await browser.newPage();
  await page.route('**/*',r=>/(^|\.)yandex\.ru$/.test(new URL(r.request().url()).hostname)?r.fulfill({status:200,contentType:'application/javascript',body:''}):r.continue());
  await page.goto(`${host}/catalog/`);
  const groups=await page.locator('.catalog-filters a').evaluateAll(as=>as.map(a=>({url:a.href,group:a.textContent.trim()})));
  assert.equal(groups.length,7);
  for(const width of [320,390,768,1024,1200,1512,1920]) {
   await page.setViewportSize({width,height:1000});
   for(const {url,group} of groups) {
    assert.equal((await page.goto(url,{waitUntil:'domcontentloaded'})).status(),200);
    await page.evaluate(()=>document.fonts.ready);
    const m=await page.locator('ul.products.home-product-grid').evaluate(ul=>{
     const b=ul.getBoundingClientRect();const s=getComputedStyle(ul);return {x:b.x,width:b.width,columns:s.gridTemplateColumns.split(' ').length,gap:parseFloat(s.columnGap),before:getComputedStyle(ul,'::before').display,after:getComputedStyle(ul,'::after').display,overflow:document.documentElement.scrollWidth>innerWidth+1,cards:[...ul.children].filter(c=>c.matches('li.product')).map(c=>{const r=c.getBoundingClientRect();return {x:r.x,y:r.y,w:r.width}})};
    });
    assert.equal(m.before,'none',`${width}/${group}: Woo before must not reserve a grid slot`);
    assert.equal(m.after,'none',`${width}/${group}: Woo after must not reserve a grid slot`);
    assert(m.cards.length>0);assert(!m.overflow);
    assert(Math.abs(m.cards[0].x-m.x)<1,`${width}/${group}: first card starts in the first column`);
    const cardWidth=(m.width-(m.columns-1)*m.gap)/m.columns;
    m.cards.forEach((card,i)=>{
     const column=i % m.columns;
     assert(Math.abs(card.x-(m.x+column*(cardWidth+m.gap)))<1,`${width}/${group}: card ${i+1} must fill consecutive columns`);
     assert(Math.abs(card.w-cardWidth)<1);
     if(column)assert(Math.abs(card.y-m.cards[i-column].y)<1,`${width}/${group}: row cards must align`);
     else if(i)assert(card.y>m.cards[i-1].y);
    });
    scenarios++;
   }
  }
  // AJAX navigation must retain the same alignment, not just full-page loads.
  await page.goto(`${host}/catalog/?product_group=chocolate-100g`);
  await page.locator('.catalog-filters a[href*="product_group=cacao"]').click();
  await page.waitForFunction(()=>document.querySelector('.catalog-page').classList.contains('catalog-group-cacao'));
  assert(await page.locator('ul.products.home-product-grid').evaluate(ul=>Math.abs(ul.firstElementChild.getBoundingClientRect().x-ul.getBoundingClientRect().x)<1));
  console.log(`${host}: ${scenarios} category/viewport grids and AJAX switching passed`);
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
