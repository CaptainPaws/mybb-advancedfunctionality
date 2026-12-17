'use strict';

const headerForm = document.querySelector('[data-af-fastnews-panel-form]');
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

(() => {
  const logo = document.querySelector('[data-afn-logo]');
  if (logo) {
    const conditional = logo.querySelectorAll('[data-afn-types], [data-afn-presets], [data-afn-animate]');
    const controls = logo.querySelectorAll('[data-afn-types] :is(input, select), [data-afn-presets] :is(input, select)');
    const sync = () => {
      const type = logo.elements.namedItem('logo[type]').value;
      const preset = logo.elements.namedItem('logo[preset]').value;
      const animate = logo.querySelector('input[type="checkbox"][name="logo[animate]"]').checked;
      for (const group of conditional) {
        group.hidden = (group.dataset.afnTypes && !group.dataset.afnTypes.split(' ').includes(type))
          || (group.dataset.afnPresets && !group.dataset.afnPresets.split(' ').includes(preset))
          || (group.hasAttribute('data-afn-animate') && !animate) || false;
      }
      for (const control of controls) control.disabled = !!control.closest('[hidden]');
    };
    logo.addEventListener('change', sync);
    sync();
  }

  const zones = document.querySelector('.af-fastnews-zones');
  if (!zones) return;
  let dragged;

  for (const heading of zones.querySelectorAll('[data-afn-block] > h4')) heading.draggable = true;
  zones.addEventListener('dragstart', event => {
    const heading = event.target.closest('[data-afn-block] > h4');
    if (!heading) return;
    dragged = heading.parentElement;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', dragged.dataset.afnBlock);
  });
  zones.addEventListener('dragend', () => { dragged = null; });
  zones.addEventListener('dragover', event => {
    if (dragged && event.target.closest('[data-afn-zone-list]')) {
      event.preventDefault();
      event.dataTransfer.dropEffect = 'move';
    }
  });
  zones.addEventListener('drop', event => {
    const zone = event.target.closest('[data-afn-zone-list]');
    if (!dragged || !zone) return;
    event.preventDefault();
    const before = event.target.closest('[data-afn-block]');
    if (before === dragged) return;
    const form = dragged.querySelector('form');
    form.elements.namedItem('target_zone').value = zone.dataset.afnZoneList;
    const position = document.createElement('input');
    position.type = 'hidden';
    position.name = 'before';
    position.value = before?.dataset.afnBlock ?? '';
    form.append(position);
    form.requestSubmit(form.querySelector('button[value="move"]'));
  });
})();

(() => {
  const editor = document.getElementById('fastnews-block-editor');
  const position = editor?.querySelector('[data-afn-anchor]');
  const zone = editor?.elements.namedItem('display[zone]');
  if (!position || !zone) return;
  const sync = () => { position.hidden = (zone.value || position.dataset.afnAnchor) !== 'hero'; };
  zone.addEventListener('change', sync);
  sync();
})();
