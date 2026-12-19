// Read-only live checks; never submits checkout or creates orders.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const manifest = JSON.parse(fs.readFileSync(path.join(__dirname, '../content/product-photos-20261219/manifest.json')));
(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  let checks = 0;
  try {
    for (const host of process.argv.slice(2)) {
      const page = await browser.newPage();
      await page.route('**/*', route => /wc-ajax=checkout/.test(route.request().url()) ? route.abort() : route.continue());
      page.setDefaultTimeout(20000);
      for (const width of [390, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const row of manifest.items) {
          const response = await page.goto(`${host}/product/${row.slug || row.sku}/`, { waitUntil: 'domcontentloaded' });
          assert.equal(response.status(), 200);
          const detail = page.locator('.product-detail-page:visible');
          await detail.waitFor();
          await detail.locator('[data-product-main-image]').evaluate(img => img.decode());
          assert.equal(await detail.locator('[data-product-gallery-image]').count(), row.images.length);
          if (!row.key.startsWith('cacao-')) {
            assert.equal(await detail.locator('.product-detail-price').count(), 0);
            assert.match(await detail.locator('.product-detail-buy').innerText(), /Нет в наличии/);
            assert.equal(await detail.locator('.single_add_to_cart_button').count(), 0);
          } else {
            assert.match(await detail.locator('.product-detail-price').innerText(), row.key === 'cacao-100' ? /520/ : /840/);
          }
          if (row.key === 'dragee-milk') assert.match(await detail.locator('.product-detail-accordions').innerText(), /5,5/);
          for (const thumb of await detail.locator('[data-product-gallery-image]').all()) {
            await thumb.click();
            const size = await detail.locator('[data-product-main-image]').evaluate(async img => { await img.decode(); return { w:img.naturalWidth,h:img.naturalHeight }; });
            assert(size.h > size.w && Math.abs(size.w/size.h-.8)<.01, 'Every gallery image must be portrait 4:5');
          }
          await detail.locator('[data-product-gallery-image]').first().click();
          await detail.locator('[data-product-main-image]').evaluate(img => img.decode());
          if (width === 390 || row.key === 'cacao-100') await page.screenshot({animations:'disabled',path: '/private/tmp/theobroma-photos-20261219/' + new URL(host).hostname + '-' + row.key + '-' + width + '.png'});
          assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
          checks++;
        }
      }
      for (const width of [320, 390, 768, 1024, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto(`${host}/catalog/?product_group=dragee`, { waitUntil: 'domcontentloaded' });
        await page.evaluate(() => document.fonts.ready);
        const boxes = await page.locator('.catalog-filters a').evaluateAll(as => as.map(a => { const r = a.getBoundingClientRect(); return { x:r.x,y:r.y,right:r.right,bottom:r.bottom }; }));
        assert.equal(boxes.length, 7);
        boxes.forEach((a,i) => { assert(a.x >= 0 && a.right <= width + 1); boxes.slice(i+1).forEach(b => assert(!(a.x < b.right - 1 && a.right > b.x + 1 && a.y < b.bottom - 1 && a.bottom > b.y + 1), 'category tabs overlap')); });
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        checks++;
      }
      for (const [category, count] of [['dragee',2],['gift-packaging',2],['cacao',3]]) {
        await page.goto(`${host}/catalog/?product_group=${category}`, { waitUntil:'domcontentloaded' });
        const cards = page.locator('ul.products .home-product-card');
        assert.equal(await cards.count(), count);
        if (category !== 'cacao') for (const card of await cards.all()) {
          assert.equal((await card.locator('.home-product-card__price').innerText()).trim(), '');
          assert.equal((await card.locator('.home-product-card__button').innerText()).trim(), 'Нет в наличии');
          assert.equal(await card.locator('.ajax_add_to_cart').count(), 0);
        }
        checks++;
      }
      console.log(`${host}: 8 product pages + 5 category layouts + 3 category inventories passed`);
      await page.close();
    }
    console.log(`Passed ${checks} live scenarios`);
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
