// Own browser cart only. Never submit checkout or call a payment API.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium, webkit, devices } = require('playwright');
const base = (process.env.BASE_URL || 'https://theobroma.uit-dev.ru').replace(/\/$/, '');
const engines = process.env.ENGINE ? [process.env.ENGINE] : ['webkit', 'chromium'];

(async () => {
  let checks = 0;
  for (const engine of engines) {
    const browser = await ({ chromium, webkit }[engine]).launch(engine === 'chromium' ? { channel: 'chrome', headless: true } : { headless: true });
    try {
      for (const width of (process.env.MOBILE_ONLY ? [390] : [390, 1280])) {
        console.log(engine, width, 'starting');
        const context = await browser.newContext(width === 390 ? { ...devices['iPhone 13'] } : { viewport: { width, height: 900 } });
        const page = await context.newPage();
        let release, updateDone, pending = false, config;
        const held = new Promise(resolve => { release = resolve; });
        const finished = new Promise(resolve => { updateDone = resolve; });
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
          const request = route.request();
          if (request.method() === 'POST' && new URL(request.url()).searchParams.get('wc-ajax') === 'checkout') return route.abort();
          if (process.env.CHECKOUT_MODAL_JS && new URL(request.url()).pathname.endsWith('/commerce-modals.js')) {
            return route.fulfill({ contentType: 'application/javascript', body: fs.readFileSync(process.env.CHECKOUT_MODAL_JS, 'utf8') });
          }
          return route.continue();
        });
        try {
          await page.goto(base + '/', { waitUntil: 'domcontentloaded' });
          config = await page.evaluate(() => ({ ajaxUrl: window.theobromaCommerce.ajaxUrl, nonce: window.theobromaCommerce.nonce }));
          await page.locator('a[href="/?add-to-cart=76"]').first().click();
          await page.locator('#billing_first_name').waitFor();
          for (const [key, value] of Object.entries({ first_name: 'Техническая', last_name: 'Проверка', phone: '+79990000001', email: 'modal-qa@example.invalid' })) {
            await page.locator('#billing_' + key).fill(value);
          }
          await page.locator('.checkout-step-next').click();
          // Finish the contacts-triggered Woo review before holding a separate
          // cart mutation; otherwise its unrelated fragment can replace the opener.
          await page.evaluate(() => new Promise(resolve => {
            window.jQuery(document.body).one('updated_checkout.modalClosureQA', resolve);
            window.jQuery(document.body).trigger('update_checkout');
          }));
          if (await page.locator('form.checkout').getAttribute('data-checkout-step') === '0') {
            await page.locator('.checkout-step-next').click();
          }
          await page.locator('[data-delivery-open="cdek"]').waitFor({ state: 'visible' });
          const entered = new Promise(resolve => {
            page.route('**/admin-ajax.php', async route => {
              if (new URLSearchParams(route.request().postData() || '').get('action') === 'theobroma_cart_update') {
                pending = true;
                resolve();
                await held;
                await route.continue();
              } else await route.fallback();
            });
          });
          page.on('response', response => {
            if (new URLSearchParams(response.request().postData() || '').get('action') === 'theobroma_cart_update') updateDone();
          });
          await page.locator('[data-cart-quantity="2"]').first().click();
          await entered;
          const opener = page.locator('[data-delivery-open="cdek"]');
          await opener.scrollIntoViewIfNeeded();
          const box = await opener.boundingBox();
          if (width === 390) await page.touchscreen.tap(box.x + box.width / 2, box.y + box.height / 2);
          else await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
          assert(await page.locator('#commerce-modal').isVisible(), 'Tap inside a busy checkout must not close the cart'); checks++;
          release();
          await finished;
          await page.waitForFunction(() => !document.querySelector('.commerce-modal-content').classList.contains('is-updating'));
          assert.equal(await page.locator('#billing_first_name').inputValue(), 'Техническая'); checks++;
          await opener.click();
          await page.locator('[data-delivery-dialog][open]').waitFor();
          await page.keyboard.press('Escape');
          assert.equal(await page.locator('[data-delivery-dialog][open]').count(), 0, 'Escape closes the delivery dialog'); checks++;
          assert(await page.locator('#commerce-modal').isVisible(), 'Escape in delivery must preserve the underlying cart'); checks++;
          assert.equal(await page.locator('#billing_email').inputValue(), 'modal-qa@example.invalid'); checks++;
          await opener.click();
          await page.locator('[data-delivery-close]').click();
          assert(await page.locator('#commerce-modal').isVisible(), 'Delivery close button preserves cart'); checks++;
          if (width === 1280) await page.mouse.click(1, 400);
          else await page.locator('.commerce-modal-close').click();
          assert(!(await page.locator('#commerce-modal').isVisible()), 'Explicit close / outside backdrop still closes cart'); checks++;
          assert.deepEqual(errors, []); checks++;
          console.log(engine, width, 'passed');
        } finally {
          release();
          if (pending) await Promise.race([finished, new Promise(resolve => setTimeout(resolve, 3000))]);
          if (config) {
            const response = await context.request.post(config.ajaxUrl, { form: { nonce: config.nonce, action: 'theobroma_cart_update', cart_key: '', quantity: '0', clear: '1' } });
            const result = await response.json();
            assert(result.success && result.data.count === 0, 'Own QA cart cleaned');
          }
          await context.close();
        }
      }
    } finally { await browser.close(); }
  }
  console.log(JSON.stringify({ checks, result: 'busy checkout and nested delivery closing verified; no orders or payments created' }));
})().catch(error => { console.error(error.message); process.exit(1); });
