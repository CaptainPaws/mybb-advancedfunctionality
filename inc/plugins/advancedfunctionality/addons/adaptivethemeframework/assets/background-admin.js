'use strict';

function atfReadStockBackground(source, onRead) {
  source.addEventListener('load', function loaded() {
    const page = source.contentDocument;
    if (page?.URL === 'about:blank') return;
    source.removeEventListener('load', loaded);
    if (!page?.body) {
      onRead('');
      return;
    }
    // Resolve the original theme source regardless of the active user background.
    page.documentElement.dataset.atfStyleBackground = 'default';
    delete page.documentElement.dataset.atfStockBackground;
    const view = source.contentWindow;
    const image = [page.body, page.documentElement]
      .map(element => view.getComputedStyle(element).backgroundImage)
      .find(value => /url\(/i.test(value));
    onRead(image || '');
  });
  source.src = source.dataset.atfStockSource;
}

const stockThumbnail = document.querySelector('[data-atf-stock-thumbnail]');
const thumbnailSource = stockThumbnail?.parentElement.querySelector('[data-atf-stock-source]');
if (thumbnailSource) {
  atfReadStockBackground(thumbnailSource, image => {
    if (!image) return;
    stockThumbnail.style.backgroundImage = image;
    stockThumbnail.style.backgroundPosition = 'center';
    stockThumbnail.style.backgroundSize = 'cover';
    stockThumbnail.style.backgroundRepeat = 'no-repeat';
    stockThumbnail.classList.remove('atf-acp-bg-thumb--symbol');
    stockThumbnail.replaceChildren();
  });
}

const backgroundForm = document.querySelector('[data-atf-background-editor]');
if (backgroundForm) {
  const defaults = JSON.parse(backgroundForm.dataset.atfBackgroundEditor);
  const preview = backgroundForm.querySelector('[data-atf-bg-preview]');
  const preset = backgroundForm.querySelector('[data-atf-preview-preset]');
  const placeholder = preview.querySelector('[data-atf-preview-placeholder]');
  const ranges = backgroundForm.querySelectorAll('input[type="range"][data-atf-effect]');
  const savedImage = backgroundForm.dataset.atfImage;
  let localImage = '';
  let themeImage = '';
  let paletteKeys = [];

  const field = key => backgroundForm.querySelector('[data-atf-effect="' + key + '"]');
  const value = key => {
    const input = field(key);
    return input?.type === 'checkbox' ? Number(input.checked) : (input?.value ?? defaults[key]);
  };
  const reset = key => {
    const input = field(key);
    if (!input) return;
    if (input.type === 'checkbox') input.checked = Boolean(defaults[key]);
    else input.value = defaults[key];
  };
  const set = (key, value) => preview.style.setProperty(key, value);

  function render() {
    const source = localImage || savedImage;
    const image = source ? 'url(' + JSON.stringify(source) + ')' : themeImage;
    preview.toggleAttribute('data-atf-bg-empty', !image);
    if (placeholder) placeholder.hidden = Boolean(image);
    if (image) set('--atf-style-background-image', image);
    else preview.style.removeProperty('--atf-style-background-image');
    set('--atf-bg-filter', 'brightness(' + value('brightness') + '%) contrast(' + value('contrast')
      + '%) saturate(' + value('saturation') + '%) blur(' + value('blur') + 'px)');
    set('--atf-bg-shade-color', value('shade_color'));
    set('--atf-bg-vignette', value('vignette') + '%');
    const grain = Number(value('grain_enabled')) ? Number(value('grain')) : 0;
    set('--atf-bg-grain', grain / 100);
    set('--atf-bg-grain-display', grain > 0 ? 'block' : 'none');
    set('--atf-bg-grain-size', value('grain_size') + 'px');
    backgroundForm.querySelectorAll('[data-atf-position]').forEach(button => {
      button.setAttribute('aria-pressed', String(button.dataset.atfPosition === value('x') + ',' + value('y')));
    });
    set('--atf-bg-shade', Number(value('shade')) / 100);
    set('--atf-bg-tint', value('tint'));
    set('--atf-bg-tint-alpha', value('tint_alpha') + '%');
    set('--atf-bg-position', value('x') + '% ' + value('y') + '%');
    set('--atf-bg-scale', Number(value('scale')) / 100);
    set('--atf-bg-size', value('fit'));
    set('--atf-bg-repeat', value('repeat'));
    positionPreview();
    ranges.forEach(range => { range.previousElementSibling.value = range.value + range.dataset.atfUnit; });
  }

  function positionPreview() {
    set('--atf-bg-preview-scroll', (value('attachment') === 'fixed' ? preview.scrollTop : 0) + 'px');
  }
  preview.addEventListener('scroll', positionPreview, {passive:true});

  function showPalette() {
    const tokens = JSON.parse(preset.selectedOptions[0].dataset.atfPalette);
    paletteKeys.forEach(key => preview.style.removeProperty(key));
    Object.entries(tokens).forEach(([key, color]) => set(key, color));
    paletteKeys = Object.keys(tokens);
  }

  afAtfBindBackgroundUpload(backgroundForm, source => {
    localImage = source;
    render();
  });
  preset?.addEventListener('change', showPalette);
  backgroundForm.addEventListener('input', event => {
    if (event.target.hasAttribute('data-atf-effect')) render();
  });
  backgroundForm.addEventListener('change', event => {
    if (event.target.hasAttribute('data-atf-effect')) render();
  });
  backgroundForm.addEventListener('click', event => {
    const position = event.target.closest('[data-atf-position]');
    if (position) {
      const [x, y] = position.dataset.atfPosition.split(',');
      field('x').value = x;
      field('y').value = y;
    } else if (event.target.hasAttribute('data-atf-reset-all')) {
      Object.keys(defaults).forEach(reset);
    } else if (event.target.hasAttribute('data-atf-reset-effect')) {
      const key = event.target.dataset.atfResetEffect;
      reset(key);
    } else return;
    render();
  });
  const stockSource = backgroundForm.querySelector('[data-atf-stock-source]');
  if (stockSource) {
    const fallback = 'Тема не предоставила изображение для предпросмотра. Можно загрузить замену.';
    placeholder.textContent = 'Загрузка штатного фона…';
    atfReadStockBackground(stockSource, image => {
      placeholder.textContent = fallback;
      themeImage = image;
      render();
    });
  }

  if (backgroundForm.hasAttribute('data-atf-bg-save')) {
    const button = backgroundForm.querySelector('[data-atf-save-button]');
    const status = backgroundForm.querySelector('[data-atf-bg-save-status]');
    const progress = backgroundForm.querySelector('[data-atf-drop] progress');
    const fileStatus = backgroundForm.querySelector('[data-atf-file-status]');

    backgroundForm.addEventListener('submit', async event => {
      if (event.defaultPrevented) return;
      event.preventDefault();
      if (button.disabled) return;
      const data = new FormData(backgroundForm);
      data.set('atf_background_async', '1');
      button.disabled = true;
      status.hidden = false;
      status.textContent = 'Сохранение фона…';

      try {
        const response = await fetch(backgroundForm.action, {method:'POST', body:data});
        const result = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (typeof atfShowRegistryReport === 'function') atfShowRegistryReport(backgroundForm, result);
        const saved = result.querySelector('[data-atf-bg-saved]');
        if (response.ok && saved) {
          window.location.assign(saved.dataset.atfBgSaved);
          return;
        }
        status.textContent = result.querySelector('[data-atf-bg-save-error]')?.textContent
          || (response.status === 413 ? 'Сервер отклонил размер запроса. Выберите файл меньшего размера.'
            : 'Сохранение не подтверждено. Проверьте сеанс ACP и повторите попытку.');
      } catch {
        status.textContent = 'Связь с сервером прервана. Сохранение не подтверждено.';
      }
      button.disabled = false;
      if (progress) progress.hidden = true;
      if (fileStatus && localImage) fileStatus.textContent = 'Выбранное изображение сохранено в форме.';
    });
  }

  if (preset) showPalette();
  render();
}
