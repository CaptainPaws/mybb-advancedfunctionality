'use strict';

(() => {
  const editor = document.querySelector('[data-atf-forum-editor]');
  if (!editor) return;
  const form = editor.closest('form');
  const preview = editor.querySelector('.atf-acp-forum-preview .atf-index');
  const art = preview.querySelector('.atf-forum-card__art');
  const resource = form.elements.atf_forum_image_resource;
  const preset = editor.querySelector('[data-atf-forum-preview-preset]');
  const layout = editor.querySelector('[data-atf-forum-preview-layout]');
  let upload = '';
  let tokens = [];

  if (form.elements.atf_background_file) form.enctype = 'multipart/form-data';

  function render() {
    const choice = upload || resource.selectedOptions[0].dataset.image || editor.dataset.atfCurrentImage;
    const enabled = Boolean(choice) && form.elements.atf_forum_image_enabled.checked
      && !form.elements.atf_forum_image_remove.checked;
    art.hidden = !enabled;
    if (enabled) art.style.setProperty('--atf-forum-image', 'url(' + JSON.stringify(choice) + ')');
    else art.style.removeProperty('--atf-forum-image');

    const field = key => form.elements['atf_forum_image_effects[' + key + ']'];
    art.style.setProperty('--atf-forum-image-position', field('x').value + '% ' + field('y').value + '%');
    art.style.setProperty('--atf-forum-image-scale', Number(field('scale').value) / 100);
    art.style.setProperty('--atf-forum-image-filter', 'brightness(' + field('brightness').value
      + '%) saturate(' + field('saturation').value + '%)');
    editor.querySelectorAll('[data-atf-forum-effect]').forEach(input => {
      const key = input.dataset.atfForumEffect;
      const inherit = form.elements['atf_forum_inherit_' + key]?.checked;
      input.previousElementSibling.value = inherit ? 'По пресету' : input.value + '%';
      if (key !== 'shade' && key !== 'tint') return;
      const property = '--atf-card-' + key + '-strength';
      if (inherit) art.style.removeProperty(property);
      else art.style.setProperty(property, input.value + '%');
    });
    preview.dataset.layout = layout.value;
  }

  function applyPreset() {
    const palette = JSON.parse(preset.selectedOptions[0].dataset.tokens);
    tokens.forEach(token => preview.style.removeProperty(token));
    Object.entries(palette).forEach(([key, value]) => preview.style.setProperty(key, value));
    tokens = Object.keys(palette);
  }

  afAtfBindBackgroundUpload(form, source => {
    upload = source;
    render();
  });
  const removeButton = editor.querySelector('[data-atf-forum-remove]');
  const remove = form.elements.atf_forum_image_remove;
  function renderRemove() {
    removeButton.textContent = remove.checked ? 'Отменить удаление назначения' : 'Удалить назначение';
    removeButton.setAttribute('aria-pressed', String(remove.checked));
  }
  removeButton.hidden = false;
  remove.closest('label').hidden = true;
  removeButton.addEventListener('click', () => {
    remove.checked = !remove.checked;
    renderRemove();
    render();
  });
  renderRemove();
  editor.addEventListener('input', event => {
    const key = event.target.dataset.atfForumEffect;
    if (key === 'shade' || key === 'tint') form.elements['atf_forum_inherit_' + key].checked = false;
    render();
  });
  editor.addEventListener('change', render);
  preset.addEventListener('change', applyPreset);
  applyPreset();
  render();
})();
