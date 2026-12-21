(() => {
'use strict';
const config=window.theobromaGiftSets;if(!config)return;
const money=(n,currency)=>new Intl.NumberFormat('ru-RU',{style:'currency',currency,maximumFractionDigits:2}).format(n);
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function mount(root,id){
 if(root.dataset.tgsReady)return;root.dataset.tgsReady='loading';root.classList.add('tgs-ready');
 const loading=document.createElement('section');loading.className='tgs-builder';loading.setAttribute('aria-live','polite');loading.textContent='Загружаем состав набора…';root.querySelector('.product-detail-summary').append(loading);
 fetch(config.url+'?action=tgs_config&product_id='+id,{credentials:'same-origin'}).then(r=>r.json()).then(r=>{
 if(!root.isConnected)return;if(!r.success)throw Error(r.data?.message||'Не удалось загрузить состав.');
 const data=r.data;let selection={...data.defaults};let active=String(data.groups[0]?.grams||'30');
 loading.innerHTML=`<form class="cart tgs-form" method="post"><h2>Состав набора</h2><p class="tgs-hint">Оставьте наш вариант или выберите любимые вкусы.</p><div class="tgs-summary"></div><details class="tgs-details"><summary>Изменить состав</summary><div class="tgs-tabs" role="group" aria-label="Размер шоколада"></div><p class="tgs-hint">Чтобы заменить вкус, сначала уберите одну выбранную плитку или батончик, затем добавьте другой.</p><div class="tgs-options"></div><button class="tgs-reset" type="button">Вернуть рекомендованный состав</button></details><div class="tgs-status" role="status" aria-live="polite"></div><input type="hidden" name="tgs_selection"><div class="tgs-footer"><div><span class="tgs-price-label">За один набор</span><strong class="tgs-price"></strong></div><label class="tgs-quantity">Наборов<input name="quantity" type="number" min="1" max="999" value="1" inputmode="numeric"></label></div><button type="submit" name="add-to-cart" value="${data.id}" class="single_add_to_cart_button button alt tgs-add">Добавить набор в корзину</button></form>`;
 const form=loading.querySelector('form');
 const counts=g=>g.options.reduce((s,o)=>s+Number(selection[o.id]||0),0);
 const valid=()=>data.groups.every(g=>counts(g)===g.slots);
 const refresh=()=>{
 let extra=0;const selected=[];
 for(const g of data.groups)for(const o of g.options){const n=Number(selection[o.id]||0);if(n){selected.push(`<li>${esc(o.title)}${o.description?`<span>${esc(o.description)}</span>`:''}<b>${n} шт.</b></li>`);extra+=o.extra*n;}}
 loading.querySelector('.tgs-summary').innerHTML='<ul>'+selected.join('')+'</ul>';
 loading.querySelector('.tgs-tabs').innerHTML=data.groups.map(g=>`<button type="button" class="tgs-tab ${active===g.grams?'is-active':''}" data-tgs-tab="${g.grams}" aria-pressed="${active===g.grams}">${g.grams==='100'?'Плитки':'Батончики'} ${g.grams} г <b>${counts(g)} / ${g.slots}</b></button>`).join('');
 const group=data.groups.find(g=>g.grams===active);const options=loading.querySelector('.tgs-options');const scroll=options.scrollTop;options.innerHTML=group.options.map(o=>{
 const n=Number(selection[o.id]||0);return `<article class="tgs-option ${!o.available?'is-unavailable':''}"><img src="${esc(o.image)}" alt="" loading="lazy"><div class="tgs-option-copy"><strong>${esc(o.title)}</strong><span>${esc(o.description)}</span>${o.extra?`<small>+${esc(money(o.extra,data.currency))}</small>`:''}${!o.available?'<small>Нет в наличии</small>':''}</div><div class="tgs-stepper"><button type="button" data-tgs-id="${o.id}" data-tgs-delta="-1" aria-label="Убрать: ${esc(o.title+' '+o.description)}" ${n<1?'disabled':''}>−</button><output>${n}</output><button type="button" data-tgs-id="${o.id}" data-tgs-delta="1" aria-label="Добавить: ${esc(o.title+' '+o.description)}" ${!o.available||counts(group)>=group.slots||n>=o.max?'disabled':''}>+</button></div></article>`;}).join('');options.scrollTop=scroll;
 form.elements.tgs_selection.value=JSON.stringify(selection);
 loading.querySelector('.tgs-price').textContent=data.price===null?'Цена уточняется':money(data.price+extra,data.currency);
 const button=loading.querySelector('.tgs-add');button.disabled=!valid()||data.price===null||!data.inStock;button.textContent=data.price===null?'Цена уточняется':!data.inStock?'Нет в наличии':'Добавить набор в корзину';
 loading.querySelector('.tgs-status').textContent=!valid()?'Заполните все места в наборе.':data.price===null?'Вы можете подобрать состав. Стоимость этого формата пока уточняется.':'Состав готов — можно добавить в корзину.';
 const original=root.querySelector('.product-detail-price');if(original&&data.price!==null)original.textContent=money(data.price+extra,data.currency);
 };
 loading.addEventListener('click',e=>{
 const tab=e.target.closest('[data-tgs-tab]');if(tab){active=tab.dataset.tgsTab;loading.querySelector('.tgs-options').scrollTop=0;refresh();return;}
 const step=e.target.closest('[data-tgs-id]');if(step&&!step.disabled){const id=step.dataset.tgsId;const n=Number(selection[id]||0)+Number(step.dataset.tgsDelta);if(n>0)selection[id]=n;else delete selection[id];refresh();const next=loading.querySelector(`[data-tgs-id="${id}"][data-tgs-delta="${step.dataset.tgsDelta}"]`);if(next&&!next.disabled)next.focus({preventScroll:true});return;}
 if(e.target.closest('.tgs-reset')){selection={...data.defaults};refresh();}
 });
 form.addEventListener('submit',e=>{if(!valid()||data.price===null||!data.inStock){e.preventDefault();e.stopImmediatePropagation();}},true);
 refresh();root.dataset.tgsReady='1';
 }).catch(e=>{loading.textContent=e.message;const retry=document.createElement('button');retry.type='button';retry.textContent='Повторить';retry.onclick=()=>{loading.remove();delete root.dataset.tgsReady;mount(root,id);};loading.append(retry);});
}
let queued=false;const scan=()=>{queued=false;document.querySelectorAll('.commerce-modal-product .product-detail-page').forEach(root=>{
 if(root.dataset.tgsReady)return;for(const [sku,id] of Object.entries(config.products)){if(root.classList.contains('product-detail-sku-'+sku)){mount(root,id);break;}}
});};
new MutationObserver(()=>{if(!queued){queued=true;requestAnimationFrame(scan);}}).observe(document.documentElement,{childList:true,subtree:true});scan();
document.addEventListener('submit',e=>{const f=e.target.closest('.tgs-form');if(f&&f.querySelector('.tgs-add')?.disabled){e.preventDefault();e.stopImmediatePropagation();}},true);
})();
