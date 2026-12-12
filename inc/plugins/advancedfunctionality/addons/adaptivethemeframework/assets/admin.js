'use strict';

const hexColor = /^#[0-9a-f]{6}$/i;
const constructorForm = document.querySelector('[data-atf-constructor]');
if (constructorForm) {
  const meta = JSON.parse(constructorForm.dataset.atfConstructor);
  const preview = constructorForm.querySelector('.atf-acp-preview');
  const advancedSection = constructorForm.querySelector('[data-atf-advanced]');
  const field = name => constructorForm.elements['atf_preset_data[' + name + ']'];
  const groupField = (group, name) => constructorForm.elements['atf_preset_data[' + group + '][' + name + ']'];
  const primary = field('main');
  const colors = constructorForm.querySelectorAll('[data-atf-color]');

  function color(input) {
    return hexColor.test(input.value) ? input.value.toUpperCase() : '';
  }

  function render() {
    const advanced = field('mode').value === 'advanced';
    advancedSection.hidden = !advanced;
    const base = color(primary) || meta.seed;
    const main = (advanced && color(groupField('colors', 'crystal'))) || base;
    preview.style.setProperty('--atf-theme-accent', main);
    for (const [key, [, token]] of Object.entries(meta.zones)) {
      if (key === 'crystal') continue;
      const custom = advanced && color(groupField('colors', key));
      const recipe = meta.recipes[key];
      const derived = recipe ? (main === meta.seed && recipe.seed ? recipe.seed : recipe.derived) : '';
      if (custom || derived) preview.style.setProperty(token, custom || derived);
      else preview.style.removeProperty(token);
    }
    for (const [key, [, token]] of Object.entries(meta.levels)) {
      const range = groupField('levels', key);
      range.previousElementSibling.value = range.value + '%';
      if (key === 'glow') preview.style.setProperty(token, Number(range.value) / 100);
      else if (advanced) preview.style.setProperty(token, range.value + '%');
      else preview.style.removeProperty(token);
    }
    for (const group of colors) {
      const text = group.querySelector('input[type="text"]');
      const picker = group.querySelector('input[type="color"]');
      picker.value = color(text) || group.dataset.fallback;
    }
  }

  for (const group of colors) {
    const text = group.querySelector('input[type="text"]');
    group.querySelector('input[type="color"]').addEventListener('input', event => {
      text.value = event.target.value.toUpperCase();
    });
    group.querySelector('[data-atf-reset-color]').addEventListener('click', () => {
      text.value = text.required ? group.dataset.fallback : '';
      render();
    });
  }
  constructorForm.addEventListener('input', render);
  constructorForm.addEventListener('change', render);
  render();
}

const headerForm = document.querySelector('.atf-acp-header');
if (headerForm) {
  headerForm.querySelectorAll('[data-atf-delete]').forEach(button => {
    const checkbox = button.nextElementSibling.querySelector('input[type="checkbox"]');
    button.hidden = false;
    button.nextElementSibling.hidden = true;
    function update() {
      button.textContent = checkbox.checked ? 'Отменить удаление' : 'Удалить';
      button.setAttribute('aria-pressed', String(checkbox.checked));
      button.closest('.atf-acp-link').classList.toggle('atf-acp-link--removed', checkbox.checked);
    }
    button.addEventListener('click', () => { checkbox.checked = !checkbox.checked; update(); });
    update();
  });
  headerForm.addEventListener('click', event => {
    const control = event.target.closest('[data-atf-move]');
    if (!control) return;
    const row = control.closest('.atf-acp-link');
    const savedRows = Array.from(headerForm.querySelectorAll('.atf-acp-link:has([data-atf-move])'));
    const index = savedRows.indexOf(row);
    const other = savedRows[index + Number(control.dataset.atfMove)];
    if (!other) return;
    if (control.dataset.atfMove === '-1') other.before(row);
    else other.after(row);
    headerForm.querySelectorAll('.atf-acp-link input[name$="[order]"]').forEach((order, position) => {
      order.value = String((position + 1) * 10);
    });
    control.focus();
  });
}
