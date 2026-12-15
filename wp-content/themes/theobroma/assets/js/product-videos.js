(() => {
 const players=new Set();
 const showState=(gallery,error=false)=>{
  const state=gallery.querySelector('[data-product-video-state]');
  state.textContent=error?'Не удалось загрузить видео. Попробуйте ещё раз.':'Загрузка видео…';
  state.classList.toggle('is-error',error);state.hidden=false;
  gallery.querySelector('[data-product-video-retry]').hidden=!error;
 };
 const stop=gallery=>{
  const video=gallery.querySelector('[data-product-video]');if(!video)return;
  video.pause();
  if(video.hasAttribute('src')){video.removeAttribute('src');video.load();}
  video.hidden=true;
  gallery.closest('.product-detail-page')?.classList.remove('is-video-active');
  gallery.querySelector('[data-product-image-zoom]').hidden=false;
  gallery.querySelector('[data-product-video-state]').hidden=true;
  gallery.querySelector('[data-product-video-retry]').hidden=true;
  gallery.querySelectorAll('[data-product-gallery-video]').forEach(b=>{b.classList.remove('is-active');b.setAttribute('aria-pressed','false');});
 };
 const start=(gallery,button)=>{
  const video=gallery.querySelector('[data-product-video]');if(!video)return;
  stop(gallery);
  gallery.querySelectorAll('[data-product-gallery-image]').forEach(b=>b.classList.remove('is-active'));
  button.classList.add('is-active');button.setAttribute('aria-pressed','true');
  gallery.querySelector('[data-product-image-zoom]').hidden=true;
  video.hidden=false;
  gallery.closest('.product-detail-page')?.classList.add('is-video-active');
  video.poster=button.dataset.productVideoPoster || '';
  if(!players.has(video)){
   players.add(video);
   ['waiting','loadstart','stalled'].forEach(name=>video.addEventListener(name,()=>{if(!video.hidden && !video.error)showState(gallery);}));
   ['playing','canplay','loadeddata'].forEach(name=>video.addEventListener(name,()=>{if(!video.hidden)gallery.querySelector('[data-product-video-state]').hidden=true;}));
   video.addEventListener('error',()=>{if(!video.hidden && video.hasAttribute('src'))showState(gallery,true);});
  }
  showState(gallery);
  video.src=button.dataset.productGalleryVideo;video.load();
  const play=video.play();
  play?.catch(()=>{if(!video.hidden && !video.error)gallery.querySelector('[data-product-video-state]').hidden=true;});
 };
 document.addEventListener('click',event=>{
  const button=event.target.closest('[data-product-gallery-video]');
  if(button){event.preventDefault();start(button.closest('.product-detail-gallery'),button);return;}
  const photo=event.target.closest('[data-product-gallery-image]');
  if(photo){const gallery=photo.closest('.product-detail-gallery.has-video');if(gallery)stop(gallery);return;}
  const retry=event.target.closest('[data-product-video-retry]');
  if(retry){const gallery=retry.closest('.product-detail-gallery');const active=gallery.querySelector('[data-product-gallery-video].is-active');if(active)start(gallery,active);}
 });
 // Variations retain their existing gallery behavior and stop any current video.
 if(window.jQuery)window.jQuery(document).on('found_variation.theobromaVideo reset_data.theobromaVideo hide_variation.theobromaVideo','form.variations_form',function(){const gallery=this.closest('.product-detail-page')?.querySelector('.product-detail-gallery.has-video');if(gallery)stop(gallery);});
 const pauseAll=()=>players.forEach(video=>video.pause());
 document.addEventListener('visibilitychange',()=>{if(document.hidden)pauseAll();});
 window.addEventListener('pagehide',pauseAll);
 new MutationObserver(()=>{
  players.forEach(video=>{
   const modal=video.closest('.commerce-modal');
   if(!video.isConnected || modal?.hidden){video.pause();if(video.hasAttribute('src')){video.removeAttribute('src');video.load();}players.delete(video);}
  });
 }).observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['hidden']});
})();
