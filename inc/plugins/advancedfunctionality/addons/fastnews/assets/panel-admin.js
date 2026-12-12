'use strict';

(() => {
  const form = document.querySelector('[data-af-fastnews-panel-form]');
  const preview = form?.querySelector('[data-af-fastnews-image-preview]');
  if (!preview || typeof afAtfBindBackgroundUpload !== 'function') return;
  afAtfBindBackgroundUpload(form, url => {
    const source = url || preview.dataset.savedImage;
    preview.hidden = !source;
    if (source) preview.src = source;
    else preview.removeAttribute('src');
  });
})();
