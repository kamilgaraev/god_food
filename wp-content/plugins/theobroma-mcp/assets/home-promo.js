(() => {
  'use strict';
  document.querySelectorAll('.mcp-promo').forEach((banner) => {
    const button = banner.querySelector('[data-mcp-copy]');
    const address = banner.querySelector('[data-mcp-address]');
    const status = banner.querySelector('[data-mcp-copy-status]');
    if (!button || !address || !status) return;
    const details = banner.querySelector('details');
    const summary = details?.querySelector('summary');
    const steps = details?.querySelector('.mcp-promo__steps');
    let animation;
    let expanding = false;
    if (details && summary && steps) {
      summary.addEventListener('click', (event) => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !details.animate) return;
        event.preventDefault();
        const start = details.getBoundingClientRect().height;
        expanding = animation ? !expanding : !details.open;
        if (animation) { animation.onfinish = null; animation.cancel(); }
        if (expanding) details.open = true;
        details.toggleAttribute('data-collapsing', !expanding);
        const end = summary.getBoundingClientRect().height + (expanding ? steps.getBoundingClientRect().height : 0);
        details.style.overflow = 'hidden';
        animation = details.animate([{ height: `${start}px` }, { height: `${end}px` }], { duration: 280, easing: 'cubic-bezier(.22,.61,.36,1)' });
        animation.onfinish = () => {
          details.open = expanding;
          details.style.removeProperty('overflow');
          details.removeAttribute('data-collapsing');
          animation = null;
        };
      });
    }
    const label = button.textContent;
    let timer;
    button.addEventListener('click', async () => {
      let copied = false;
      try {
        if (navigator.clipboard?.writeText) {
          await navigator.clipboard.writeText(address.textContent.trim());
          copied = true;
        }
      } catch (_) { /* A denied browser permission falls back to native selection. */ }
      if (!copied) {
        const selection = window.getSelection();
        const range = document.createRange();
        range.selectNodeContents(address);
        selection?.removeAllRanges();
        selection?.addRange(range);
        try { copied = document.execCommand('copy'); } catch (_) { /* Keep selection available. */ }
      }
      clearTimeout(timer);
      if (copied) {
        button.textContent = 'Скопировано';
        status.textContent = 'Добавьте адрес в настройках вашего ИИ-ассистента.';
        timer = setTimeout(() => { button.textContent = label; status.textContent = ''; }, 3500);
      } else {
        status.textContent = 'Адрес выделен — скопируйте его вручную.';
      }
    });
  });
})();
