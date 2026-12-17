'use strict';

const headerForm = document.querySelector('[data-af-fastnews-panel-form]');
if (headerForm) {
  const navigationMode = headerForm.elements.namedItem('navigation[mode]');
  if (navigationMode) {
    const settings = headerForm.querySelectorAll('[data-afn-nav-modes]');
    const syncNavigation = () => {
      for (const setting of settings) {
        setting.hidden = !setting.dataset.afnNavModes.split(' ').includes(navigationMode.value);
        for (const control of setting.querySelectorAll('input, select')) control.disabled = setting.hidden;
      }
    };
    navigationMode.addEventListener('change', syncNavigation);
    syncNavigation();
  }
  const leaderboardPeriod = headerForm.elements.namedItem('leaderboard[period]');
  if (leaderboardPeriod) {
    const dates = headerForm.querySelectorAll('[data-afn-leaderboard-date]');
    const syncDates = () => {
      for (const date of dates) date.hidden = leaderboardPeriod.value !== 'custom';
    };
    leaderboardPeriod.addEventListener('change', syncDates);
    syncDates();
  }
  const featuredMode = headerForm.elements.namedItem('featured[mode]');
  if (featuredMode) {
    const controls = headerForm.querySelectorAll('[data-afn-featured-modes]');
    const syncFeatured = () => {
      for (const control of controls) control.hidden = control.dataset.afnFeaturedModes !== featuredMode.value;
    };
    featuredMode.addEventListener('change', syncFeatured);
    syncFeatured();
  }
  headerForm.querySelectorAll('[data-atf-delete]').forEach(button => {
    const checkbox = button.nextElementSibling.querySelector('input[type="checkbox"]');
    button.hidden = false;
    button.nextElementSibling.hidden = true;
    function update() {
      button.textContent = checkbox.checked ? headerForm.dataset.undoDeleteLabel : headerForm.dataset.deleteLabel;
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
    const typeField = logo.elements.namedItem('logo[type]');
    const presets = logo.elements.namedItem('logo[preset]');
    const sync = () => {
      const type = typeField.value;
      if (type !== 'legacy' && !presets.value) presets.value = 'center';
      const preset = presets.value;
      const animate = logo.querySelector('input[type="checkbox"][name="logo[animate]"]').checked;
      for (const group of conditional) {
        group.hidden = (group.dataset.afnTypes && !group.dataset.afnTypes.split(' ').includes(type))
          || (group.dataset.afnPresets && !group.dataset.afnPresets.split(' ').includes(preset))
          || (group.hasAttribute('data-afn-animate') && !animate) || false;
      }
      for (const control of controls) control.disabled = !!control.closest('[hidden]');
    };
    logo.addEventListener('change', event => {
      if (event.target.name === 'logo[preset]' && typeField.value === 'legacy') typeField.value = 'text';
      if (event.target === typeField && typeField.value === 'legacy') {
        for (const preset of presets) preset.checked = false;
      }
      sync();
    });
    sync();
  }

  const zones = document.querySelector('.af-fastnews-zones');
  if (!zones) return;
  let dragged;

  for (const heading of zones.querySelectorAll('[data-afn-block] > h4')) {
    heading.draggable = true;
    heading.querySelector('a').draggable = false;
  }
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
  const width = editor?.elements.namedItem('display[width]');
  if (!position || !zone || !width) return;
  const sync = () => {
    const hero = (zone.value || position.dataset.afnAnchor) === 'hero';
    const fullWidth = (width.value || position.dataset.afnInheritedWidth) === '12';
    position.querySelector('[data-afn-hero-positions]').hidden = !hero;
    position.querySelector('[data-afn-flow-note]').hidden = hero;
    position.querySelector('[data-afn-width-note]').hidden = !fullWidth;
    position.toggleAttribute('data-afn-full-width', fullWidth);
  };
  zone.addEventListener('change', sync);
  width.addEventListener('change', sync);
  sync();
})();

(() => {
  const preview = document.querySelector('.af-fastnews-preview-window');
  if (!preview) return;
  const viewport = document.querySelector('#fastnews-panel-preview select[name="afn_viewport"]');
  const close = preview.querySelector('[data-afn-preview-close]');
  let lastSize = viewport.value === 'full' ? 'scope' : viewport.value;

  function change(size) {
    preview.dataset.afnViewport = size === 'scope' ? preview.dataset.afnScopeViewport : size;
    if (size !== 'full') {
      lastSize = size;
      return;
    }
    if (typeof preview.showModal !== 'function') return;
    preview.removeAttribute('open');
    preview.showModal();
    close.hidden = false;
    close.focus();
  }
  function exit() {
    preview.close();
    preview.show();
    close.hidden = true;
    viewport.value = lastSize;
    preview.dataset.afnViewport = lastSize === 'scope' ? preview.dataset.afnScopeViewport : lastSize;
    viewport.focus();
  }

  viewport.addEventListener('change', () => {
    if (viewport.value === 'scope' || preview.hasAttribute('data-afn-follow-scope')) {
      viewport.form.requestSubmit();
      return;
    }
    change(viewport.value);
  });
  close.addEventListener('click', exit);
  preview.addEventListener('cancel', event => {
    event.preventDefault();
    exit();
  });
  if (preview.dataset.afnViewport === 'full') change('full');
})();


(() => {
  const region = document.querySelector('[data-afn-editor-region]');
  const forms = [...(region?.querySelectorAll('[data-af-fastnews-panel-form], [data-afn-logo]') ?? [])];
  if (!forms.length) return;

  // Compare submitted values so reverting a field clears the pending warning.
  const values = form => JSON.stringify([...new FormData(form)].map(([name, value]) => [
    name, value instanceof File ? (value.name ? [value.name, value.size, value.lastModified] : null) : value,
  ]));
  const initial = new Map(forms.map(form => [form, values(form)]));
  let submitted;
  region.addEventListener('submit', event => {
    if (initial.has(event.target)) submitted = event.target;
  });
  region.addEventListener('invalid', event => {
    for (let parent = event.target.parentElement; parent && parent !== region; parent = parent.parentElement) {
      if (parent instanceof HTMLDetailsElement) parent.open = true;
    }
  }, true);
  window.addEventListener('beforeunload', event => {
    if (forms.some(form => form !== submitted && (form.hasAttribute('data-afn-unsaved') || initial.get(form) !== values(form)))) {
      event.preventDefault();
      event.returnValue = '';
    }
    submitted = undefined;
  });
})();
