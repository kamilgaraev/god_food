const assert=require('node:assert/strict');const fs=require('node:fs');const {chromium,webkit}=require('playwright');
const host=process.env.TGS_HOST||'https://theobroma.uit-dev.ru';const out='/private/tmp/theobroma-gift-sets-20261221';fs.mkdirSync(out,{recursive:true});
const catalog=host+'/product-category/chocolate-sets/';
(async()=>{let checks=0;for(const [engine,type]of [['chromium',chromium],['webkit',webkit]].filter(([name])=>!process.env.TGS_BROWSER||process.env.TGS_BROWSER===name)){const browser=await type.launch(engine==='chromium'?{channel:'chrome',headless:true}:{headless:true,...(process.env.TGS_WEBKIT_PATH?{executablePath:process.env.TGS_WEBKIT_PATH}:{})});try{
 for(const width of [390,1440]){const context=await browser.newContext({viewport:{width,height:844}});const page=await context.newPage();page.setDefaultTimeout(20000);const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto(catalog,{waitUntil:'domcontentloaded'});const d=page.locator('#tgs-dialog');
 for(const [id,rows,price]of [[745,5,3100],[747,3,2100],[749,5,null],[751,3,1100]]){
  const trigger=page.locator(`[data-tgs-open="${id}"]`).first();assert.equal((await trigger.innerText()).trim(),'В корзину');await trigger.click();await d.locator('.tgs-row').first().waitFor();assert.equal(await d.locator('.tgs-row').count(),rows);assert.equal(await d.locator('[data-tgs-add]').isDisabled(),price===null);assert(!(await d.innerText()).includes('Мы подобрали для вас'));
  assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));await d.locator('.tgs-row').last().scrollIntoViewIfNeeded();assert(await d.locator('.tgs-row').last().isVisible());assert(await d.locator('[data-tgs-add]').isVisible());
  if(id===745){
   const quantity=d.locator('[name="tgs_quantity"]'),sum=d.locator('.tgs-purchase-total>strong');
   const minus=d.locator('[data-tgs-step="-1"]'),plus=d.locator('[data-tgs-step="1"]');
   assert(await minus.isDisabled());
   await plus.click();assert.equal(await quantity.inputValue(),'2');assert.match(await sum.innerText(),/6\s?200/);
   await minus.click();assert.equal(await quantity.inputValue(),'1');
   await quantity.fill('999');assert(await plus.isDisabled());
   await quantity.fill('');assert(await d.locator('[data-tgs-add]').isDisabled());
   await quantity.pressSequentially('12');assert.match(await sum.innerText(),/37\s?200/);
   assert(await quantity.evaluate(input=>document.activeElement===input));
   await quantity.fill('1');
  }
  await d.locator('[data-tgs-replace="0"]').click();assert.equal(await d.locator('.tgs-choices').count(),1);assert.equal(await d.locator('.tgs-row').count(),0);const initial=await d.locator('.tgs-choice.is-selected').getAttribute('data-tgs-choice');
  if(id===745){assert(await d.locator('[data-tgs-choice="62"]').isDisabled());assert.equal(await d.locator('[data-tgs-choice="72"]').count(),0);await d.locator('[data-tgs-choice="52"]').click();await d.locator('[data-tgs-save]').click();assert.match(await d.locator('.tgs-row').first().innerText(),/кориандром/);await d.locator('[data-tgs-replace="0"]').click();await d.locator(`[data-tgs-choice="${initial}"]`).click();await page.keyboard.press('Escape');assert.match(await d.locator('.tgs-row').first().innerText(),/кориандром/);checks+=3;}
  else{await page.keyboard.press('Escape');assert.equal(await d.locator('.tgs-row').count(),rows);checks++;}
  if(id===745||width===390)await page.screenshot({path:`${out}/${engine}-dialog-${id}-${width}.png`,animations:'disabled'});
  if(width===1440){await page.mouse.click(4,4);}else await d.locator('[data-tgs-close]').click();await d.waitFor({state:'hidden'});assert(await trigger.evaluate(e=>document.activeElement===e));checks++;
 }
 assert.deepEqual(errors,[]);await context.close();
 }
 const context=await browser.newContext({viewport:{width:390,height:844}});const page=await context.newPage();page.setDefaultTimeout(20000);await page.goto(catalog,{waitUntil:'domcontentloaded'});
 const api=async(data)=>{const cfg=await page.evaluate(()=>window.theobromaCommerce);const r=await page.request.post(cfg.ajaxUrl||cfg.url||host+'/wp-admin/admin-ajax.php',{form:{nonce:cfg.nonce,...data}});return {status:r.status(),body:await r.json()};};
 const config=(await (await page.request.get(host+'/wp-admin/admin-ajax.php?action=tgs_config&product_id=751')).json()).data;
 for(const bad of [{tgs_selection:'{}'},{tgs_selection:'{"72":1.5,"76":1,"80":1}'},{tgs_selection:'{"999999":3}'},{quantity:'1.5'},{product_id:'749'},{nonce:'wrong'}]){const response=await page.request.post(host+'/wp-admin/admin-ajax.php',{form:{action:'tgs_add',nonce:config.nonce,product_id:'751',quantity:'1',tgs_selection:JSON.stringify(config.defaults),...bad}});assert([403,422].includes(response.status()));checks++;}
 const empty=await api({action:'theobroma_cart_modal'});assert.equal(empty.body.data.count,0);checks++;
 const addSmall=async(change)=>{await page.goto(catalog,{waitUntil:'domcontentloaded'});await page.locator('[data-tgs-open="751"]').first().click();const d=page.locator('#tgs-dialog');await d.locator('.tgs-row').first().waitFor();if(change){await d.locator('[data-tgs-replace="1"]').click();await d.locator('[data-tgs-choice="72"]').click();await d.locator('[data-tgs-save]').click();}await d.locator('[data-tgs-add]').click();await page.locator('.commerce-cart-product').first().waitFor();};
 await addSmall(false);assert.equal(await page.locator('.commerce-cart-product').count(),1);assert.match(await page.locator('.commerce-cart-product').innerText(),/Состав набора/);await addSmall(true);assert.equal(await page.locator('.commerce-cart-product').count(),2);assert.match(await page.locator('.commerce-cart-subtotal').innerText(),/2\s?200/);await page.screenshot({path:`${out}/${engine}-dialog-cart.png`,animations:'disabled'});checks+=3;
 await page.goto(catalog,{waitUntil:'domcontentloaded'});await page.locator('[data-commerce-cart-open]').first().click();await page.locator('.commerce-cart-product').first().waitFor();assert.equal(await page.locator('.commerce-cart-product').count(),2);checks++;
 await page.locator('.commerce-cart-product').first().locator('[data-cart-quantity="2"]').click();await page.waitForFunction(()=>document.querySelector('.commerce-cart-subtotal')?.textContent.replace(/\s/g,'').includes('3300'));assert.equal(await page.locator('.commerce-cart-product').count(),2);checks++;
 // Clear only the anonymous session owned by this test, regardless of checkout scroll position.
 const cleared=await api({action:'theobroma_cart_update',clear:'1'});assert.equal(cleared.body.success,true);assert.equal(cleared.body.data.count,0);checks++;
 await page.goto(host+'/product/theobroma-gift-small/',{waitUntil:'domcontentloaded'});await page.locator('.commerce-modal-product [data-tgs-open="751"]').click();await page.locator('#tgs-dialog .tgs-row').first().waitFor();await page.locator('#tgs-dialog [data-tgs-add]').click();await page.locator('.commerce-cart-product').first().waitFor();assert.equal(await page.locator('.commerce-cart-product').count(),1);checks++;
 await api({action:'theobroma_cart_update',clear:'1'});await context.close();
 // Short landscape viewport and 320px width: scrollable body, pinned action, no overflow.
 for(const viewport of [{width:320,height:568},{width:844,height:390}]){const c=await browser.newContext({viewport});const p=await c.newPage();await p.goto(catalog,{waitUntil:'domcontentloaded'});await p.locator('[data-tgs-open="745"]').first().click();const d=p.locator('#tgs-dialog');await d.locator('.tgs-row').first().waitFor();assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));const footer=await d.locator('.tgs-footer').boundingBox();assert(footer.y>=0&&footer.y+footer.height<=viewport.height+1);await d.locator('.tgs-row').last().scrollIntoViewIfNeeded();assert(await d.locator('.tgs-row').last().isVisible());checks++;await c.close();}
 console.log(engine+' complete');
 }finally{await browser.close();}}console.log('Passed '+checks+' browser/API scenarios');})().catch(e=>{console.error(e);process.exitCode=1;});
