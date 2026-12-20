'use strict';
(() => {
  const form = document.querySelector('[data-atf-draft]');
  if (!form) return;
  const fields = [...form.querySelectorAll('[name=name],[data-token]')];
  const output = form.querySelector('output');
  const read = () => fields.map(field => field.value);
  let saved = read(), history = [saved], index = 0, timer, busy = false, blocked = false, last, time = 0;
  const dirty = () => fields.some((field, i) => field.value !== saved[i]);
  const preview = document.querySelector('[data-preview-vars]');
  const original = preview?.srcdoc;
  const cssNames = JSON.parse(preview?.dataset.previewVars || '{}');
  function refreshPreview() {
    if (!preview) return;
    let css = '';
    for (const field of fields) {
      const name = cssNames[field.dataset.token];
      if (name && /^#[0-9a-f]{6}([0-9a-f]{2})?$/i.test(field.value)) css += name + ':' + field.value + ';';
    }
    preview.srcdoc = original.replace('</style>', 'body.atf-active{' + css + '}</style>');
  }
  function schedule() {
    refreshPreview();
    clearTimeout(timer);
    form.querySelector('[data-back]').disabled = !index;
    form.querySelector('[data-forward]').disabled = index === history.length - 1;
    if (blocked) return;
    output.value = dirty() ? 'Есть изменения' : 'Сохранено';
    if (dirty()) timer = setTimeout(save, 1800);
  }
  function change(field) {
    const now = Date.now();
    history.splice(index + 1);
    if (last === field && now - time < 500 && index) history[index] = read();
    else { history.push(read()); index++; }
    if (history.length > 100) { history.shift(); index--; }
    last = field;
    time = now;
    schedule();
  }
  form.addEventListener('input', event => {
    if (fields.includes(event.target)) change(event.target);
  });
  form.addEventListener('click', event => {
    if (event.target.matches('[data-reset]')) {
      const field = event.target.closest('p').querySelector('input');
      field.value = '';
      change(field);
    } else if (event.target.matches('[data-back],[data-forward]')) {
      index += event.target.matches('[data-back]') ? -1 : 1;
      fields.forEach((field, i) => { field.value = history[index][i]; });
      last = null;
      schedule();
    }
  });
  const editor = form.querySelector('[data-atf-json]');
  if (editor) {
    const area = editor.querySelector('textarea'), feedback = editor.querySelector('output');
    const tokens = fields.filter(field => field.dataset.token).sort((a, b) =>
      a.dataset.token < b.dataset.token ? -1 : 1);
    const serialize = () => JSON.stringify(Object.fromEntries(tokens.map(field =>
      [field.dataset.token, field.value || null])), null, 2);
    let base;
    const load = () => {
      area.value = base = serialize();
      feedback.value = '';
    };
    editor.querySelector('[data-read]').addEventListener('click', load);
    editor.addEventListener('toggle', () => {
      if (editor.open && area.value === base) load();
    });
    editor.querySelector('[data-apply]').addEventListener('click', () => {
      if (serialize() !== base) {
        feedback.value = 'Форма изменилась. Сравните значения и загрузите текущую версию.';
        return;
      }
      try {
        const values = JSON.parse(area.value);
        if (!values || Array.isArray(values) || Object.keys(values).length !== tokens.length) throw Error();
        for (const field of tokens) {
          const key = field.dataset.token, value = values[key];
          if (value !== null && (typeof value !== 'string' ||
              (!/^#[a-f0-9]{6}([a-f0-9]{2})?$/i.test(value) &&
              !(key === 'button.surface' && ['color.surface','color.accent'].includes(value))))) {
            feedback.value = 'Недопустимое значение ' + key;
            return;
          }
        }
        tokens.forEach(field => { field.value = values[field.dataset.token] ?? ''; });
        last = null;
        change(area);
        load();
      } catch { feedback.value = 'Проверьте JSON и набор ключей.'; }
    });
    load();
  }
  async function save() {
    clearTimeout(timer);
    if (busy || blocked || !dirty() || !form.checkValidity()) return;
    const current = read(), data = new FormData(form), patch = {};
    fields.forEach((field, i) => {
      if (field.dataset.token && current[i] !== saved[i]) patch[field.dataset.token] = current[i] || null;
    });
    data.set('patch', JSON.stringify(patch));
    busy = true;
    output.value = 'Сохранение…';
    try {
      const response = await fetch(form.action, {method:'POST', body:data, credentials:'same-origin'});
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const result = JSON.parse(page.querySelector('[data-atf-response]').textContent);
      if (result.code === 422) { output.value = 'Проверьте имя и значения токенов'; return; }
      if (!result.ok || result.data.editVersion !== Number(data.get('expectedVersion')) + 1) throw Error();
      document.querySelectorAll('form [name=expectedVersion]').forEach(input => {
        if (input.form.action === form.action && input.form.elements.source?.value === data.get('source')
            && input.form.elements.revision?.value === data.get('revision')) input.value = result.data.editVersion;
      });
      saved = current;
      last = null;
      schedule();
    } catch {
      blocked = true;
      output.value = 'Запись не подтверждена. Скопируйте изменения и обновите страницу.';
    } finally { busy = false; }
  }
  form.addEventListener('submit', event => { event.preventDefault(); save(); });
  document.addEventListener('submit', event => {
    if (event.target !== form && event.target.action === form.action && (busy || dirty() || blocked)) {
      event.preventDefault();
      output.value = 'Сначала подтвердите сохранение черновика';
    }
  });
  window.addEventListener('beforeunload', event => {
    if (dirty() || busy) { event.preventDefault(); event.returnValue = ''; }
  });
  schedule();
})();

(() => {
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  let cancelActive;
  for (const panel of document.querySelectorAll('[data-motion]')) {
    const fields = panel.form.elements;
    const sample = panel.querySelector('[data-sample]');
    const glow = sample.querySelector('span');
    const status = panel.querySelector('output');
    let animation, armed = false;
    const stop = () => {
      animation?.cancel();
      animation = null;
      if (armed || status.value === 'Идёт предпросмотр') status.value = 'Остановлено';
      armed = false;
    };
    const paint = () => {
      sample.style.backgroundColor = fields.base.value;
      glow.style.color = fields.highlight.value;
      glow.style.textShadow = '0 0 6px ' + fields.highlight.value;
    };
    const run = () => {
      if (!armed) return;
      if (reduced.matches || document.hidden || !glow.animate) {
        stop();
        status.value = 'Доступен статический образец';
        return;
      }
      const timing = {direction: fields.direction.value, easing: fields.easing.value};
      for (const key of ['duration','delay','iterations','intensity']) {
        if (!fields[key].reportValidity()) return stop();
        timing[key] = fields[key].valueAsNumber;
      }
      const low = 1 - timing.intensity / 100;
      delete timing.intensity;
      animation = glow.animate([{opacity:low}, {opacity:1}, {opacity:low}], timing);
      animation.onfinish = stop;
      status.value = 'Идёт предпросмотр';
      armed = false;
    };
    panel.querySelector('[data-play]').onclick = () => {
      cancelActive?.();
      cancelActive = stop;
      armed = true;
      if (fields.trigger.value === 'visible' || reduced.matches) run();
      else status.value = fields.trigger.value === 'hover' ? 'Наведите указатель на образец' : 'Переведите фокус на образец';
    };
    panel.querySelector('[data-stop]').onclick = stop;
    sample.onmouseenter = () => { if (fields.trigger.value === 'hover') run(); };
    sample.onfocus = () => { if (fields.trigger.value === 'focus') run(); };
    sample.onmouseleave = () => { if (fields.trigger.value === 'hover') stop(); };
    sample.onblur = () => { if (fields.trigger.value === 'focus') stop(); };
    panel.form.addEventListener('input', () => { stop(); paint(); });
    panel.closest('details').addEventListener('toggle', stop);
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(entries => {
        if (!entries[0].isIntersecting) stop();
      }).observe(sample);
    }
    paint();
  }
  reduced.addEventListener('change', () => cancelActive?.());
  document.addEventListener('visibilitychange', () => cancelActive?.());
})();

for (const panel of document.querySelectorAll('[data-geometry]')) {
  const frame = panel.querySelector('iframe');
  const initial = frame.srcdoc;
  for (const button of panel.querySelectorAll('[data-scale]')) {
    button.addEventListener('click', () => {
      const scale = Number(button.dataset.scale);
      if ([1, 2, 4].includes(scale)) frame.srcdoc = initial.replace('style="zoom:1"', 'style="zoom:' + scale + '"');
    });
  }
}
