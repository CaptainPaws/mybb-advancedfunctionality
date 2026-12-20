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
  const version = form.elements.expectedVersion;
  const workspace = form.closest('[data-atf-workspace]');
  const conflict = workspace.querySelector('[data-atf-draft-conflict]');
  const historyActions = new Set(['families.edit','families.rename','families.defaults','families.recipe',
    'families.layout','families.template','fonts.assign','fonts.reset','families.restore','backup.restore']);
  const storageKey = 'af-atf-history:' + form.dataset.atfDraftKey;
  let saved = read(), history = [], cursor = 0, pending = [saved], pendingIndex = 0, lastField, lastEdit = 0,
    timer, busy = false, blocked = false, dragging;
  try {
    const stored = JSON.parse(sessionStorage.getItem(storageKey));
    if (stored?.version === version.value) ({history, cursor} = stored);
  } catch { /* The editor also works with no browser storage. */ }
  const dirty = () => fields.some((field, i) => field.value !== saved[i]);
  const controls = editor => [...editor.elements].filter(field => field.name && !field.disabled &&
    ['INPUT','TEXTAREA','SELECT'].includes(field.tagName) && !['hidden','file','submit','button'].includes(field.type));
  const valueOf = field => field.type === 'checkbox' || field.type === 'radio' ? field.checked : field.value;
  const setValue = (field, value) => {
    if (typeof value === 'boolean') field.checked = value;
    else field.value = value;
  };
  const baseline = new WeakMap();
  const stale = new WeakSet();
  function bookmark(editor) {
    for (const field of controls(editor)) baseline.set(field, valueOf(field));
  }
  for (const editor of workspace.querySelectorAll('form')) bookmark(editor);
  function remember() {
    try { sessionStorage.setItem(storageKey, JSON.stringify({version:version.value, history, cursor})); }
    catch { /* Large checkpoints remain usable in this workspace. */ }
  }
  const versionLabel = form.querySelector('[data-atf-version]');
  function showVersion() {
    versionLabel.value = form.dataset.atfVersionLabel + ' #' + version.value;
  }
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
    form.querySelector('[data-back]').disabled = busy || blocked || (!pendingIndex && cursor === 0);
    form.querySelector('[data-forward]').disabled = busy || blocked || (pendingIndex === pending.length - 1 && (dirty() || cursor === history.length));
    if (blocked || busy) return;
    output.value = dirty() ? labels.dirty : labels.saved;
    if (dirty() && !dragging) timer = setTimeout(save, 1800);
  }
  function change(field) {
    const now = Date.now();
    pending.splice(pendingIndex + 1);
    if (pendingIndex && lastField === field && (dragging || now - lastEdit < 900)) pending[pendingIndex] = read();
    else {
      pending.push(read());
      if (pending.length > 100) pending.splice(1,1);
      pendingIndex = pending.length - 1;
    }
    lastField = field;
    lastEdit = now;
    blocked = !conflict.hidden;
    schedule();
  }
  form.addEventListener('input', event => {
    if (fields.includes(event.target)) change(event.target);
  });
  form.addEventListener('pointerdown', event => {
    if (event.target.matches('input[type=range][data-token]')) {
      dragging = event.target;
      clearTimeout(timer);
    }
  });
  for (const event of ['pointerup','pointercancel']) window.addEventListener(event, () => {
    if (dragging) { dragging = null; schedule(); }
  });
  form.addEventListener('click', event => {
    if (event.target.matches('[data-reset]')) {
      const field = event.target.closest('p').querySelector('input');
      field.value = '';
      change(field);
    } else if (event.target.matches('[data-back],[data-forward]')) {
      const undo = event.target.matches('[data-back]');
      if (undo ? pendingIndex > 0 : pendingIndex < pending.length - 1) {
        pendingIndex += undo ? -1 : 1;
        fields.forEach((field,i) => { field.value = pending[pendingIndex][i]; });
        lastField = null;
      } else {
        replay(undo);
        return;
      }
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
        change(area);
        load();
      } catch { feedback.value = labels.json; }
    });
    load();
  }
  async function post(data) {
    data.set('workspace', '1');
    const response = await fetch(form.action, {method:'POST', body:data, credentials:'same-origin', cache:'no-store'});
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const result = JSON.parse(page.querySelector('[data-atf-response]').textContent);
    return result;
  }
  function setVersion(next) {
    for (const input of workspace.querySelectorAll('form [name=expectedVersion]')) {
      if (input.form.action === form.action && input.form.elements.source?.value === form.elements.source.value
          && input.form.elements.revision?.value === form.elements.revision.value) input.value = next;
    }
    showVersion();
  }
  function identity(editor) {
    const action = [...editor.querySelectorAll('[name=studio_action]')].map(button => button.value);
    const scope = [...editor.querySelectorAll('input[type=hidden]')].filter(field =>
      !['expectedVersion','my_post_key','studio_action'].includes(field.name)).map(field => [field.name,field.value]);
    return JSON.stringify([action,scope]);
  }
  function currentEditors(root) {
    return new Map([...root.querySelectorAll('form')].filter(editor =>
      [...editor.querySelectorAll('[name=studio_action]')].some(button => historyActions.has(button.value)))
      .map(editor => [identity(editor),editor]));
  }
  async function readWorkspace() {
    const response = await fetch(location.href, {credentials:'same-origin', cache:'no-store'});
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    if (!page.querySelector('[data-atf-draft]')) throw Error();
    return page;
  }
  function updateForms(page, except) {
    const editors = currentEditors(page);
    const wasClean = !dirty();
    for (const [key,editor] of currentEditors(workspace)) {
      if (editor === except || !editors.has(key)) continue;
      const incoming = controls(editors.get(key));
      controls(editor).forEach((field,i) => {
        const next = incoming[i];
        if (next?.name !== field.name || next.dataset.token !== field.dataset.token) return;
        const value = valueOf(next);
        if (valueOf(field) === baseline.get(field)) {
          setValue(field,value);
          baseline.set(field,value);
        } else if (value !== baseline.get(field)) stale.add(editor);
      });
    }
    if (except !== form && wasClean) {
      saved = read();
      pending = [saved];
      pendingIndex = 0;
      lastField = null;
    }
    const creation = workspace.querySelector('[name=creationSource]');
    const nextCreation = page.querySelector('[name=creationSource]');
    if (creation && nextCreation) {
      const snapshot = creation.value.split(':')[0];
      creation.replaceChildren(...nextCreation.options);
      const match = [...creation.options].find(option => option.value.startsWith(snapshot + ':'));
      if (match) creation.value = match.value;
    }
    const nextPreview = page.querySelector('[data-atf-token-preview]');
    if (nextPreview && preview) {
      preview.dataset.atfPreviewChannel = nextPreview.dataset.atfPreviewChannel || '';
      preview.srcdoc = nextPreview.srcdoc;
    }
  }
  function describe(result) {
    output.value = [result.data?.message || (result.code === 422 ? labels.invalid_draft : labels.save_failed),
      result.data?.reason, result.diagnosticId].filter(Boolean).join(' · ');
  }
  function button(label, run) {
    const element = document.createElement('button');
    element.type = 'button';
    element.textContent = label;
    element.addEventListener('click',run);
    return element;
  }
  let comparison;
  async function compare(editor, submitter, result, checkpoint) {
    comparison?.abort();
    comparison = new AbortController();
    blocked = true;
    output.value = [labels.conflict,result.diagnosticId].filter(Boolean).join(' · ');
    conflict.hidden = false;
    conflict.replaceChildren();
    const page = await readWorkspace();
    const current = currentEditors(page).get(identity(editor));
    if (!current) return;
    const serverFields = controls(current);
    const rows = [];
    controls(editor).forEach((field,i) => {
      const next = serverFields[i];
      if (next?.name !== field.name || next.dataset.token !== field.dataset.token) return;
      if (field instanceof HTMLSelectElement && ![...field.options].some(option => option.value === next.value)) {
        field.add(new Option(next.selectedOptions[0]?.textContent || next.value,next.value));
      }
      const local = valueOf(field), server = valueOf(next), original = baseline.get(field);
      if (local === original || local === server) {
        rows.push({field,server,local,merged:server});
        return;
      }
      const row = document.createElement('label');
      const choice = document.createElement('select');
      choice.add(new Option(labels.local_value,'local',false,server === original));
      choice.add(new Option(labels.server_value,'server',false,server !== original));
      row.textContent = field.dataset.token || field.closest('label')?.textContent || field.name;
      const values = document.createElement('pre');
      const update = () => {
        values.textContent = labels.local_value + ': ' + valueOf(field) + '\n' + labels.server_value + ': ' + server;
      };
      update();
      field.addEventListener('input',update,{signal: comparison.signal});
      row.append(choice,values);
      conflict.append(row);
      rows.push({field,local,server,choice});
    });
    const serverVersion = current.elements.expectedVersion.value;
    function resolve(merge) {
      if (busy) return;
      setVersion(serverVersion);
      // Those checkpoints were made against a different branch of the draft.
      history = [];
      cursor = 0;
      pendingIndex = 0;
      remember();
      updateForms(page,editor);
      for (const row of rows) {
        const latest = valueOf(row.field);
        const chosen = row.choice ? (row.choice.value === 'local' ? latest : row.server)
          : (latest === row.local ? row.server : latest);
        setValue(row.field,merge ? chosen : row.server);
        baseline.set(row.field,row.server);
      }
      if (editor === form) saved = fields.map(field => baseline.get(field));
      pending = [saved];
      if (dirty()) { pending.push(read()); pendingIndex = 1; }
      lastField = null;
      conflict.hidden = true;
      comparison.abort();
      stale.delete(editor);
      blocked = false;
      if (merge) run(editor,submitter);
      else schedule();
    }
    conflict.append(button(labels.reload,() => resolve(false)));
    if (!checkpoint && (submitter || editor === form)) conflict.append(button(labels.merge,() => resolve(true)));
  }
  function save() { return run(form); }
  async function run(editor, submitter, checkpoint) {
    clearTimeout(timer);
    if (busy || blocked || (editor === form && !checkpoint && !dirty())
        || (!checkpoint && !submitter?.formNoValidate && !editor.reportValidity())) return;
    const current = read(), data = submitter ? new FormData(editor, submitter) : new FormData(editor);
    if (checkpoint) {
      const item = checkpoint.item;
      data.set('studio_action','draft.history');
      data.set('reference',item.reference);
      data.set('originalAction',item.action);
      data.set('direction',checkpoint.undo ? 'undo' : 'redo');
      data.set('checkpoint',checkpoint.undo ? item.before : item.after);
    } else if (editor === form) {
      const patch = {};
      fields.forEach((field,i) => {
        if (field.dataset.token && current[i] !== saved[i]) patch[field.dataset.token] = typedValue(field);
      });
      data.set('patch',JSON.stringify(patch));
    }
    const submitted = controls(editor).map(field => [field,valueOf(field)]);
    busy = true;
    schedule();
    output.value = labels.saving;
    let retry = false;
    try {
      if (stale.has(editor) && !checkpoint) {
        await compare(editor,submitter,{},null);
        return;
      }
      const result = await post(data);
      if (result.code === 409) {
        await compare(editor,submitter,result,checkpoint);
        return;
      }
      if (!result.ok) {
        describe(result);
        retry = false;
        return;
      }
      if (result.data.editVersion !== Number(data.get('expectedVersion')) + 1) throw Error();
      setVersion(result.data.editVersion);
      if (checkpoint) {
        cursor += checkpoint.undo ? -1 : 1;
      } else if (result.data.checkpoint) {
        history.splice(cursor);
        history.push(result.data.checkpoint);
        while (history.length > 30 || (history.length > 1 && JSON.stringify(history).length > 1500000)) history.shift();
        cursor = history.length;
      }
      remember();
      if (editor === form && !checkpoint) {
        saved = current;
        pending = dirty() ? [saved,read()] : [saved];
        pendingIndex = pending.length - 1;
        lastField = null;
        submitted.forEach(([field,value]) => baseline.set(field,value));
        refreshPreview(result.data);
      } else {
        submitted.forEach(([field,value]) => baseline.set(field,value));
        const fresh = await readWorkspace();
        const next = fresh.querySelector('[data-atf-draft] [name=expectedVersion]');
        if (next?.value !== version.value) throw Error();
        updateForms(fresh);
        refreshPreview(result.data);
      }
      retry = true;
    } catch {
      output.value = labels.save_failed;
    } finally {
      busy = false;
      const message = output.value;
      schedule();
      if (!retry) {
        clearTimeout(timer);
        output.value = message;
      }
    }
  }
  function replay(undo) {
    const item = history[cursor - (undo ? 1 : 0)];
    if (item && !dirty()) run(form,null,{item,undo});
  }
  form.addEventListener('submit', event => { event.preventDefault(); save(); });
  workspace.addEventListener('submit', event => {
    const editor = event.target;
    if (editor === form || editor.action !== form.action) return;
    const action = event.submitter?.value || editor.querySelector('[name=studio_action]')?.value;
    if (historyActions.has(action) && editor.elements.expectedVersion) {
      event.preventDefault();
      if (busy || dirty() || blocked) output.value = labels.save_first;
      else run(editor,event.submitter);
    } else if (busy || dirty() || blocked) {
      event.preventDefault();
      output.value = labels.save_first;
    }
  });
  window.addEventListener('beforeunload', event => {
    if (dirty() || busy || [...currentEditors(workspace).values()].some(editor =>
      controls(editor).some(field => valueOf(field) !== baseline.get(field)))) {
      event.preventDefault();
      event.returnValue = '';
    }
  });
  showVersion();
  schedule();
})();

(() => {
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  let cancelActive;
  for (const panel of document.querySelectorAll('[data-motion]')) {
    const fields = panel.form.elements;
    const labels = JSON.parse(document.querySelector('[data-atf-draft]').dataset.atfDraft);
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

for (const wizard of document.querySelectorAll('[data-atf-creation-defaults]')) {
  const source = wizard.querySelector('[name=referenceFamily]');
  const confirmation = wizard.querySelector('[name=confirmDefaults]');
  const selectors = [...wizard.querySelectorAll('[data-atf-default-role]')];
  const status = wizard.querySelector('[data-atf-default-status]');
  let request;
  source.addEventListener('change', async () => {
    request?.abort();
    request = new AbortController();
    const {signal} = request;
    confirmation.checked = false;
    confirmation.disabled = true;
    status.value = '';
    for (const selector of selectors) {
      selector.options.length = 1;
      selector.disabled = true;
    }
    requireCompleteSet();
    if (!source.value) return;
    const url = new URL(wizard.dataset.atfCreationDefaults, document.baseURI);
    url.searchParams.set('referenceFamily',source.value);
    try {
      const response = await fetch(url,{credentials:'same-origin',cache:'no-store',signal});
      const doc = new DOMParser().parseFromString(await response.text(),'text/html');
      const result = JSON.parse(doc.querySelector('[data-atf-response]').textContent);
      if (signal.aborted) return;
      if (!result.ok) throw Error();
      for (const [id,entry] of Object.entries(result.data.options)) {
        const select = selectors.find(field => field.dataset.atfDefaultRole === entry.role);
        if (select) select.add(new Option(entry.slug + ' · #' + id,id));
      }
      for (const selector of selectors) selector.disabled = selector.options.length === 1;
      confirmation.disabled = selectors.some(selector => selector.disabled);
    } catch {
      if (!signal.aborted) status.value = status.dataset.error;
    }
  });
  const requireCompleteSet = () => {
    const selected = selectors.some(selector => selector.value);
    confirmation.required = selected;
    for (const selector of selectors) selector.required = selected;
  };
  wizard.addEventListener('change',requireCompleteSet);
}

for (const wizard of document.querySelectorAll('[data-atf-create-family]')) {
  let saving = false;
  const status = wizard.querySelector('[data-atf-create-status]');
  wizard.addEventListener('submit',async event => {
    if (event.defaultPrevented) return;
    event.preventDefault();
    if (saving) return;
    saving = true;
    status.value = '';
    try {
      const response = await fetch(wizard.action,{method:'POST',body:new FormData(wizard),credentials:'same-origin'});
      const doc = new DOMParser().parseFromString(await response.text(),'text/html');
      const result = JSON.parse(doc.querySelector('[data-atf-response]').textContent);
      const id = result.data?.draftId;
      if (!result.ok || !Number.isInteger(id) || id < 1) {
        status.value = [result.data?.message || status.dataset.error,result.data?.reason,result.diagnosticId]
          .filter(Boolean).join(' · ');
        return;
      }
      const url = new URL(wizard.action);
      url.searchParams.set('atf_tab','studio');
      url.searchParams.set('snapshot',String(id));
      location.assign(url);
    } catch {
      status.value = status.dataset.error;
    } finally {
      saving = false;
    }
  });
}
