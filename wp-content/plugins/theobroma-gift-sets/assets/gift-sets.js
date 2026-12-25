(() => {
'use strict';
const config=window.theobromaGiftSets;if(!config)return;
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=(n,c)=>new Intl.NumberFormat('ru-RU',{style:'currency',currency:c,minimumFractionDigits:0,maximumFractionDigits:2}).format(n);
let dialog,state=null,opener=null,readController,sequence=0,adding=false,backdropDown=false;
const body=()=>dialog.querySelector('.tgs-body');
function ensureDialog(){
 if(dialog)return;
 dialog=document.createElement('dialog');dialog.id='tgs-dialog';dialog.className='tgs-dialog';dialog.setAttribute('aria-label','Выбор состава подарочного набора');
 dialog.innerHTML='<div class="tgs-shell"><header class="tgs-header"><button type="button" class="tgs-back" data-tgs-back aria-label="Назад">←</button><div class="tgs-brand"></div><button type="button" class="tgs-close" data-tgs-close aria-label="Закрыть выбор состава">×</button></header><div class="tgs-body" tabindex="-1"></div><footer class="tgs-footer"></footer></div>';
 const logo=document.querySelector('.brand img');if(logo){const img=logo.cloneNode(false);img.alt='Theobroma';dialog.querySelector('.tgs-brand').append(img);}else dialog.querySelector('.tgs-brand').textContent='Theobroma';
 document.body.append(dialog);
 const outside=e=>{const r=dialog.getBoundingClientRect();return e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom;};
 dialog.addEventListener('pointerdown',e=>{backdropDown=e.target===dialog&&outside(e);});
 dialog.addEventListener('click',e=>{
  if(e.target===dialog){if(backdropDown&&outside(e))close();backdropDown=false;return;}
  if(e.target.closest('[data-tgs-close]')){close();return;}
  if(e.target.closest('[data-tgs-back]')){back();return;}
  const replace=e.target.closest('[data-tgs-replace]');if(replace&&!adding){state.mainScroll=body().scrollTop;state.edit=Number(replace.dataset.tgsReplace);state.draft=state.slots[state.edit].id;render();return;}
  const choice=e.target.closest('[data-tgs-choice]');if(choice&&!choice.disabled&&!adding){state.draft=Number(choice.dataset.tgsChoice);renderPickerChoices();renderFooter();dialog.querySelector(`[data-tgs-choice="${state.draft}"]`)?.focus({preventScroll:true});return;}
  if(e.target.closest('[data-tgs-save]')&&!adding){const slot=state.slots[state.edit];const option=group(slot.grams).options.find(o=>o.id===state.draft);if(!option||!canPick(option,state.edit))return;const index=state.edit;slot.id=state.draft;state.edit=null;render();body().scrollTop=state.mainScroll||0;dialog.querySelector(`[data-tgs-replace="${index}"]`)?.focus({preventScroll:true});return;}
  if(e.target.closest('[data-tgs-add]'))submit();
  if(e.target.closest('[data-tgs-retry]'))open(state?.id,opener);
 });
 dialog.addEventListener('input',event=>{
  const input=event.target;
  if(input.name!=='tgs_quantity'||!state||adding)return;
  state.quantity=input.validity.valid && /^[0-9]+$/.test(input.value)?input.valueAsNumber:0;
  refreshPurchase();
 });
 dialog.addEventListener('click',event=>{
  const step=event.target.closest('[data-tgs-step]');
  if(!step||step.disabled||adding||!state)return;
  state.quantity=Math.min(999,Math.max(1,state.quantity+Number(step.dataset.tgsStep)));
  dialog.querySelector('[name="tgs_quantity"]').value=state.quantity;
  refreshPurchase();
 });
 dialog.addEventListener('keydown',event=>{
  if(event.target.name==='tgs_quantity'&&event.key==='Enter'){
   event.preventDefault();
   if(state.quantity)event.target.blur();
  }
 });
 dialog.addEventListener('cancel',e=>{e.preventDefault();back();});
 dialog.addEventListener('close',()=>document.documentElement.classList.remove('tgs-dialog-open'));
 document.addEventListener('keydown',e=>{if(dialog.open&&e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();back();}},true);
}
function close(){if(!dialog?.open)return;readController?.abort();sequence++;dialog.close();document.documentElement.classList.remove('tgs-dialog-open');state=null;if(opener?.isConnected)opener.focus({preventScroll:true});}
function back(){if(state?.edit!==null&&state?.data){const index=state.edit;state.edit=null;render();body().scrollTop=state.mainScroll||0;dialog.querySelector(`[data-tgs-replace="${index}"]`)?.focus({preventScroll:true});}else close();}
async function open(id,trigger,quantity=1){
 ensureDialog();opener=trigger;readController?.abort();readController=new AbortController();const ticket=++sequence;
 state={id:Number(id),quantity:Math.max(1,Math.min(999,Number(quantity)||1)),edit:null,slots:[],data:null};
 body().innerHTML='<p class="tgs-loading" role="status">Загружаем состав набора…</p>';dialog.querySelector('.tgs-footer').replaceChildren();dialog.setAttribute('aria-label','Выбор состава подарочного набора');
 if(!dialog.open)dialog.showModal();document.documentElement.classList.add('tgs-dialog-open');
 try{const response=await fetch(`${config.url}?action=tgs_config&product_id=${Number(id)}`,{credentials:'same-origin',signal:readController.signal});const result=await response.json();if(ticket!==sequence||!dialog.open)return;if(!result.success)throw Error(result.data?.message||'Не удалось загрузить состав.');
  state.data=result.data;for(const g of state.data.groups){const ids=[];for(const o of g.options){for(let n=0;n<Number(state.data.defaults[o.id]||0);n++)ids.push(o.id);}for(let n=0;n<g.slots;n++)state.slots.push({grams:g.grams,id:ids[n]??null});}
  dialog.setAttribute('aria-label',state.data.name+' — состав набора');render();
 }catch(error){if(error.name==='AbortError'||ticket!==sequence)return;body().innerHTML=`<p class="tgs-error" role="alert">${esc(error.message)}</p><button class="tgs-link" type="button" data-tgs-retry>Повторить</button>`;}
}
const group=grams=>state.data.groups.find(g=>g.grams===grams);
const optionFor=slot=>group(slot.grams)?.options.find(o=>o.id===slot.id);
function canPick(option,index){const others=state.slots.filter((s,i)=>i!==index&&s.id===option.id).length;return option.available&&(!option.managed||(others+1)*Math.max(1,state.quantity)<=option.max);}
function ready(){return state.quantity>0&&state.slots.every((slot,index)=>{const o=optionFor(slot);return o&&canPick(o,index);});}
function total(){return state.data.price===null?null:state.data.price+state.slots.reduce((sum,slot)=>sum+(optionFor(slot)?.extra||0),0);}
function render(){if(!state?.data)return;
 dialog.classList.toggle('is-picker',state.edit!==null);
 if(state.edit!==null){const grams=state.slots[state.edit].grams;body().innerHTML=`<section class="tgs-picker"><h2 tabindex="-1">Заменить ${grams==='100'?'плитку':'батончик'} ${grams} г</h2><p class="tgs-hint">Выберите один вкус</p><div class="tgs-choices" role="group" aria-label="Вкусы шоколада"></div></section>`;renderPickerChoices();body().scrollTop=0;body().querySelector('h2').focus({preventScroll:true});}
 else{
  let rows='';let offset=0;
  for(const g of state.data.groups){rows+=`<section class="tgs-group"><h3>${g.grams==='100'?'Плитки':'Батончики'} · ${g.slots} шт.</h3>`;
   for(let n=0;n<g.slots;n++){const index=offset+n;const slot=state.slots[index];const o=optionFor(slot);rows+=`<article class="tgs-row">${o?`<img src="${esc(o.image)}" alt="" width="48" height="60">`:'<div class="tgs-empty-image" aria-hidden="true">+</div>'}<div class="tgs-row-copy"><strong>${esc(o?.title||'Выберите вкус')}</strong>${o?.description?`<span>${esc(o.description)}</span>`:''}<small>${g.grams} г · 1 шт.${o?.extra?' · +'+esc(money(o.extra,state.data.currency)):''}</small><small class="tgs-error" data-tgs-unavailable hidden>Нужна замена</small></div><button type="button" class="tgs-link" data-tgs-replace="${index}" aria-label="Заменить ${esc(o?.title||'шоколад')} ${g.grams} г">${o?'Заменить':'Выбрать'}</button></article>`;}
   offset+=g.slots;rows+='</section>';
  }
  body().innerHTML=`<div class="tgs-main"><figure class="tgs-photo"><img src="${esc(state.data.image)}" alt="${esc(state.data.name)}" width="1216" height="684"></figure><section class="tgs-composition"><div class="tgs-title-line"><h2>${esc(state.data.name)}</h2><span class="tgs-title-price">${total()===null?'Цена уточняется':esc(money(total(),state.data.currency))}</span></div>${rows}<p class="tgs-feedback" role="status" aria-live="polite"></p></section></div>`;
  body().scrollTop=0;
 }
 renderFooter();
}
function renderPickerChoices(){if(state.edit===null)return;const slot=state.slots[state.edit];const g=group(slot.grams);const scroll=body().scrollTop;
 dialog.querySelector('.tgs-choices').innerHTML=g.options.map(o=>`<button type="button" class="tgs-choice ${state.draft===o.id?'is-selected':''}" data-tgs-choice="${o.id}" aria-pressed="${state.draft===o.id}" ${!canPick(o,state.edit)||adding?'disabled':''}><span class="tgs-radio" aria-hidden="true">${state.draft===o.id?'✓':''}</span><img src="${esc(o.image)}" alt="" width="140" height="175"><strong>${esc(o.title)}</strong>${o.description?`<span>${esc(o.description)}</span>`:''}${o.extra?`<small>+${esc(money(o.extra,state.data.currency))}</small>`:''}${!o.available?'<small>Нет в наличии</small>':!canPick(o,state.edit)?'<small>Недостаточно для выбранного количества</small>':''}</button>`).join('');body().scrollTop=scroll;
}
function renderFooter(){if(!state?.data)return;const footer=dialog.querySelector('.tgs-footer');
 if(state.edit!==null){const o=group(state.slots[state.edit].grams).options.find(o=>o.id===state.draft);footer.innerHTML=`<button type="button" class="tgs-primary tgs-save" data-tgs-save ${!o||!canPick(o,state.edit)||adding?'disabled':''}>Сохранить выбор</button>`;return;}
 footer.innerHTML=`<div class="tgs-purchase">
   <div class="tgs-purchase-total">
    <strong aria-live="polite" aria-atomic="true"></strong>
    <div class="tgs-quantity" role="group" aria-label="Количество наборов">
     <button type="button" data-tgs-step="-1" aria-label="Уменьшить количество наборов">−</button>
     <input name="tgs_quantity" aria-label="Количество наборов" aria-describedby="tgs-quantity-error" type="number" min="1" max="999" step="1" required value="${state.quantity||''}" inputmode="numeric" enterkeyhint="done">
     <button type="button" data-tgs-step="1" aria-label="Увеличить количество наборов">+</button>
    </div>
   </div>
   <button type="button" class="tgs-primary tgs-add" data-tgs-add></button>
  </div>
  <div id="tgs-quantity-error" class="tgs-error" role="status"></div>`;
 refreshPurchase();
}
function refreshPurchase(){
 const footer=dialog.querySelector('.tgs-footer');
 const amount=total();
 const {quantity,data}=state;
 const input=footer.querySelector('[name="tgs_quantity"]');
 const add=footer.querySelector('[data-tgs-add]');
 const valid=ready();
 input.disabled=adding;
 input.setAttribute('aria-invalid',String(!quantity));
 footer.querySelector('[data-tgs-step="-1"]').disabled=adding||quantity<=1;
 footer.querySelector('[data-tgs-step="1"]').disabled=adding||quantity>=999;
 footer.querySelector('.tgs-purchase-total>strong').textContent=amount===null?'Цена уточняется':quantity?money(amount*quantity,data.currency):'—';
 footer.querySelector('#tgs-quantity-error').textContent=quantity?'':'Введите целое число от 1 до 999';
 add.disabled=adding||!valid||amount===null||!data.inStock;
 add.textContent=adding?'Добавляем…':amount===null?'Цена уточняется':!data.inStock?'Нет в наличии':'В корзину';
 body().querySelectorAll('[data-tgs-unavailable]').forEach((note,index)=>{
  const option=optionFor(state.slots[index]);
  note.hidden=!option||canPick(option,index);
 });
 body().querySelector('.tgs-feedback').textContent=amount===null?'Можно выбрать состав. Цена этого набора пока уточняется.':quantity&&!valid?'Замените недоступные вкусы или заполните все места в наборе.':'';
}
async function submit(){if(adding||!state?.data||state.edit!==null||!ready()||total()===null||!state.data.inStock)return;
 const current=state;const selection={};for(const slot of state.slots)selection[slot.id]=(selection[slot.id]||0)+1;adding=true;renderFooter();
 const feedback=body().querySelector('.tgs-feedback');if(feedback)feedback.textContent='Добавляем набор…';
 try{const response=await fetch(config.url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:new URLSearchParams({action:'tgs_add',nonce:current.data.nonce,product_id:String(current.id),quantity:String(current.quantity),tgs_selection:JSON.stringify(selection)})});const result=await response.json();if(!result.success)throw Error(result.data?.message||'Не удалось добавить набор. Попробуйте ещё раз.');
  document.querySelectorAll('.cart-count').forEach(el=>{el.textContent=String(result.data.count);});if(window.jQuery)window.jQuery(document.body).trigger('wc_fragment_refresh');
  if(state===current&&dialog.open){close();document.dispatchEvent(new CustomEvent('theobroma:open-cart',{detail:{trigger:document.querySelector('[data-commerce-cart-open]')}}));}
 }catch(error){if(state===current&&dialog.open){const node=body().querySelector('.tgs-feedback');if(node){node.textContent=error.message;node.setAttribute('role','alert');}}}
 finally{adding=false;if(state===current&&dialog.open){const message=body().querySelector('.tgs-feedback')?.textContent;renderFooter();if(message)body().querySelector('.tgs-feedback').textContent=message;}else if(state?.data&&dialog.open)renderFooter();}
}
document.addEventListener('click',e=>{const trigger=e.target.closest('[data-tgs-open]');if(!trigger||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey)return;e.preventDefault();e.stopImmediatePropagation();open(Number(trigger.dataset.tgsOpen),trigger);},true);
document.addEventListener('submit',e=>{const form=e.target.closest('.commerce-modal-product form.cart');if(!form)return;const button=form.querySelector('[name="add-to-cart"]');const id=Number(new FormData(form).get('add-to-cart')||button?.value);if(!Object.values(config.products).map(Number).includes(id))return;e.preventDefault();e.stopImmediatePropagation();open(id,button,Number(new FormData(form).get('quantity')||1));},true);
let queued=false;const scan=()=>{queued=false;document.querySelectorAll('.commerce-modal-product .product-detail-page').forEach(root=>{
 if(root.dataset.tgsReady)return;for(const [sku,id] of Object.entries(config.products)){if(!root.classList.contains('product-detail-sku-'+sku))continue;root.dataset.tgsReady='1';root.classList.add('tgs-ready');const buy=root.querySelector('.product-detail-buy');if(buy){const button=document.createElement('button');button.type='button';button.className='tgs-product-open';button.dataset.tgsOpen=id;button.textContent='В корзину';buy.prepend(button);}break;}
});};
new MutationObserver(()=>{if(!queued){queued=true;requestAnimationFrame(scan);}}).observe(document.documentElement,{childList:true,subtree:true});scan();
})();
