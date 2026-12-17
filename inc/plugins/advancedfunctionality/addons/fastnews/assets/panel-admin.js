'use strict';

(() => {
  const preview = document.querySelector('[data-af-fastnews-image-preview]');
  const form = preview?.closest('[data-af-fastnews-panel-form]');
  if (!form || typeof afAtfBindBackgroundUpload !== 'function') return;
  afAtfBindBackgroundUpload(form, url => {
    const source = url || preview.dataset.savedImage;
    preview.hidden = !source;
    if (source) preview.src = source;
    else preview.removeAttribute('src');
  });
})();
