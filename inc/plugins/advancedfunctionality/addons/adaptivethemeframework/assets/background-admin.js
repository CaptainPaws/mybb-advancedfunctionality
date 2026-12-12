'use strict';

const backgroundForm = document.querySelector('[data-atf-background-editor]');
if (backgroundForm) {
  const defaults = JSON.parse(backgroundForm.dataset.atfBackgroundEditor);
  const preview = backgroundForm.querySelector('[data-atf-bg-preview]');
  const preset = backgroundForm.querySelector('[data-atf-preview-preset]');
  const placeholder = preview.querySelector('[data-atf-preview-placeholder]');
  const ranges = backgroundForm.querySelectorAll('input[type="range"][data-atf-effect]');
  const savedImage = backgroundForm.dataset.atfImage;
  let localImage = '';
  let paletteKeys = [];

  const prefix = backgroundForm.dataset.atfEffectPrefix || 'atf_background_data[effects]';
  const field = key => backgroundForm.elements[prefix + '[' + key + ']'];
  const value = key => field(key)?.value ?? defaults[key];
  const set = (key, value) => preview.style.setProperty(key, value);

  function render() {
    const source = localImage || savedImage;
    preview.toggleAttribute('data-atf-bg-empty', !source);
    placeholder.hidden = Boolean(source);
    if (source) set('--atf-style-background-image', 'url(' + JSON.stringify(source) + ')');
    else preview.style.removeProperty('--atf-style-background-image');
    set('--atf-bg-filter', 'brightness(' + value('brightness') + '%) contrast(' + value('contrast')
      + '%) saturate(' + value('saturation') + '%) blur(' + value('blur') + 'px)');
    set('--atf-bg-shade-color', value('shade_color'));
    set('--atf-bg-vignette', value('vignette') + '%');
    set('--atf-bg-grain', Number(value('grain')) / 100);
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
  backgroundForm.addEventListener('click', event => {
    const position = event.target.closest('[data-atf-position]');
    if (position) {
      const [x, y] = position.dataset.atfPosition.split(',');
      field('x').value = x;
      field('y').value = y;
    } else if (event.target.hasAttribute('data-atf-reset-all')) {
      Object.entries(defaults).forEach(([key, value]) => { const input = field(key); if (input) input.value = value; });
    } else if (event.target.hasAttribute('data-atf-reset-effect')) {
      const key = event.target.dataset.atfResetEffect;
      field(key).value = defaults[key];
    } else return;
    render();
  });
  if (preset) showPalette();
  render();
}
