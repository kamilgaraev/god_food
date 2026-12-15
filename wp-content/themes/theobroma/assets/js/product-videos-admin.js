(() => {
 document.querySelectorAll('[data-product-videos-admin]').forEach(root => {
  const list=root.querySelector('[data-product-video-list]');
  const add=root.querySelector('[data-product-video-add]');
  const status=root.querySelector('[data-product-video-admin-status]');
  const refresh=()=>{
   const rows=[...list.children];
   rows.forEach((row,i)=>{
    row.querySelector('[data-video-id]').name=`theobroma_product_videos[${i}][video_id]`;
    row.querySelector('[data-poster-id]').name=`theobroma_product_videos[${i}][poster_id]`;
    row.querySelector('[data-video-move="up"]').disabled=i===0;
    row.querySelector('[data-video-move="down"]').disabled=i===rows.length-1;
   });
   add.disabled=rows.length>=8;
  };
  add.addEventListener('click',()=>{
   if(!window.wp?.media)return;
   const frame=wp.media({title:'Видео для галереи товара',button:{text:'Добавить в галерею'},library:{type:'video'},multiple:true});
   frame.on('select',()=>{
    let added=0;let unsupported=false;
    frame.state().get('selection').toJSON().forEach(media=>{
     if(!['video/mp4','video/webm'].includes(media.mime)){unsupported=true;return;}
     if(list.children.length>=8 || !['video/mp4','video/webm'].includes(media.mime) || [...list.querySelectorAll('[data-video-id]')].some(i=>Number(i.value)===media.id))return;
     const fragment=root.querySelector('[data-product-video-template]').content.cloneNode(true);
     fragment.querySelector('[data-video-id]').value=media.id;
     fragment.querySelector('[data-video-title]').textContent=media.title || media.filename || 'Видео';
     list.append(fragment);added++;
    });
    refresh();status.textContent=`Добавлено роликов: ${added}. ${unsupported?'Поддерживаются MP4 и WebM; MOV нужно предварительно конвертировать. ':''}Обновите товар, чтобы сохранить изменения.`;
   });frame.open();
  });
  list.addEventListener('click',event=>{
   const button=event.target.closest('button');const row=button?.closest('[data-product-video-row]');if(!row)return;
   if(button.hasAttribute('data-video-remove')){row.remove();refresh();status.textContent='Видео убрано из карточки. Файл остаётся в медиатеке.';}
   else if(button.dataset.videoMove){const sibling=button.dataset.videoMove==='up'?row.previousElementSibling:row.nextElementSibling;if(sibling){if(button.dataset.videoMove==='up')list.insertBefore(row,sibling);else list.insertBefore(sibling,row);refresh();button.focus();}}
   else if(button.hasAttribute('data-video-poster-clear')){row.querySelector('[data-poster-id]').value='0';row.querySelector('[data-video-poster]').replaceChildren();}
   else if(button.hasAttribute('data-video-poster-select')){
    const frame=wp.media({title:'Обложка видео',button:{text:'Выбрать обложку'},library:{type:'image'},multiple:false});
    frame.on('select',()=>{const image=frame.state().get('selection').first().toJSON();row.querySelector('[data-poster-id]').value=image.id;const img=document.createElement('img');img.src=image.sizes?.thumbnail?.url || image.url;img.alt='';img.style.cssText='max-width:96px;height:auto';row.querySelector('[data-video-poster]').replaceChildren(img);});frame.open();
   }
  });refresh();
 });
})();
