'use strict';

const backgroundForm = document.querySelector('[data-atf-background-editor]');
if (backgroundForm) {
  const defaults = JSON.parse(backgroundForm.dataset.atfBackgroundEditor);
  const preview = backgroundForm.querySelector('[data-atf-bg-preview]');
  const preset = backgroundForm.querySelector('[data-atf-preview-preset]');
  const placeholder = preview.querySelector('[data-atf-preview-placeholder]');
  const file = backgroundForm.elements.atf_background_file;
  const drop = backgroundForm.querySelector('[data-atf-drop]');
  const clear = backgroundForm.querySelector('[data-atf-cancel-file]');
  const status = backgroundForm.querySelector('[data-atf-file-status]');
  const progress = backgroundForm.querySelector('progress');
  const ranges = backgroundForm.querySelectorAll('input[type="range"][data-atf-effect]');
  const limit = Number(backgroundForm.dataset.atfUploadLimit);
  const savedImage = backgroundForm.dataset.atfImage;
  let localImage = '';
  let pendingImage = '';
  let paletteKeys = [];

  const field = key => backgroundForm.elements['atf_background_data[effects][' + key + ']'];
  const value = key => field(key).value;
  const set = (key, value) => preview.style.setProperty(key, value);

  function render() {
    const source = localImage || savedImage;
    preview.toggleAttribute('data-atf-bg-empty', !source);
    placeholder.hidden = Boolean(source);
    if (source) set('--atf-style-background-image', 'url(' + JSON.stringify(source) + ')');
    else preview.style.removeProperty('--atf-style-background-image');
    set('--atf-bg-filter', 'brightness(' + value('brightness') + '%) contrast(' + value('contrast')
      + '%) saturate(' + value('saturation') + '%) blur(' + value('blur') + 'px)');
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

  function clearLocalImage() {
    if (pendingImage) URL.revokeObjectURL(pendingImage);
    if (localImage) URL.revokeObjectURL(localImage);
    pendingImage = '';
    localImage = '';
  }

  function rejectFile(message) {
    clearLocalImage();
    file.value = '';
    clear.hidden = true;
    status.textContent = message;
    render();
  }

  function selectFile() {
    clearLocalImage();
    const selected = file.files[0];
    if (!selected) {
      rejectFile('');
      return;
    }
    if (selected.size > limit) {
      rejectFile('Размер файла превышает допустимый лимит загрузки.');
      return;
    }
    if (selected.type && !file.accept.split(',').includes(selected.type)) {
      rejectFile('Этот формат изображения не поддерживается сервером.');
      return;
    }

    clear.hidden = false;
    status.textContent = 'Подготовка предпросмотра…';
    const url = URL.createObjectURL(selected);
    pendingImage = url;
    const image = new Image();
    image.onload = () => {
      if (pendingImage !== url) return;
      const {naturalWidth:width, naturalHeight:height} = image;
      if (Math.max(width, height) > 4096 || width * height > 12000000) {
        rejectFile('Допустимо до 4096 пикселей по стороне и до 12 мегапикселей.');
        return;
      }
      pendingImage = '';
      localImage = url;
      status.textContent = width + ' × ' + height + ' px · ' + (selected.size / 1024).toFixed(1) + ' КБ';
      render();
    };
    image.onerror = () => {
      if (pendingImage === url) rejectFile('Браузер не смог прочитать изображение. Выберите другой файл.');
    };
    image.src = url;
  }

  file.addEventListener('change', selectFile);
  clear.addEventListener('click', () => rejectFile('Выбор файла отменён.'));
  drop.addEventListener('dragover', event => {
    event.preventDefault();
    drop.classList.add('atf-acp-bg-drop--active');
  });
  drop.addEventListener('dragleave', event => {
    if (!drop.contains(event.relatedTarget)) drop.classList.remove('atf-acp-bg-drop--active');
  });
  drop.addEventListener('drop', event => {
    event.preventDefault();
    drop.classList.remove('atf-acp-bg-drop--active');
    const files = event.dataTransfer.files;
    if (files.length !== 1) {
      rejectFile('Перетащите один файл.');
      return;
    }
    file.files = files;
    selectFile();
  });
  preset.addEventListener('change', showPalette);
  backgroundForm.addEventListener('input', event => {
    if (event.target.hasAttribute('data-atf-effect')) render();
  });
  backgroundForm.addEventListener('click', event => {
    if (event.target.hasAttribute('data-atf-reset-all')) {
      Object.entries(defaults).forEach(([key, value]) => { field(key).value = value; });
    } else if (event.target.hasAttribute('data-atf-reset-effect')) {
      const key = event.target.dataset.atfResetEffect;
      field(key).value = defaults[key];
    } else return;
    render();
  });
  backgroundForm.addEventListener('submit', event => {
    if (pendingImage) {
      event.preventDefault();
      status.textContent = 'Дождитесь подготовки предпросмотра.';
    } else if (file.files.length) {
      progress.hidden = false;
      status.textContent = 'Загрузка и обработка изображения…';
    }
  });
  window.addEventListener('pageshow', () => { progress.hidden = true; });
  showPalette();
  render();
}
