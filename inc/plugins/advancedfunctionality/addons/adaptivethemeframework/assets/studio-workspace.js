'use strict';
const afAtfSendPreview = (frame, type, value) => {
  const channel = frame?.dataset.atfPreviewChannel;
  if (!channel || !frame.contentWindow) return false;
  // The iframe has an opaque origin. It authenticates the parent and nonce.
  frame.contentWindow.postMessage({version:1, channel, type, value}, '*');
  return true;
};
(() => {
  const form = document.querySelector('[data-atf-draft]');
  if (!form) return;
  const labels = JSON.parse(form.dataset.atfDraft);
  const fields = [...form.querySelectorAll('[name=name],[data-token]')];
  const output = form.querySelector('output');
  const read = () => fields.map(field => field.value);
  let saved = read(), history = [saved], index = 0, timer, busy = false, blocked = false, last, time = 0;
  const dirty = () => fields.some((field, i) => field.value !== saved[i]);
  const preview = document.querySelector('[data-atf-token-preview]');
  function tokenText(value) {
    if (value === null || value === undefined) return '';
    if (typeof value !== 'object') return String(value);
    return value.ref ?? String(value.value) + value.unit;
  }
  function typedValue(field) {
    const value = field.value.trim();
    if (value === '') return null;
    if (field.dataset.tokenType === 'dimension') {
      const match = /^([0-9]+(?:\.[0-9]+)?)([a-z]+)$/.exec(value);
      if (match && Number.isFinite(Number(match[1]))) return {value: Number(match[1]), unit: match[2]};
    }
    if (field.dataset.tokenType === 'number' && /^(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/.test(value)
        && Number.isFinite(Number(value))) {
      return Number(value);
    }
    return value;
  }
  function refreshPreview(result) {
    if (preview && typeof result.tokenCss === 'string' && !afAtfSendPreview(preview,'tokens',result.tokenCss)) {
      preview.srcdoc = preview.srcdoc.replace(/(<style id="atf-preview-tokens">)[\s\S]*?(<\/style>)/,
        (_, open, close) => open + result.tokenCss + close);
    }
    if (!result.tokens) return;
    form.querySelectorAll('[data-token-row]').forEach(row => {
      const id = row.dataset.tokenRow;
      const origin = result.tokens.provenance[id];
      row.querySelector('[data-effective]').textContent = tokenText(result.tokens.values[id]);
      row.querySelector('[data-origin]').textContent = origin.reference
        ? [origin.source, origin.reference, origin.valueSource].join(' → ') : origin.source;
      row.querySelector('[data-dependents]').textContent = (result.tokens.dependents[id] || []).join(', ');
    });
  }
  function schedule() {
    clearTimeout(timer);
    form.querySelector('[data-back]').disabled = !index;
    form.querySelector('[data-forward]').disabled = index === history.length - 1;
    if (blocked) return;
    output.value = dirty() ? labels.dirty : labels.saved;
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
      [field.dataset.token, typedValue(field)])), null, 2);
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
        feedback.value = labels.conflict;
        return;
      }
      try {
        const values = JSON.parse(area.value);
        if (!values || Array.isArray(values) || Object.keys(values).length !== tokens.length) throw Error();
        for (const field of tokens) {
          const key = field.dataset.token, value = values[key];
          const dimension = field.dataset.tokenType === 'dimension' && value && !Array.isArray(value)
            && Object.keys(value).length === 2 && Number.isFinite(value.value) && typeof value.unit === 'string'
            && /^[a-z]+$/.test(value.unit);
          const reference = value && !Array.isArray(value) && Object.keys(value).length === 1
            && typeof value.ref === 'string';
          if (value !== null && typeof value !== 'string' &&
              !(field.dataset.tokenType === 'number' && Number.isFinite(value)) && !dimension && !reference) {
            feedback.value = labels.invalid + key;
            return;
          }
        }
        tokens.forEach(field => { field.value = tokenText(values[field.dataset.token]); });
        last = null;
        change(area);
        load();
      } catch { feedback.value = labels.json; }
    });
    load();
  }
  async function save() {
    clearTimeout(timer);
    if (busy || blocked || !dirty() || !form.checkValidity()) return;
    const current = read(), data = new FormData(form), patch = {};
    fields.forEach((field, i) => {
      if (field.dataset.token && current[i] !== saved[i]) patch[field.dataset.token] = typedValue(field);
    });
    data.set('patch', JSON.stringify(patch));
    busy = true;
    output.value = labels.saving;
    try {
      const response = await fetch(form.action, {method:'POST', body:data, credentials:'same-origin'});
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const result = JSON.parse(page.querySelector('[data-atf-response]').textContent);
      if (result.code === 422) { output.value = labels.invalid_draft; return; }
      if (result.code === 409) {
        blocked = true;
        output.value = labels.conflict;
        const diagnostic = document.createElement('code');
        diagnostic.textContent = result.diagnosticId || '';
        output.after(diagnostic);
        return;
      }
      if (!result.ok || result.data.editVersion !== Number(data.get('expectedVersion')) + 1) throw Error();
      document.querySelectorAll('form [name=expectedVersion]').forEach(input => {
        if (input.form.action === form.action && input.form.elements.source?.value === data.get('source')
            && input.form.elements.revision?.value === data.get('revision')) input.value = result.data.editVersion;
      });
      refreshPreview(result.data);
      saved = current;
      last = null;
      schedule();
    } catch {
      blocked = true;
      output.value = labels.save_failed;
    } finally { busy = false; }
  }
  form.addEventListener('submit', event => { event.preventDefault(); save(); });
  document.addEventListener('submit', event => {
    if (event.target !== form && event.target.action === form.action && (busy || dirty() || blocked)) {
      event.preventDefault();
      output.value = labels.save_first;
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
      if (armed || status.value === labels.playing) status.value = labels.stopped;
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
        status.value = labels.static_sample;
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
      status.value = labels.playing;
      armed = false;
    };
    panel.querySelector('[data-play]').onclick = () => {
      cancelActive?.();
      cancelActive = stop;
      armed = true;
      if (fields.trigger.value === 'visible' || reduced.matches) run();
      else status.value = fields.trigger.value === 'hover' ? labels.hover : labels.focus;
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
      if ([1, 1.25, 1.5, 2, 4].includes(scale)) frame.srcdoc = initial.replace('style="zoom:1"', 'style="zoom:' + scale + '"');
    });
  }
}

(() => {
  const form = document.querySelector('[data-atf-playground]');
  const button = form?.querySelector('[data-atf-load-fragment]');
  const preview = document.querySelector('[data-atf-token-preview]');
  if (!button || !preview) return;
  const status = form.querySelector('[data-atf-fragment-status]');
  button.addEventListener('click', async () => {
    button.disabled = true;
    status.value = '';
    try {
      const url = new URL(form.dataset.atfPlayground, document.baseURI);
      const controls = new FormData(form);
      if (preview.dataset.atfFramedComponent && preview.dataset.atfFramedComponent !== controls.get('component')) {
        form.requestSubmit();
        return;
      }
      for (const key of ['component', 'variants', 'sizes', 'states']) url.searchParams.set(key, controls.get(key));
      const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store'});
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const result = JSON.parse(page.querySelector('[data-atf-response]').textContent);
      if (!result.ok || typeof result.data.fragment !== 'string') throw Error();
      if (!afAtfSendPreview(preview,'fragment',result.data.fragment)) {
        preview.srcdoc = preview.srcdoc.replace(/(<!-- atf-fragment-start -->)[\s\S]*?(<!-- atf-fragment-end -->)/,
          (_, start, end) => start + result.data.fragment + end);
      }
    } catch {
      status.value = status.dataset.error;
    } finally {
      button.disabled = false;
    }
  });
})();


(() => {
  const preview = document.querySelector('[data-atf-adaptive-frame]');
  const form = document.querySelector('[data-atf-playground]');
  if (!preview || !form || !('ResizeObserver' in window)) return;
  const baseline = new URL(location.href);
  const selected = new FormData(form);
  baseline.search = new URLSearchParams(selected).toString();
  let renderedWidth = Number(preview.dataset.atfAdaptiveFrame), timer, request;
  const update = () => {
    clearTimeout(timer);
    const width = preview.clientWidth;
    if (width === renderedWidth || width < 1 || document.activeElement === preview) {
      if (request) request.abort();
      return;
    }
    timer = setTimeout(async () => {
      request?.abort();
      request = new AbortController();
      const controller = request;
      const url = new URL(baseline);
      url.searchParams.set('frameWidth', String(width));
      try {
        const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', signal: controller.signal});
        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = doc.querySelector('[data-atf-adaptive-frame]');
        if (!next || controller.signal.aborted || preview.clientWidth !== width || document.activeElement === preview) return;
        renderedWidth = Number(next.dataset.atfAdaptiveFrame);
        if (renderedWidth === width) {
          preview.dataset.atfPreviewChannel = next.dataset.atfPreviewChannel || '';
          preview.srcdoc = next.srcdoc;
        }
      } catch (error) {
        // Keep the verified plan on network failure.
      } finally {
        if (request === controller) request = null;
      }
    }, 200);
  };
  new ResizeObserver(update).observe(preview);
  preview.addEventListener('blur', update);
})();


// A locally approved editor can subscribe before focus. No dependency is
// assumed and the native textarea remains the default.
document.addEventListener('focusin', event => {
  const textarea = event.target.closest?.('textarea[data-atf-expert-editor]');
  if (!textarea || textarea.dataset.atfEditorOpened) return;
  textarea.dataset.atfEditorOpened = 'true';
  textarea.dispatchEvent(new CustomEvent('af:atf:expert-editor-open', {bubbles:true}));
});

(() => {
  const workspace = document.querySelector('[data-atf-workspace]');
  if (!workspace) return;
  const search = workspace.querySelector('[data-atf-family-search]');
  const filter = workspace.querySelector('[data-atf-family-filter]');
  const filterFamilies = () => {
    const needle = search.value.trim().toLocaleLowerCase();
    for (const row of workspace.querySelectorAll('[data-atf-family-row]')) {
      row.hidden = !row.textContent.toLocaleLowerCase().includes(needle)
        || (filter.value && ![row.dataset.origin, row.dataset.state].includes(filter.value));
    }
  };
  search?.addEventListener('input', filterFamilies);
  filter?.addEventListener('change', filterFamilies);
  const inspectorSearch = workspace.querySelector('[data-atf-token-search]');
  inspectorSearch?.addEventListener('input', () => {
    const needle = inspectorSearch.value.trim().toLowerCase();
    for (const row of workspace.querySelectorAll('[data-atf-token-field]')) {
      row.hidden = !row.dataset.atfTokenField.includes(needle);
    }
  });
  for (const button of workspace.querySelectorAll('[data-atf-workspace-command]')) {
    const control = workspace.querySelector('[data-' + button.dataset.atfWorkspaceCommand + ']');
    if (!control) continue;
    button.disabled = control.disabled;
    const mirror = new MutationObserver(() => { button.disabled = control.disabled; });
    mirror.observe(control, {attributes:true, attributeFilter:['disabled']});
    button.addEventListener('click', () => control.click());
  }
  const modes = [...workspace.querySelectorAll('[data-atf-mode]')];
  const sections = [...workspace.querySelectorAll('[data-atf-workspace-mode]')];
  function mode(value) {
    for (const section of sections) section.hidden = value === 'easy'
      || (section.dataset.atfWorkspaceMode === 'expert' && value !== 'expert');
    for (const button of modes) button.setAttribute('aria-pressed', String(button.dataset.atfMode === value));
  }
  for (const button of modes) button.addEventListener('click', () => mode(button.dataset.atfMode));
  for (const link of workspace.querySelectorAll('.atf-studio-tree a')) {
    link.addEventListener('click', () => {
      const target = document.getElementById(link.hash.slice(1));
      if (target?.hidden && modes.some(button => button.dataset.atfMode === 'advanced')) mode('advanced');
    });
  }
  mode('easy');
})();
