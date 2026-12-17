'use strict';

(() => {
  function place(group, button, body) {
    const view = window.visualViewport;
    const left = view?.offsetLeft ?? 0;
    const top = view?.offsetTop ?? 0;
    const width = view?.width ?? document.documentElement.clientWidth;
    const height = view?.height ?? window.innerHeight;
    const rect = button.getBoundingClientRect();
    if (!rect.width || !rect.height || rect.bottom < top || rect.top > top + height) {
      body.hidePopover();
      return;
    }
    const above = Math.max(0, rect.top - top - 12);
    const below = Math.max(0, top + height - rect.bottom - 12);
    const direction = group.dataset.afnNavDirection;
    const opensUp = direction === 'up' ? above > 0 : direction === 'down' ? below === 0
      : body.scrollHeight > below && above > below;
    body.style.setProperty('--afn-nav-view-width', Math.max(0, width - 16) + 'px');
    body.style.setProperty('--afn-nav-view-height', (opensUp ? above : below) + 'px');
    const start = getComputedStyle(group).direction === 'rtl' ? rect.right - body.offsetWidth : rect.left;
    body.style.left = Math.max(left + 8, Math.min(start, left + width - body.offsetWidth - 8)) + 'px';
    body.style.top = (opensUp ? rect.top - body.offsetHeight - 4 : rect.bottom + 4) + 'px';
  }

  for (const group of document.querySelectorAll('[data-afn-nav-mode="menu"]')) {
    const disclosure = group.firstElementChild;
    const summary = disclosure.querySelector('summary');
    const button = disclosure.querySelector('[data-afn-nav-trigger]');
    const body = disclosure.querySelector('[data-afn-nav-body]');
    if (!body.showPopover || !('popoverTargetElement' in button)) {
      disclosure.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !disclosure.open) return;
        disclosure.open = false;
        summary.focus();
        event.preventDefault();
      });
      document.addEventListener('click', event => {
        if (!disclosure.contains(event.target)) disclosure.open = false;
      });
      continue;
    }
    body.setAttribute('popover', 'auto');
    button.popoverTargetElement = body;
    disclosure.open = true;
    summary.hidden = true;
    button.hidden = false;
    button.setAttribute('aria-expanded', 'false');
    const refresh = () => { if (body.matches(':popover-open')) place(group, button, body); };
    const reposition = () => requestAnimationFrame(refresh);
    body.addEventListener('toggle', () => {
      const open = body.matches(':popover-open');
      button.setAttribute('aria-expanded', String(open));
      if (open) refresh();
      for (const target of [window, window.visualViewport]) {
        if (!target) continue;
        for (const event of ['scroll', 'resize']) {
          if (open) target.addEventListener(event, reposition, true);
          else target.removeEventListener(event, reposition, true);
        }
      }
    });
  }
})();
