(() => {
  'use strict';
  const root = document.querySelector('.corporate-redesign');
  if (!root) return;
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  root.querySelectorAll('[data-cg-progressive]').forEach(photo => {
    const image = photo.querySelector('img');
    const reveal = async () => {
      try { await image.decode(); } catch (_) { /* Keep the preview if the original fails. */ }
      if (image.naturalWidth) photo.classList.add('is-ready');
    };
    image.addEventListener('load', reveal, { once: true });
    if (image.complete && image.naturalWidth) reveal();
  });
  root.classList.add('cg-media-ready');

  // Mobile hero uses the actual sticky header and copy height, including reflows.
  const siteHeader = document.querySelector('.site-header');
  const heroContent = root.querySelector('.cg-hero-content');
  const syncHeroMeasurements = () => {
    if (siteHeader) root.style.setProperty('--cg-header-height', `${Math.ceil(siteHeader.getBoundingClientRect().height)}px`);
    if (heroContent) root.style.setProperty('--cg-hero-copy-height', `${Math.ceil(heroContent.getBoundingClientRect().height)}px`);
  };
  syncHeroMeasurements();
  if ('ResizeObserver' in window) {
    const heroMeasurements = new ResizeObserver(syncHeroMeasurements);
    if (siteHeader) heroMeasurements.observe(siteHeader);
    if (heroContent) heroMeasurements.observe(heroContent);
  } else {
    window.addEventListener('resize', syncHeroMeasurements, { passive: true });
  }


  const heroVideo = root.querySelector('[data-cg-video]');
  const videoToggle = root.querySelector('[data-cg-video-toggle]');
  if (heroVideo && videoToggle) {
    let userPaused = false;
    let userRequested = false;
    let visible = !('IntersectionObserver' in window);
    const syncVideoButton = () => {
      const label = heroVideo.paused ? 'Воспроизвести видео' : 'Пауза';
      videoToggle.textContent = label;
      videoToggle.setAttribute('aria-label', heroVideo.paused ? label : 'Приостановить видео');
      videoToggle.hidden = false;
    };
    const playVideo = () => {
      if (!visible || document.hidden || userPaused || (!userRequested && (reducedMotion.matches || navigator.connection?.saveData))) return;
      if (!heroVideo.getAttribute('src')) heroVideo.src = heroVideo.dataset.videoSrc;
      heroVideo.muted = true;
      heroVideo.play().catch(() => { if (!heroVideo.error) syncVideoButton(); });
    };
    heroVideo.addEventListener('playing', () => {
      heroVideo.classList.add('is-playing');
      syncVideoButton();
    });
    heroVideo.addEventListener('pause', syncVideoButton);
    heroVideo.addEventListener('error', () => {
      heroVideo.classList.remove('is-playing');
      videoToggle.hidden = true;
    });
    videoToggle.addEventListener('click', () => {
      userPaused = !heroVideo.paused;
      if (userPaused) heroVideo.pause();
      else { userRequested = true; playVideo(); }
    });
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(entries => {
        visible = entries[0].isIntersecting;
        if (visible) playVideo();
        else heroVideo.pause();
      }).observe(heroVideo.closest('.cg-hero'));
    }
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) heroVideo.pause();
      else playVideo();
    });
    reducedMotion.addEventListener('change', () => {
      if (reducedMotion.matches) { userRequested = false; heroVideo.pause(); }
      else playVideo();
    });
    syncVideoButton();
    playVideo();
  }
  const dialog = root.querySelector('.cg-dialog');
  const form = root.querySelector('[data-cg-form]');
  const cards = Array.from(root.querySelectorAll('[data-cg-gift]'));
  let opener = null;
  let chosenGift = '';
  let pendingRequest = null;

  function selectRequest(value, smooth = true) {
    const select = form.querySelector('[name="custom[gift]"]');
    if (select && Array.from(select.options || []).some(option => option.value === value)) {
      select.value = value;
      select.dispatchEvent(new Event('change', { bubbles: true }));
    } else {
      const message = form.querySelector('[name="message"]');
      if (message && !message.value.includes(value)) {
        message.value = `${message.value}${message.value ? '\n' : ''}Интересует: ${value}`;
        message.dispatchEvent(new Event('input', { bubbles: true }));
      }
    }
    const field = form.querySelector('input:not([type="hidden"]):not([tabindex="-1"]):not([name="theobroma_website"]),select,textarea');
    if (field) field.focus({ preventScroll: true });
    document.getElementById('corporate-request').scrollIntoView({ behavior: smooth && !matchMedia('(prefers-reduced-motion: reduce)').matches ? 'smooth' : 'instant' });
  }

  root.querySelectorAll('[data-cg-open]').forEach(link => {
    link.addEventListener('click', event => {
      if (!dialog || typeof dialog.showModal !== 'function' || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      const card = cards[Number(link.dataset.cgOpen)];
      if (!card) return;
      event.preventDefault();
      opener = link;
      chosenGift = card.querySelector('h3').textContent.replace(/[«»]/g, '').trim();
      dialog.querySelector('h2').textContent = `«${chosenGift}»`;
      const source = card.querySelector('img');
      const image = dialog.querySelector('.cg-dialog-image');
      image.src = source.src;
      image.alt = source.alt;
      dialog.querySelector('.cg-dialog-summary').textContent = card.querySelector('.cg-gift-copy p').textContent;
      dialog.querySelector('.cg-dialog-description').textContent = card.dataset.cgDescription;
      const facts = dialog.querySelector('.cg-dialog-facts');
      const fullFacts = card.querySelector('[data-cg-full-facts]');
      facts.replaceChildren(...Array.from(fullFacts.content.cloneNode(true).children));
      const thumbnails = dialog.querySelector('.cg-dialog-thumbnails');
      const gallery = card.querySelector('[data-cg-gallery]');
      thumbnails.replaceChildren(...Array.from(gallery.content.cloneNode(true).children));
      thumbnails.hidden = thumbnails.children.length <= 1;
      dialog.showModal();
      document.documentElement.classList.add('cg-dialog-open');
    });
  });
  if (dialog) {
    dialog.querySelector('.cg-dialog-thumbnails').addEventListener('click', event => {
      const button = event.target.closest('[data-cg-image]');
      if (!button) return;
      dialog.querySelector('.cg-dialog-image').src = button.dataset.cgImage;
      dialog.querySelectorAll('[data-cg-image]').forEach(item => item.setAttribute('aria-pressed', item === button ? 'true' : 'false'));
    });
    dialog.addEventListener('keydown', event => {
      if (event.key !== 'Tab') return;
      const targets = Array.from(dialog.querySelectorAll('button:not([disabled]),a[href],input:not([type="hidden"]),select,textarea,[tabindex="0"]'));
      const first = targets[0];
      const last = targets[targets.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    });
    dialog.querySelector('.cg-dialog-close').addEventListener('click', () => dialog.close());
    let backdropPress = false;
    dialog.addEventListener('pointerdown', event => { backdropPress = event.target === dialog; });
    dialog.addEventListener('click', event => { if (event.target === dialog && backdropPress) dialog.close(); });
    dialog.addEventListener('close', () => {
      document.documentElement.classList.remove('cg-dialog-open');
      if (pendingRequest !== null) {
        const value = pendingRequest;
        pendingRequest = null;
        // Wait for the top layer and scroll lock to settle before moving the page.
        requestAnimationFrame(() => requestAnimationFrame(() => selectRequest(value, false)));
      } else if (opener) {
        opener.focus({ preventScroll: true });
      }
    });
    dialog.querySelector('[data-cg-order]').addEventListener('click', () => {
      pendingRequest = chosenGift;
      dialog.close();
    });
  }
  root.querySelectorAll('[data-cg-request]').forEach(link => link.addEventListener('click', event => {
    event.preventDefault();
    selectRequest(link.dataset.cgRequest);
  }));
  root.querySelectorAll('[data-cg-carousel]').forEach(carousel => {
    const track = carousel.querySelector('[data-cg-track]');
    const buttons = Array.from(carousel.querySelectorAll('[data-cg-direction]'));
    function sync() {
      const max = track.scrollWidth - track.clientWidth;
      const controls = carousel.querySelector('.cg-portfolio-controls');
      if (controls) controls.hidden = max < 2;
      buttons.forEach(button => { button.disabled = Number(button.dataset.cgDirection) < 0 ? track.scrollLeft < 2 : track.scrollLeft >= max - 2; });
    }
    buttons.forEach(button => button.addEventListener('click', () => {
      const step = track.children[0].getBoundingClientRect().width + parseFloat(getComputedStyle(track).gap || '0');
      track.scrollBy({ left: Number(button.dataset.cgDirection) * step, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }));
    track.addEventListener('scroll', sync, { passive: true });
    new ResizeObserver(sync).observe(track);
    sync();
  });
  root.querySelectorAll('.cg-faq details').forEach(details => {
    const summary = details.querySelector('summary');
    let animation = null;
    let expanded = details.open;
    const finish = () => {
      details.open = expanded;
      details.style.removeProperty('height');
      details.style.removeProperty('overflow');
      delete details.dataset.expanded;
      animation = null;
    };
    summary.addEventListener('click', event => {
      if (typeof details.animate !== 'function') return;
      event.preventDefault();
      const startHeight = details.getBoundingClientRect().height;
      expanded = !expanded;
      if (animation) {
        animation.onfinish = null;
        animation.cancel();
      }
      if (reducedMotion.matches) { finish(); return; }
      details.open = true;
      details.dataset.expanded = String(expanded);
      details.style.removeProperty('height');
      const endHeight = expanded ? details.getBoundingClientRect().height : summary.getBoundingClientRect().height;
      details.style.overflow = 'hidden';
      animation = details.animate(
        [{ height: `${startHeight}px` }, { height: `${endHeight}px` }],
        { duration: 280, easing: 'cubic-bezier(.2,.65,.3,1)' }
      );
      animation.onfinish = finish;
    });
    reducedMotion.addEventListener('change', () => {
      if (!reducedMotion.matches || !animation) return;
      animation.cancel();
      finish();
    });
  });
  if (!reducedMotion.matches && 'IntersectionObserver' in window && typeof Element.prototype.animate === 'function') {
    const activeAnimations = new Set();
    const reveal = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        reveal.unobserve(entry.target);
        if (reducedMotion.matches || entry.target.contains(document.activeElement)) return;
        const siblings = Array.from(entry.target.parentElement.children);
        const stagger = entry.target.matches('.cg-gift,.cg-detail-grid article') ? (siblings.indexOf(entry.target) % 3) * 100 : 0;
        const animation = entry.target.animate([
          { transform:'translateY(10px)' },
          { transform:'translateY(0)' },
        ], { duration:900, delay:stagger, easing:'cubic-bezier(.22,.61,.36,1)', fill:'backwards' });
        activeAnimations.add(animation);
        animation.finished.then(() => activeAnimations.delete(animation), () => activeAnimations.delete(animation));
      });
    }, { threshold:0, rootMargin:'0px 0px -32px 0px' });
    root.querySelectorAll('.cg-gift,.cg-details-intro,.cg-detail-grid article,.cg-gallery h2,.cg-gallery-track,.cg-season,.cg-faq details,.cg-reviews h2,.cg-review-track,.cg-request-layout > div').forEach(element => reveal.observe(element));
    reducedMotion.addEventListener('change', event => {
      if (!event.matches) return;
      reveal.disconnect();
      activeAnimations.forEach(animation => animation.cancel());
      activeAnimations.clear();
    });
  }
})();
