'use strict';
class AfAtfResponseError extends Error {
  constructor(kind, result = null, status = null) {
    super(kind);
    this.result = result;
    this.status = status;
  }
}

async function afAtfPage(url, options) {
  let response, html;
  try {
    response = await fetch(url, options);
    if (response.ok) html = await response.text();
  } catch (error) {
    if (options.signal?.aborted) throw error;
    throw new AfAtfResponseError('network');
  }
  if (!response.ok) throw new AfAtfResponseError('http', null, response.status);
  return new DOMParser().parseFromString(html, 'text/html');
}

async function afAtfRequest(url, options) {
  const endpoint = new URL(url, document.baseURI);
  endpoint.searchParams.set('atf_response', 'base64');
  const page = await afAtfPage(endpoint, options);
  const node = page.querySelector('pre[data-atf-response]');
  if (!node) throw new AfAtfResponseError('missing');
  let result;
  try {
    const payload = node.textContent;
    const json = node.dataset.atfResponse === 'base64'
      ? new TextDecoder('utf-8', {fatal:true}).decode(Uint8Array.from(atob(payload), byte => byte.charCodeAt(0)))
      : payload;
    result = JSON.parse(json);
  } catch {
    throw new AfAtfResponseError('json');
  }
  if (!result || typeof result.ok !== 'boolean' || !Number.isInteger(result.code)
      || result.code < 100 || result.code > 599 || result.ok !== (result.code === 200)
      || (result.data !== null && typeof result.data !== 'object') || (result.ok && result.data === null)) {
    throw new AfAtfResponseError('structure', result);
  }
  return result;
}

function afAtfRequire(result, valid = true) {
  if (!result.ok) throw new AfAtfResponseError('server', result);
  if (!valid) throw new AfAtfResponseError('structure', result);
}

function afAtfResultMessage(target, result, fallback) {
  const workspace = target.closest('[data-atf-workspace]');
  const message = result?.data?.message;
  return (typeof message === 'string' && message) || workspace?.getAttribute('data-atf-result-' + result?.code) || fallback;
}

function afAtfFailureMessage(target, error, fallback) {
  if (error instanceof AfAtfResponseError && error.message === 'server') {
    return afAtfResultMessage(target, error.result, fallback);
  }
  const kind = error instanceof AfAtfResponseError ? error.message : 'unexpected';
  const message = target.closest('[data-atf-workspace]')?.getAttribute('data-atf-error-' + kind) || fallback;
  return error instanceof AfAtfResponseError && error.status ? message + ' (' + error.status + ')' : message;
}

function afAtfShowError(target, error, fallback) {
  const message = afAtfFailureMessage(target, error, fallback);
  if (target instanceof HTMLOutputElement) target.value = message;
  else target.textContent = message;
  afAtfTechDetails(target, error);
}

function afAtfDiagnosticId(result) {
  return typeof result?.diagnosticId === 'string' && /^[a-f0-9]{24}$/.test(result.diagnosticId) ? result.diagnosticId : '';
}

const afAtfSendPreview = (frame, type, value, requestId) => {
  const channel = frame?.dataset.atfPreviewChannel;
  if (!channel || !frame.contentWindow) return false;
  // The iframe has an opaque origin. It authenticates the parent and nonce.
  frame.contentWindow.postMessage({version:1, channel, type, value, requestId}, '*');
  return true;
};
const afAtfTechDetails = (target, value) => {
  const error = value instanceof AfAtfResponseError ? value : null;
  const result = error ? error.result : value;
  const parts = [];
  if (error) parts.push(error.message);
  if (error?.status) parts.push('HTTP ' + error.status);
  if (result?.ok === false && Number.isInteger(result.code)) parts.push('Studio ' + result.code);
  if (typeof result?.data?.location === 'string' && /\b[0-9]{1,8}$/.test(result.data.location)) {
    const line = result.data.location.match(/[0-9]+$/)[0];
    parts.push('line ' + line);
  }
  if (typeof result?.data?.reason === 'string' && /^atf\.[a-z0-9_]{1,64}$/.test(result.data.reason)) parts.push(result.data.reason);
  const id = afAtfDiagnosticId(result);
  if (id) parts.push(id);
  let details = target.nextElementSibling;
  if (!details?.hasAttribute('data-atf-tech')) {
    if (!parts.length) return;
    details = document.createElement('details');
    details.setAttribute('data-atf-tech','');
    const summary = document.createElement('summary');
    summary.textContent = target.closest('[data-atf-workspace]')?.dataset.atfTechLabel || '';
    details.append(summary, document.createElement('p'));
    target.after(details);
  }
  details.lastElementChild.textContent = parts.join(' · ');
  details.hidden = !parts.length;
};
const afAtfVisualDrafts = new Set();

(() => {
  const form = document.querySelector('[data-atf-draft]');
  if (!form) return;
  const labels = JSON.parse(form.dataset.atfDraft);
  const fields = [...form.querySelectorAll('[name=name],[data-token]')];
  const read = () => fields.map(field => field.value);
  const version = form.elements.expectedVersion;
  const workspace = form.closest('[data-atf-workspace]');
  const output = workspace.querySelector('[data-atf-save-status]');
  const conflict = workspace.querySelector('[data-atf-draft-conflict]');
  const historyActions = new Set(['families.edit','families.rename','families.defaults','families.recipe',
    'families.layout','families.visual','families.policy','families.template','families.css','families.javascript','families.schema','fonts.assign','fonts.reset','families.restore','backup.restore']);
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
    else {
      field.value = value;
      if (field.dataset.token) syncHelpers(field.closest('[data-token-row]'));
      const color = field.parentElement.closest('.atf-studio-color-property')?.querySelector('[data-atf-component-color]');
      if (color) color.value = field.value || field.placeholder;
      field.dispatchEvent(new Event('af:atf:editor-refresh'));
    }
  };
  const visualForms = [...workspace.querySelectorAll('[data-atf-base-rule]')];
  const visualFields = visualForms.flatMap(controls);
  const tracked = [...fields, ...visualFields];
  const localEditor = () => visualForms.find(editor => !editor.closest('[hidden]')
    && controls(editor).some(field => valueOf(field) !== baseline.get(field)))
    || visualForms.find(editor => controls(editor).some(field => valueOf(field) !== baseline.get(field)));
  const baseline = new WeakMap();
  const stale = new WeakSet();
  function bookmark(editor) {
    for (const field of controls(editor)) baseline.set(field, valueOf(field));
  }
  for (const editor of workspace.querySelectorAll('form')) bookmark(editor);
  const readPending = () => tracked.map(valueOf);
  function resetPending() {
    const current = readPending();
    const confirmed = [...saved, ...visualFields.map(field => baseline.get(field))];
    pending = [confirmed];
    if (current.some((value,i) => value !== confirmed[i])) pending.push(current);
    pendingIndex = pending.length - 1;
    lastField = null;
  }
  resetPending();
  const candidate = editor => workspace.dispatchEvent(new CustomEvent('af:atf:visual-candidate',{detail:{editor}}));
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
    if (field.dataset.tokenType === 'boolean' && value !== '') return value === 'true';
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
  function refreshPreview(response) {
    const result = response.data;
    try {
      if (preview && typeof result.tokenCss === 'string' && !afAtfSendPreview(preview,'tokens',result.tokenCss)) {
        preview.srcdoc = preview.srcdoc.replace(/(<style id="atf-preview-tokens">)[\s\S]*?(<\/style>)/,
          (_, open, close) => open + result.tokenCss + close);
      }
    } catch {
      throw new AfAtfResponseError('iframe', response);
    }
    if (!result.tokens) return;
    form.querySelectorAll('[data-token-row]').forEach(row => {
      const id = row.dataset.tokenRow;
      const origin = result.tokens.provenance[id];
      if (result.familyTokens) row.querySelector('[data-family]').textContent = tokenText(result.familyTokens[id]);
      row.querySelector('[data-effective]').textContent = tokenText(result.tokens.values[id]);
      row.querySelector('[data-origin]').textContent = origin.reference
        ? [origin.source, origin.reference, origin.valueSource].join(' → ') : origin.source;
      row.querySelector('[data-dependents]').textContent = (result.tokens.dependents[id] || []).join(', ');
    });
  }
  function previewTokens() {
    clearTimeout(liveTimer);
    livePreview?.abort();
    if (!form.checkValidity() || blocked) return;
    liveTimer = setTimeout(async () => {
      livePreview = new AbortController();
      const {signal} = livePreview;
      const data = new FormData(form);
      const patch = {};
      fields.forEach((field,i) => {
        if (field.dataset.token && field.value !== saved[i]) patch[field.dataset.token] = typedValue(field);
      });
      data.set('studio_action','preview.tokens');
      data.set('patch',JSON.stringify(patch));
      try {
        const result = await afAtfRequest(form.action,{method:'POST',body:data,credentials:'same-origin',signal});
        if (signal.aborted || String(data.get('expectedVersion')) !== version.value) return;
        const diagnostic = form.querySelector('[data-atf-token-errors]');
        diagnostic.hidden = result.ok;
        diagnostic.replaceChildren();
        afAtfTechDetails(diagnostic, null);
        for (const field of fields) field.removeAttribute('aria-invalid');
        if (result.ok) {
          afAtfRequire(result, typeof result.data.tokenCss === 'string' && result.data.tokens?.values && result.data.tokens?.provenance);
          refreshPreview(result);
          return;
        }
        diagnostic.append(afAtfResultMessage(diagnostic, result, labels.invalid_draft));
        afAtfTechDetails(diagnostic, result);
        for (const token of result.data?.tokens || []) {
          const field = fields.find(input => input.dataset.token === token);
          if (!field) continue;
          field.setAttribute('aria-invalid','true');
          const link = document.createElement('a');
          link.href = '#' + field.closest('[data-token-row]').id;
          link.textContent = token;
          link.addEventListener('click',() => { field.closest('details').open = true; field.focus(); });
          diagnostic.append(' ',link);
        }
      } catch (error) {
        if (signal.aborted || String(data.get('expectedVersion')) !== version.value) return;
        const diagnostic = form.querySelector('[data-atf-token-errors]');
        diagnostic.hidden = false;
        afAtfShowError(diagnostic, error, labels.invalid_draft);
      }
    },320);
  }
  preview?.addEventListener('load',() => { if (dirty()) previewTokens(); });
  function schedule() {
    clearTimeout(timer);
    workspace.querySelector('[data-back]').disabled = busy || blocked || (!pendingIndex && cursor === 0);
    workspace.querySelector('[data-forward]').disabled = busy || blocked || (pendingIndex === pending.length - 1 && (dirty() || cursor === history.length));
    for (const editor of visualForms) {
      if (controls(editor).some(field => valueOf(field) !== baseline.get(field))) afAtfVisualDrafts.add(editor);
      else afAtfVisualDrafts.delete(editor);
    }
    workspace.querySelector('[data-atf-save]').disabled = busy || blocked || (!dirty() && !localEditor());
    if (blocked || busy) return;
    output.value = dirty() || localEditor() ? labels.dirty : labels.saved;
    afAtfTechDetails(output, null);
    if (dirty() && !dragging) timer = setTimeout(() => run(form), 1800);
  }
  function change(field) {
    const now = Date.now();
    pending.splice(pendingIndex + 1);
    if (pendingIndex && lastField === field && (dragging || now - lastEdit < 900)) pending[pendingIndex] = readPending();
    else {
      pending.push(readPending());
      if (pending.length > 100) pending.splice(1,1);
      pendingIndex = pending.length - 1;
    }
    lastField = field;
    lastEdit = now;
    blocked = !conflict.hidden;
    if (visualFields.includes(field)) candidate(field.form);
    else previewTokens();
    schedule();
  }
  function syncHelpers(row) {
    const raw = row.querySelector('[data-token]').value || row.querySelector('[data-effective]').textContent;
    const numeric = /^([0-9]+(?:\.[0-9]+)?)/.exec(raw);
    for (const helper of row.querySelectorAll('[data-token-literal]')) {
      if (helper.type === 'color') { if (/^#[a-f0-9]{6}/i.test(raw)) helper.value = raw.slice(0,7); }
      else if (numeric) helper.value = numeric[1];
    }
  }
  form.addEventListener('input', event => {
    if (fields.includes(event.target)) change(event.target);
    else if (event.target.matches('input[type=range][data-token-literal]')) {
      const row = event.target.closest('[data-token-row]');
      const field = row.querySelector('[data-token]');
      field.value = event.target.value + (event.target.dataset.unit || '');
      syncHelpers(row);
      change(field);
    }
  });
  form.addEventListener('change', event => {
    if (!event.target.matches('[data-token-reference],[data-token-literal]') || !event.target.value) return;
    const row = event.target.closest('[data-token-row]');
    const field = row.querySelector('[data-token]');
    if (!event.target.checkValidity()) return;
    field.value = event.target.value + (event.target.dataset.unit || '');
    if (event.target.matches('[data-token-reference]')) event.target.value = '';
    syncHelpers(row);
    change(field);
  });
  form.addEventListener('pointerdown', event => {
    if (event.target.matches('input[type=range][data-token],input[type=range][data-token-literal]')) {
      dragging = event.target;
      clearTimeout(timer);
    }
  });
  for (const event of ['pointerup','pointercancel']) window.addEventListener(event, () => {
    if (dragging) { dragging = null; schedule(); }
  });
  workspace.addEventListener('click', event => {
    if (form.contains(event.target) && event.target.matches('[data-reset]')) {
      const row = event.target.closest('[data-token-row]');
      const field = row.querySelector('[data-token]');
      field.value = '';
      syncHelpers(row);
      change(field);
    } else if (event.target.matches('[data-back],[data-forward]')) {
      const undo = event.target.matches('[data-back]');
      if (undo ? pendingIndex > 0 : pendingIndex < pending.length - 1) {
        pendingIndex += undo ? -1 : 1;
        const previous = readPending();
        const next = pending[pendingIndex];
        tracked.forEach((field,i) => setValue(field,next[i]));
        const visual = visualFields.find((field,i) => previous[fields.length + i] !== next[fields.length + i]);
        lastField = null;
        if (visual) candidate(visual.form);
        else previewTokens();
      } else {
        replay(undo);
        return;
      }
      schedule();
    }
  });
  async function post(data) {
    data.set('workspace', '1');
    return afAtfRequest(form.action, {method:'POST', body:data, credentials:'same-origin', cache:'no-store'});
  }
  function setVersion(next) {
    for (const input of workspace.querySelectorAll('form [name=expectedVersion]')) {
      if (input.form.action === form.action && input.form.elements.source?.value === form.elements.source.value
          && input.form.elements.revision?.value === form.elements.revision.value) input.value = next;
    }
    showVersion();
    workspace.dispatchEvent(new Event('af:atf:preview-invalidated'));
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
    const page = await afAtfPage(location.href, {credentials:'same-origin', cache:'no-store'});
    if (!page.querySelector('[data-atf-draft]')) throw new AfAtfResponseError('structure');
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
      if (editor.matches('[data-atf-recipe-editor]')) editor.dispatchEvent(new Event('af:atf:draft-refresh'));
    }
    if (except !== form && wasClean) saved = read();
    resetPending();
    if (preview) workspace.dispatchEvent(new Event('af:atf:preview-refresh'));
  }
  function describe(result) {
    output.value = afAtfResultMessage(output, result, labels.save_failed);
    afAtfTechDetails(output, result);
  }
  function button(label, run) {
    const element = document.createElement('button');
    element.type = 'button';
    element.textContent = label;
    element.addEventListener('click',run);
    return element;
  }
  let comparison, livePreview, liveTimer;
  async function compare(editor, submitter, result, checkpoint) {
    comparison?.abort();
    comparison = new AbortController();
    blocked = true;
    output.value = labels.conflict;
    afAtfTechDetails(output, result);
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
      resetPending();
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
  async function save() {
    if (busy || blocked) return;
    if (dirty()) {
      await run(form);
      if (dirty() || blocked) return;
    }
    for (const editor of visualForms) {
      if (!controls(editor).some(field => valueOf(field) !== baseline.get(field))) continue;
      await run(editor,editor.querySelector('button[name=studio_action]'));
      if (blocked || controls(editor).some(field => valueOf(field) !== baseline.get(field))) return;
    }
  }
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
    afAtfTechDetails(output, null);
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
      afAtfRequire(result, result.data.editVersion === Number(data.get('expectedVersion')) + 1);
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
        submitted.forEach(([field,value]) => baseline.set(field,value));
        resetPending();
        previewTokens();
      } else {
        submitted.forEach(([field,value]) => baseline.set(field,value));
        const fresh = await readWorkspace();
        const next = fresh.querySelector('[data-atf-draft] [name=expectedVersion]');
        if (next?.value !== version.value) throw Error();
        updateForms(fresh);
        refreshPreview(result);
        const incoming = currentEditors(fresh);
        const displayed = currentEditors(workspace);
        if (!dirty() && [...displayed.values()].every(node => controls(node).every(field => valueOf(field) === baseline.get(field)))
            && (incoming.size !== displayed.size || [...displayed.keys()].some(key => !incoming.has(key)))) {
          busy = false;
          location.reload();
          return;
        }
      }
      retry = true;
    } catch (error) {
      afAtfShowError(output, error, labels.save_failed);
    } finally {
      busy = false;
      const message = output.value;
      const tech = output.nextElementSibling;
      const techShown = tech?.hasAttribute('data-atf-tech') && !tech.hidden;
      schedule();
      if (!retry) {
        clearTimeout(timer);
        output.value = message;
        if (techShown) tech.hidden = false;
      }
    }
  }
  function replay(undo) {
    const item = history[cursor - (undo ? 1 : 0)];
    if (item && !dirty() && !localEditor()) run(form,null,{item,undo});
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
  workspace.addEventListener('input', event => {
    const field = event.target;
    const editor = field.closest('[data-atf-base-rule]');
    if (!editor) return;
    if (field.matches('[data-atf-component-color]')) {
      const raw = editor.elements[field.dataset.atfComponentColor];
      raw.value = field.value;
      change(raw);
    } else if (visualFields.includes(field)) {
      const color = field.closest('.atf-studio-color-property')?.querySelector('[data-atf-component-color]');
      if (color && /^#[0-9a-f]{6}$/i.test(field.value || field.placeholder)) color.value = field.value || field.placeholder;
      change(field);
    }
  });
  const formTimers = new WeakMap();
  workspace.addEventListener('change', event => {
    const editor = event.target.closest('[data-atf-component-rule],[data-atf-advanced-policy]');
    if (!editor || editor.hasAttribute('data-atf-base-rule') || event.target.type === 'hidden') return;
    workspace.dispatchEvent(new CustomEvent('af:atf:visual-candidate',{detail:{editor}}));
    clearTimeout(formTimers.get(editor));
    if (['context','variant','size','state','secondary','resetRule','resetPolicy','effectComponent'].includes(event.target.name)) return;
    formTimers.set(editor,setTimeout(() => {
      if (!editor.isConnected || blocked || busy || dirty() || !editor.checkValidity()) return;
      const submit = editor.querySelector('button[name=studio_action]');
      if (submit) editor.requestSubmit(submit);
    },1800));
  });
  workspace.addEventListener('click',event => {
    const control = event.target.closest('[data-atf-visual-preview]');
    if (!control) return;
    workspace.dispatchEvent(new CustomEvent('af:atf:visual-candidate',{detail:{editor:control.form, select:true}}));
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
  const fragment = form?.querySelector('[data-atf-load-fragment]');
  const preview = document.querySelector('[data-atf-token-preview]');
  if (!fragment || !preview) return;
  const status = form.querySelector('[data-atf-fragment-status]');
  const diagnostics = document.querySelector('[data-atf-layout-diagnostics]');
  const issues = document.querySelector('[data-atf-scenario-status]');
  const notices = document.querySelector('[data-atf-visual-diagnostics]');
  const componentFields = ['component','variants','sizes','states','state2'];
  const workspace = form.closest('[data-atf-workspace]');
  const pages = [...workspace.querySelectorAll('[data-atf-preview-page]')];
  const deviceButtons = [...form.querySelectorAll('[data-atf-preview-width]')];
  const title = workspace.querySelector('[data-atf-preview-title]');
  const coverage = workspace.querySelector('[data-atf-preview-coverage]');
  const widthLabel = form.querySelector('[data-atf-preview-current-width]');
  let pending, timer, fragmentRequest = 0;
  const componentGroup = form.querySelector('[data-atf-component-fields]');
  const setModes = () => {
    const actual = preview.dataset.atfPreviewScenario || form.elements.scenario.value;
    const component = actual === 'component';
    fragment.hidden = !component;
    if (componentGroup) componentGroup.hidden = !component;
    title.textContent = component ? title.dataset.playground : title.dataset.forum;
    preview.title = title.textContent;
    coverage.textContent = component ? coverage.dataset.playground
      : (actual === 'modal' ? coverage.dataset.modal : coverage.dataset.forum);
    for (const link of pages) {
      if (link.dataset.atfPreviewPage === actual) link.setAttribute('aria-current','page');
      else link.removeAttribute('aria-current');
    }
    const baseScope = !component || (form.elements.variants.value === 'default' && form.elements.sizes.value === 'default');
    for (const editor of workspace.querySelectorAll('[data-atf-base-rule]')) {
      editor.closest('details').hidden = !baseScope;
    }
    const scopeHint = workspace.querySelector('[data-atf-preview-scope-hint]');
    if (scopeHint) scopeHint.hidden = baseScope;
    const width = preview.getAttribute('width');
    for (const button of deviceButtons) button.setAttribute('aria-pressed',String(button.dataset.atfPreviewWidth === width));
    if (width) widthLabel.value = width + ' px';
  };
  const begin = () => {
    pending?.abort();
    pending = new AbortController();
    status.value = status.dataset.loading;
    form.setAttribute('aria-busy','true');
    afAtfTechDetails(status, null);
    return pending.signal;
  };
  async function requestDocument(candidate) {
    if (!form.reportValidity()) return;
    const scenario = form.elements.scenario.value;
    if (!candidate?.editor) {
      const pendingEditor = [...afAtfVisualDrafts].find(editor => {
        const id = editor.elements.visualComponent.value;
        return scenario.startsWith('index-') ? id === 'atf.index.forum-card'
          : scenario === 'component' && id === form.elements.component.value
            && form.elements.variants.value === 'default' && form.elements.sizes.value === 'default';
      });
      if (pendingEditor?.checkValidity()) candidate = {editor:pendingEditor};
    }
    if (candidate?.editor && !candidate.editor.reportValidity()) return;
    const signal = begin();
    const data = new FormData(form);
    data.set('my_post_key',form.dataset.atfPreviewKey);
    data.set('studio_action','preview.document');
    if (candidate?.editor) {
      const editor = candidate.editor;
      const draft = new FormData(editor);
      for (const [name,value] of draft) if (name !== 'studio_action') data.delete(name);
      for (const [name,value] of draft) if (name !== 'studio_action') data.append(name,value);
      data.set('studio_action',editor.matches('[data-atf-css-editor]') ? 'preview.css'
        : editor.matches('[data-atf-schema-editor]') ? 'preview.schema'
        : editor.matches('[data-atf-template-editor]') ? 'preview.template'
        : editor.matches('[data-atf-advanced-policy]') ? 'preview.policy' : 'preview.visual');
      if (editor.matches('[data-atf-template-editor]')) {
        data.set('scenario','component');
        data.set('variants','default');
        data.set('sizes','default');
        data.set('states','default');
        data.set('state2','');
      } else if (candidate.select && editor.matches('[data-atf-component-rule]')) {
        const id = draft.get('visualComponent');
        if (!editor.hasAttribute('data-atf-native-rule')) {
          data.set('scenario','component');
          data.set('component',id);
        }
        data.set('variants',draft.get('variant'));
        data.set('sizes',draft.get('size'));
        data.set('states',draft.get('state'));
        data.set('state2',draft.get('secondary'));
        const [kind,width] = draft.get('context').split('-');
        if (kind === 'viewport') data.set('viewportWidth',width);
        if (kind === 'container') data.set('containerWidth',width);
      } else if (candidate.select && editor.matches('[data-atf-advanced-policy]')) {
        const kind = draft.get('policyKind'), target = draft.get('policyTarget');
        if (kind === 'animation') {
          data.set('scenario','component');
          data.set('component',target || draft.get('effectComponent'));
        } else if (kind === 'header') {
          data.set('scenario','header');
          const mode = target.split(':')[0];
          if (mode !== 'appearance') data.set('viewportWidth',({desktop:1440,tablet:834,mobile:390})[mode]);
        } else {
          data.set('scenario',({postbit:'thread',profile:'profile',thread:'thread',
            application:'application','character-sheet':'sheet'})[target]);
        }
      }
    }
    try {
      const result = await afAtfRequest(form.dataset.atfPreviewUrl,{method:'POST',body:data,credentials:'same-origin',signal});
      if (signal.aborted) return;
      const view = result.data;
      afAtfRequire(result, typeof view?.document === 'string' && view.document.length > 0
        && typeof view.channel === 'string' && Number.isInteger(view.width)
        && typeof view.framedComponent === 'string' && typeof view.values?.scenario === 'string'
        && Array.isArray(view.issues) && ['variants','sizes','states','state2']
          .every(name => Array.isArray(view.options?.[name]) && typeof view.values[name] === 'string'));
      preview.width = view.width;
      preview.dataset.atfPreviewChannel = view.channel;
      preview.dataset.atfPreviewScenario = view.values.scenario;
      preview.dataset.atfFramedComponent = view.framedComponent;
      preview.setAttribute('sandbox',view.channel ? 'allow-scripts' : '');
      preview.hidden = false;
      try {
        preview.srcdoc = view.document;
      } catch {
        throw new AfAtfResponseError('iframe', result);
      }
      diagnostics.value = '';
      afAtfTechDetails(status, null);
      notices?.replaceChildren();
      issues.value = view.issues.join(' · ');
      for (const [name,options] of Object.entries(view.options)) {
        form.elements[name].replaceChildren(...options.map(option => new Option(option,option,false,option === view.values[name])));
      }
      form.elements.scenario.value = view.values.scenario;
      form.elements.component.value = view.values.component;
      if (candidate?.select) {
        form.elements.viewportWidth.value = data.get('viewportWidth') || '';
        form.elements.containerWidth.value = data.get('containerWidth') || '';
      }
      const url = new URL(location.href);
      for (const [name,value] of new FormData(form)) {
        if (value) url.searchParams.set(name,value);
        else url.searchParams.delete(name);
      }
      history.replaceState(history.state,'',url);
      status.value = '';
      setModes();
    } catch (error) {
      if (!signal.aborted) afAtfShowError(status, error, status.dataset.error);
    } finally {
      if (!signal.aborted) form.removeAttribute('aria-busy');
    }
  }
  function sendFragment(result, signal) {
    const requestId = ++fragmentRequest;
    return new Promise((resolve, reject) => {
      const channel = preview.dataset.atfPreviewChannel;
      const finish = error => {
        clearTimeout(timeout);
        window.removeEventListener('message', acknowledge);
        signal.removeEventListener('abort', abort);
        if (error) reject(error);
        else resolve();
      };
      const abort = () => finish(signal.reason);
      const failure = () => finish(new AfAtfResponseError('iframe', result));
      const acknowledge = event => {
        const data = event.data;
        if (event.source === preview.contentWindow && event.origin === 'null' && data?.version === 1
            && data.channel === channel && data.type === 'fragment-applied' && data.value === requestId) finish();
      };
      const timeout = setTimeout(failure, 2000);
      window.addEventListener('message', acknowledge);
      signal.addEventListener('abort', abort, {once:true});
      try {
        if (!afAtfSendPreview(preview,'fragment',result.data.fragment,requestId)) failure();
      } catch {
        failure();
      }
    });
  }
  form.closest('[data-atf-workspace]').addEventListener('input',event => {
    const editor = event.target.closest('[data-atf-css-editor]');
    if (!editor) return;
    clearTimeout(timer);
    timer = setTimeout(() => requestDocument({editor}),400);
  });
  workspace.addEventListener('af:atf:preview-invalidated',() => {
    pending?.abort();
    clearTimeout(timer);
    form.removeAttribute('aria-busy');
    status.value = '';
  });
  workspace.addEventListener('af:atf:preview-refresh',() => requestDocument());
  form.closest('[data-atf-workspace]').addEventListener('af:atf:visual-candidate',event => {
    pending?.abort();
    clearTimeout(timer);
    timer = setTimeout(() => requestDocument(event.detail),240);
  });
  for (const link of pages) link.addEventListener('click',event => {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    form.elements.scenario.value = link.dataset.atfPreviewPage;
    clearTimeout(timer);
    requestDocument();
  });
  for (const button of deviceButtons) button.addEventListener('click',() => {
    form.elements.viewportWidth.value = '';
    form.elements.width.value = button.dataset.atfPreviewWidth;
    clearTimeout(timer);
    requestDocument();
  });
  form.addEventListener('submit',event => {
    event.preventDefault();
    clearTimeout(timer);
    requestDocument();
  });
  form.addEventListener('change',event => {
    pending?.abort();
    if (event.target === form.elements.width) form.elements.viewportWidth.value = '';
    clearTimeout(timer);
    timer = setTimeout(requestDocument,200);
    setModes();
  });
  fragment.addEventListener('click',async () => {
    if (preview.dataset.atfPreviewScenario !== 'component'
        || (preview.dataset.atfFramedComponent && preview.dataset.atfFramedComponent !== form.elements.component.value)) {
      await requestDocument();
      return;
    }
    const signal = begin();
    try {
      const url = new URL(form.dataset.atfPlayground,document.baseURI);
      for (const name of componentFields) url.searchParams.set(name,form.elements[name].value);
      const result = await afAtfRequest(url,{credentials:'same-origin',cache:'no-store',signal});
      if (signal.aborted) return;
      afAtfRequire(result, typeof result.data?.fragment === 'string' && result.data.fragment.length > 0);
      await sendFragment(result, signal);
      status.value = '';
    } catch (error) {
      if (!signal.aborted) afAtfShowError(status, error, status.dataset.error);
    } finally {
      if (!signal.aborted) form.removeAttribute('aria-busy');
    }
  });
  window.addEventListener('message',event => {
    const data = event.data;
    if (event.source !== preview.contentWindow || event.origin !== 'null' || data?.version !== 1
        || !preview.dataset.atfPreviewChannel || data.channel !== preview.dataset.atfPreviewChannel) return;
    if (data.type === 'layout-diagnostics' && typeof data.value === 'string') {
      diagnostics.value = data.value.slice(0,512);
    } else if (data.type === 'visual-diagnostic' && notices && notices.children.length < 30) {
      const issue = data.value;
      if (typeof issue?.message !== 'string' || typeof issue.id !== 'string') return;
      const row = document.createElement('li');
      row.textContent = issue.message.slice(0,250);
      const target = document.getElementById('atf-component-' + issue.id);
      if (target) {
        const link = document.createElement('a');
        link.href = '#' + target.id;
        link.textContent = issue.id;
        link.addEventListener('click',() => {
          document.querySelector('[data-atf-mode=advanced]')?.click();
          target.open = true;
          target.querySelector('summary')?.focus();
        });
        row.append(' · ',link);
      }
      notices.append(row);
    }
  });
  setModes();
})();

document.addEventListener('focusin', async event => {
  const textarea = event.target.closest?.('textarea[data-atf-expert-editor]');
  if (!textarea?.dataset.atfEditorUrl || textarea.dataset.atfEditorOpened) return;
  textarea.dataset.atfEditorOpened = 'true';
  try {
    const url = new URL(textarea.dataset.atfEditorUrl, location.href);
    if (url.origin !== location.origin) throw new Error();
    const editor = await import(url.href);
    editor.openEditor(textarea);
  } catch {
    delete textarea.dataset.atfEditorOpened;
    textarea.setAttribute('title', textarea.dataset.atfEditorUnavailable);
  }
});

(() => {
  const workspace = document.querySelector('[data-atf-workspace]');
  if (!workspace) return;
  const inspectorSearch = workspace.querySelector('[data-atf-token-search]');
  const tokenFilter = workspace.querySelector('[data-atf-token-filter]');
  const filterTokens = () => {
    const needle = inspectorSearch.value.trim().toLowerCase();
    for (const group of workspace.querySelectorAll('[data-atf-token-group]')) {
      let visible = false;
      for (const row of group.querySelectorAll('[data-token-row]')) {
        const local = row.querySelector('[data-token]').value !== '';
        const referenced = row.querySelector('[data-dependents]').textContent !== '';
        row.hidden = !(row.textContent.toLowerCase().includes(needle)
          && (tokenFilter.value !== 'local' || local) && (tokenFilter.value !== 'referenced' || referenced));
        visible ||= !row.hidden;
      }
      group.hidden = !visible;
      if (visible && needle) group.open = true;
    }
  };
  inspectorSearch?.addEventListener('input',filterTokens);
  tokenFilter?.addEventListener('change',filterTokens);
})();

// Workspace shell (modes, navigation, command mirrors) must initialize even when
// no editable draft form is present, otherwise mode buttons and nav stay inert.
(() => {
  const workspace = document.querySelector('[data-atf-workspace]');
  const editor = workspace?.querySelector('[data-atf-start-area]');
  if (!editor) return;
  const modes = [...workspace.querySelectorAll('[data-atf-mode]')];
  const sections = [...workspace.querySelectorAll('[data-atf-workspace-mode], [data-atf-area]')];
  const areaLinks = [...workspace.querySelectorAll('[data-atf-area-link]')];
  let currentMode = 'easy';
  let activeArea = '';
  function areaOf(id) {
    if (id === 'atf-studio-global') return 'global';
    const element = document.getElementById(id);
    const owner = element?.closest('[data-atf-area]');
    return owner ? owner.dataset.atfArea : id.replace(/^atf-studio-/,'');
  }
  function modeAllows(required) {
    return !required || (required === 'expert' ? currentMode === 'expert' : currentMode !== 'easy');
  }
  function refresh() {
    editor.dataset.atfCurrentMode = currentMode;
    editor.dataset.atfCurrentArea = activeArea;
    for (const section of sections) {
      const area = section.dataset.atfArea;
      section.hidden = !modeAllows(section.dataset.atfWorkspaceMode)
        || (Boolean(area) && area !== 'playground' && area !== activeArea);
    }
    for (const link of areaLinks) {
      if (areaOf(link.hash.slice(1)) === activeArea) link.setAttribute('aria-current','page');
      else link.removeAttribute('aria-current');
    }
  }
  function mode(value) {
    if (value !== 'easy' && !modes.some(button => button.dataset.atfMode === value && !button.disabled)) value = 'easy';
    currentMode = value;
    for (const button of modes) button.setAttribute('aria-pressed', String(button.dataset.atfMode === value));
    const areaVisible = area => sections.some(section => section.dataset.atfArea === area && modeAllows(section.dataset.atfWorkspaceMode));
    if (activeArea && !areaVisible(activeArea)) {
      activeArea = areaIds.find(areaVisible) || '';
    }
    refresh();
  }
  function showArea(area, focusId) {
    activeArea = area;
    const target = focusId ? document.getElementById(focusId) : null;
    const required = target?.closest('[data-atf-area]')?.dataset.atfWorkspaceMode
      || sections.find(section => section.dataset.atfArea === area)?.dataset.atfWorkspaceMode;
    if (required === 'advanced' && currentMode === 'easy') mode('advanced');
    else if (required === 'expert' && currentMode !== 'expert') mode('expert');
    refresh();
    if (target && !target.hidden && focusId !== 'atf-studio-playground') {
      if (target.tagName === 'DETAILS') target.open = true;
      target.focus({preventScroll:true});
      target.scrollIntoView({block:'nearest'});
    }
  }
  for (const button of modes) button.addEventListener('click', () => {
    mode(button.dataset.atfMode);
    try { sessionStorage.setItem('af-atf-studio-mode',button.dataset.atfMode); } catch { /* Optional preference. */ }
  });
  for (const link of areaLinks) {
    link.addEventListener('click', event => {
      const id = link.hash.slice(1);
      if (id === 'atf-studio-global') {
        event.preventDefault();
        showArea('global');
        const form = document.getElementById(id);
        form?.scrollIntoView({block:'nearest'});
        form?.querySelector('input, select, button')?.focus();
        return;
      }
      if (!document.getElementById(id)) return;
      event.preventDefault();
      showArea(areaOf(id), id);
    });
  }
  let selectedMode;
  try { selectedMode = sessionStorage.getItem('af-atf-studio-mode'); } catch { /* Optional preference. */ }
  workspace.addEventListener('click',event => {
    const link = event.target.closest('[data-atf-open-component]');
    if (!link) return;
    const target = document.getElementById(link.hash.slice(1));
    if (!target) return;
    showArea('components', target.id);
    if (!target.hidden) target.querySelector('summary')?.focus();
  });
  const areaIds = sections.filter(section => section.dataset.atfArea).map(section => section.dataset.atfArea);
  const hashArea = location.hash ? areaOf(location.hash.slice(1)) : '';
  const preferred = editor.dataset.atfStartArea;
  activeArea = areaIds.includes(hashArea) ? hashArea : (areaIds.includes(preferred) ? preferred : (areaIds[0] || ''));
  if (new URLSearchParams(location.search).has('editSvg')) { selectedMode = 'expert'; activeArea = 'expert'; }
  mode(modes.some(button => button.dataset.atfMode === selectedMode) ? selectedMode : 'easy');
  if (areaIds.includes(hashArea)) {
    const target = document.getElementById(location.hash.slice(1));
    if (target && !target.hidden) {
      if (target.tagName === 'DETAILS') target.open = true;
      target.scrollIntoView({block:'nearest'});
    }
  }

})();

for (const wizard of document.querySelectorAll('[data-atf-create-family]')) {
  const submit = wizard.querySelector('[type=submit]');
  const status = wizard.querySelector('[data-atf-create-status]');
  wizard.addEventListener('submit',async event => {
    if (event.defaultPrevented) return;
    event.preventDefault();
    if (submit.disabled) return;
    submit.disabled = true;
    status.value = status.dataset.saving;
    afAtfTechDetails(status, null);
    try {
      const result = await afAtfRequest(wizard.action,{method:'POST',body:new FormData(wizard),credentials:'same-origin'});
      const id = result.data?.draftId;
      afAtfRequire(result, Number.isInteger(id) && id > 0);
      const url = new URL(wizard.action);
      url.searchParams.set('atf_tab','studio');
      url.searchParams.set('snapshot',String(id));
      location.assign(url);
    } catch (error) {
      afAtfShowError(status, error, status.dataset.error);
      submit.disabled = false;
    }
  });
}

for (const migration of document.querySelectorAll('[data-atf-migration]')) {
  const labels = JSON.parse(migration.dataset.atfMigrationLabels || '{}');
  const runButton = migration.querySelector('[data-atf-migration-run]');
  const planStatus = migration.querySelector('[data-atf-migration-status]');
  const overview = migration.querySelector('[data-atf-migration-overview]');
  const checksStep = migration.querySelector('[data-atf-migration-checks]');
  const readyLine = migration.querySelector('[data-atf-migration-ready]');
  const issuesList = migration.querySelector('[data-atf-migration-issues]');
  const warningsLabel = migration.querySelector('[data-atf-migration-warnings-label]');
  const warningsList = migration.querySelector('[data-atf-migration-warnings]');
  const confirmStep = migration.querySelector('[data-atf-migration-confirm]');
  const accept = migration.querySelector('[data-atf-migration-accept]');
  const digestCode = migration.querySelector('[data-atf-migration-digest]');
  const stagesStep = migration.querySelector('[data-atf-migration-stages]');
  const resultStep = migration.querySelector('[data-atf-migration-result]');
  const stageForms = [...migration.querySelectorAll('[data-atf-migration-stage]')];
  const expected = document.querySelector('[data-atf-migration-expected]');
  let plan = null;
  let blocked = true;
  let busy = false;

  const fillList = (list,items) => {
    list.replaceChildren();
    for (const item of items) {
      const li = document.createElement('li');
      li.textContent = String(item);
      list.append(li);
    }
  };
  const renderStages = () => {
    const progress = new Map((plan?.progress || []).map(entry => [entry.step,entry]));
    let priorCompleted = true;
    for (const form of stageForms) {
      const entry = progress.get(form.dataset.step);
      const button = form.querySelector('button');
      const output = form.querySelector('[data-atf-migration-stage-status]');
      const completed = entry?.state === 'completed';
      button.disabled = busy || blocked || !accept.checked || !priorCompleted || completed;
      if (completed) output.value = output.dataset.done;
      else if (entry?.state === 'awaiting_mapping') output.value = output.dataset.awaiting;
      else if (entry?.state === 'running') output.value = output.dataset.partial;
      else if (entry?.state === 'failed' || entry?.state === 'recovery_required') output.value = output.dataset.failed;
      if (!completed) priorCompleted = false;
    }
    resultStep.hidden = progress.get('M4')?.state !== 'completed';
  };
  const renderPlan = () => {
    overview.replaceChildren();
    const counts = plan.counts || {};
    for (const [key,label] of Object.entries(labels)) {
      const dt = document.createElement('dt');
      dt.textContent = label;
      const dd = document.createElement('dd');
      dd.textContent = counts[key] === null || counts[key] === undefined ? '—' : String(counts[key]);
      overview.append(dt,dd);
    }
    overview.hidden = false;
    const issues = [...(plan.blockers || []),...(plan.prerequisites || []),...(plan.queueIssues || [])];
    fillList(issuesList,issues);
    readyLine.textContent = issues.length ? readyLine.dataset.blocked : readyLine.dataset.ready;
    const notices = plan.notices || [];
    fillList(warningsList,notices);
    warningsLabel.hidden = warningsList.hidden = !notices.length;
    checksStep.hidden = false;
    blocked = issues.length > 0;
    confirmStep.hidden = blocked;
    if (blocked) accept.checked = false;
    stagesStep.hidden = blocked || !accept.checked;
    digestCode.textContent = plan.sourceDigest || '';
    for (const input of migration.querySelectorAll('[data-atf-migration-digest-input]')) input.value = plan.sourceDigest || '';
    if (expected && !expected.value) expected.value = plan.sourceDigest || '';
    renderStages();
  };
  const loadPlan = async () => {
    const result = await afAtfRequest(migration.dataset.atfMigration,{credentials:'same-origin',cache:'no-store'});
    afAtfRequire(result, !Array.isArray(result.data));
    plan = result.data;
    planStatus.value = '';
    afAtfTechDetails(planStatus, null);
    renderPlan();
  };
  runButton.addEventListener('click',async () => {
    if (busy) return;
    busy = true;
    runButton.disabled = true;
    planStatus.value = '…';
    try {
      await loadPlan();
    } catch (error) {
      afAtfShowError(planStatus, error, planStatus.dataset.error);
    } finally {
      busy = false;
      runButton.disabled = false;
      renderStages();
    }
  });
  accept.addEventListener('change',() => {
    stagesStep.hidden = blocked || !accept.checked;
    renderStages();
  });
  for (const form of stageForms) {
    form.addEventListener('submit',async event => {
      if (event.defaultPrevented) return;
      event.preventDefault();
      const output = form.querySelector('[data-atf-migration-stage-status]');
      if (busy || !plan || blocked || !accept.checked || form.querySelector('button').disabled) return;
      busy = true;
      renderStages();
      output.value = '…';
      try {
        const body = new FormData(form);
        body.set('workspace','1');
        const result = await afAtfRequest(form.action,{method:'POST',body,credentials:'same-origin'});
        afAtfRequire(result);
        const state = result.data.journalState;
        if (state === 'completed' && result.data.done !== false) output.value = output.dataset.done;
        else if (state === 'awaiting_mapping') output.value = output.dataset.awaiting;
        else if (state === 'completed' || state === 'running') output.value = output.dataset.partial;
        else output.value = output.dataset.failed;
        try {
          await loadPlan();
        } catch (error) {
          afAtfShowError(planStatus, error, planStatus.dataset.error);
        }
        afAtfTechDetails(output, result);
      } catch (error) {
        afAtfShowError(output, error, output.dataset.failed);
      } finally {
        busy = false;
        renderStages();
      }
    });
  }
}

async function afAtfThumbnail(url, signal) {
  const result = await afAtfRequest(url,{credentials:'same-origin',cache:'no-store',signal});
  const image = result.data?.image;
  afAtfRequire(result, typeof image === 'string'
    && /^data:image\/(png|jpeg|webp|avif|svg\+xml);base64,[a-z0-9+/=]+$/i.test(image));
  return image;
}

function afAtfThumbnailError(target, error) {
  target.title = [afAtfFailureMessage(target, error, ''), afAtfDiagnosticId(error?.result)].filter(Boolean).join(' · ');
}

for (const sample of document.querySelectorAll('[data-atf-material-sample]')) {
  const form = sample.closest('form');
  const fields = form.elements;
  const paint = () => {
    const opacity = name => Math.round(fields[name].valueAsNumber * 2.55).toString(16).padStart(2,'0');
    const {base,highlight,shadow} = Object.fromEntries(['base','highlight','shadow'].map(name => [name,fields[name].value]));
    const angle = fields.gradient.value + 'deg';
    const gloss = 'linear-gradient(' + angle + ', transparent, ' + highlight + opacity('gloss') + ', transparent)';
    const depth = fields.depth.valueAsNumber;
    const unit = Math.max(2,Math.round(fields.textureScale.valueAsNumber/40)) + 'px';
    const noise = 'repeating-conic-gradient(' + shadow + opacity('noise')
      + ' 0% 25%, transparent 0% 50%) 0 0 / ' + unit + ' ' + unit;
    sample.style.setProperty('--atf-sample-paint',
      gloss + ', ' + noise + ', repeating-linear-gradient(' + angle + ', transparent 0 4px, ' + shadow + opacity('roughness') + ' 4px 5px), '
      + (fields.mode.value === 'metal' ? 'linear-gradient(155deg,' + shadow + ',' + highlight + ' 35%,' + base + ' 48%,' + shadow + ')'
        : fields.mode.value === 'wood' ? 'repeating-linear-gradient(5deg,' + base + ',' + shadow + ' 6px,' + highlight + ' 7px,' + base + ' 12px)' : base));
    sample.style.setProperty('--atf-sample-opacity',String(fields.opacity.valueAsNumber / 100));
    sample.style.setProperty('--atf-sample-shadow','inset 0 ' + depth / 8 + 'px ' + depth / 3 + 'px ' + shadow);
    sample.style.setProperty('--atf-sample-texture-size',fields.textureScale.value + '%');
    sample.style.setProperty('--atf-sample-texture-repeat',fields.textureRepeat.value);
  };
  let request;
  const texture = async () => {
    request?.abort();
    sample.style.removeProperty('--atf-sample-texture');
    sample.removeAttribute('title');
    if (!fields.textureRevision.value || fields.textureRevision.value === '0') return;
    request = new AbortController();
    const {signal} = request;
    const url = new URL(sample.dataset.atfMaterialSample, document.baseURI);
    url.searchParams.set('revisionId',fields.textureRevision.value);
    try {
      const image = await afAtfThumbnail(url,signal);
      if (!signal.aborted && image) sample.style.setProperty('--atf-sample-texture','url("' + image + '")');
    } catch (error) {
      if (!signal.aborted) afAtfThumbnailError(sample, error);
    }
  };
  fields.textureRevision.addEventListener('change',texture);
  form.addEventListener('input',paint);
  paint();
  form.closest('details')?.addEventListener('toggle',event => {
    if (event.currentTarget.open) texture();
    else request?.abort();
  });
}
document.addEventListener('input', event => {
  if (event.target.matches('[data-atf-material]')) event.target.nextElementSibling.value = event.target.value;
});

for (const builder of document.querySelectorAll('[data-atf-frame-builder]')) {
  const form = builder.closest('form');
  const labels = JSON.parse(builder.closest('[data-atf-recipe-labels]').dataset.atfRecipeLabels);
  const families = JSON.parse(builder.closest('[data-atf-recipe-labels]')
    .querySelector('[data-atf-builder-resources]').dataset.atfBuilderResources);
  const frame = form.querySelector('[data-atf-recipe-sample]');
  const status = form.querySelector('[data-atf-recipe-status]');
  const width = form.querySelector('[data-atf-frame-width]');
  const raw = form.elements.pieces;
  let pieces, columns, request, timer, active = false, linked = new Map();
  const resources = () => families[form.elements.family.value] || {};
  const make = (tag,text) => {
    const element = document.createElement(tag);
    if (text) element.textContent = text;
    return element;
  };
  function button(label,run) {
    const node = make('button',label);
    node.type = 'button';
    node.addEventListener('click',run);
    return node;
  }
  function field(container, label, value, change, options, min, max) {
    const control = make(options ? 'select' : 'input');
    if (options) {
      for (const [key,text] of Object.entries(options)) control.add(new Option(text,key));
      if (!(String(value) in options)) control.add(new Option(String(value),String(value)));
    } else {
      control.type = typeof value === 'number' ? 'number' : 'text';
      if (control.type === 'number') {
        control.step = 'any';
        if (min !== undefined) control.min = min;
        if (max !== undefined) control.max = max;
      }
    }
    control.value = value;
    const wrapper = make('label',label + ' ');
    wrapper.append(control);
    container.append(wrapper);
    control.addEventListener('change',() => {
      if (!control.reportValidity()) return;
      const next = control.type === 'number' ? control.valueAsNumber : control.value;
      if (typeof next === 'number' && !Number.isFinite(next)) return;
      change(next);
      write();
    });
    return control;
  }
  const choices = entries => Object.fromEntries(entries.map(id => [id,id]));
  function updateResource(piece,part) {
    const info = resources()[part];
    if (!info) return;
    piece.part = part;
    if (info.resourceRevisionId) {
      piece.resourceRevisionId = info.resourceRevisionId;
      const geometry = form.elements.geometry;
      const settings = JSON.parse(geometry.value || '{}');
      geometry.value = JSON.stringify({...settings,version:2});
    } else delete piece.resourceRevisionId;
    piece.viewBox = info.viewBox;
    piece.mode = info.modes.includes(piece.mode) ? piece.mode : info.modes[0];
    if (piece.kind !== undefined) piece.kind = info.kind;
    if (piece.intrinsic !== undefined) piece.intrinsic = info.intrinsic;
    if (piece.visualBounds !== undefined) piece.visualBounds = info.viewBox;
    if (piece.mode === 'fixed') {
      const rotate = [90,270].includes(piece.rotate);
      piece.bounds[3] = piece.bounds[2] * (rotate ? info.intrinsic[0] / info.intrinsic[1] : info.intrinsic[1] / info.intrinsic[0]);
    }
  }
  function write() {
    raw.value = JSON.stringify(pieces);
    if (active) schedule();
  }
  function draw() {
    builder.replaceChildren(make('h3',labels.builder));
    columns = make('div');
    columns.className = 'atf-frame-builder';
    builder.append(columns);
    const geometry = form.elements.geometry;
    let settings = {};
    try { settings = JSON.parse(geometry.value || '{}'); } catch { /* Advanced source stays in the editor. */ }
    const version = settings.version || 1;
    pieces.forEach((piece,index) => {
      const panel = make('details');
      panel.dataset.partIndex = index;
      panel.append(make('summary',labels.piece + ' ' + (index + 1) + ' · ' + piece.part));
      columns.append(panel);
      const shapes = Object.fromEntries(Object.entries(resources()).map(([key,value]) => [key,(value.name || key) + ' · ' + value.kind]));
      field(panel,labels.shape,piece.part,part => {
        updateResource(piece,part);
        draw();
        columns.children[index].open = true;
      },shapes);
      const modes = resources()[piece.part]?.modes || [piece.mode];
      field(panel,labels.material_mode,piece.mode,value => { piece.mode = value; },choices(modes));
      field(panel,labels.layer,piece.layer,value => { piece.layer = value; },choices(['rear','edge','ornament']));
      ['x','y','width','height'].forEach((key,i) => {
        field(panel,labels[key],piece.bounds[i], value => {
          piece.bounds[i] = value;
          const peer = linked.get(piece);
          if (peer && i > 1) {
            peer.bounds[i] = value;
            draw();
            columns.children[index].open = true;
          }
        },null,i > 1 ? 0.01 : -32768,32768);
      });
      for (const [key, fallback] of [['thickness',1],['phase',0]]) {
        field(panel,labels[key],piece[key] ?? fallback,value => {
          piece[key] = value;
          const peer = linked.get(piece);
          if (peer && key === 'thickness') peer[key] = value;
        },null,key === 'phase' ? -32768 : 0.01,32768);
      }
      if (version === 2) {
        field(panel,labels.rotation,piece.rotate ?? 0,value => { piece.rotate = Number(value); },choices([0,90,180,270]));
        field(panel,labels.mirror,piece.mirror ?? 'none',value => { piece.mirror = value; },choices(['none','x','y','both']));
        field(panel,labels.scale,piece.scale ?? 1,value => { piece.scale = value; },null,0.05,16);
        for (let axis = 0; axis < 2; axis++) {
          field(panel,labels[axis ? 'anchor_y' : 'anchor_x'],piece.attach?.[axis] ?? 'start',value => {
            piece.attach ??= ['start','start'];
            piece.attach[axis] = value;
          },choices(['start','center','end','fill']));
        }
      }
      const peers = Object.fromEntries(pieces.flatMap((candidate,i) =>
        candidate === piece ? [] : [[i,labels.piece + ' ' + (i+1) + ' · ' + candidate.part]]));
      field(panel,labels.link,linked.has(piece) ? pieces.indexOf(linked.get(piece)) : '',value => {
        linked.delete(linked.get(piece));
        linked.delete(piece);
        if (value !== '') {
          const peer = pieces[Number(value)];
          linked.delete(linked.get(peer));
          linked.set(peer,piece);
          linked.set(piece,peer);
        }
      },{'':'—',...peers});
      for (const [key,anchor] of Object.entries(piece.anchors || {})) {
        const joint = make('fieldset');
        joint.append(make('legend',labels.join + ' · ' + key));
        field(joint,labels.join,key,value => {
          if (!/^[a-z0-9_-]{1,48}$/i.test(value) || Object.hasOwn(piece.anchors,value)) return;
          delete piece.anchors[key];
          piece.anchors[value] = anchor;
          draw();
          columns.children[index].open = true;
        });
        ['x','y','anchor_x','anchor_y'].forEach((name,i) =>
          field(joint,labels[name],anchor[i],value => { anchor[i] = value; },null,-32768,32768));
        joint.append(button(labels.join_remove,() => { delete piece.anchors[key]; write(); draw(); columns.children[index].open = true; }));
        panel.append(joint);
      }
      panel.append(button(labels.join_add,() => {
        piece.anchors ||= {};
        if (Object.keys(piece.anchors).length >= 8) return;
        let i = 1;
        while (Object.hasOwn(piece.anchors,'joint-' + i)) i++;
        piece.anchors['joint-' + i] = [...piece.viewBox.slice(0,2),1,0];
        write();
        draw();
        columns.children[index].open = true;
      }));
      panel.append(button(labels.remove_piece,() => {
        linked.delete(linked.get(piece));
        linked.delete(piece);
        pieces.splice(index,1);
        write();
        draw();
      }));
    });
    builder.append(button(labels.add_piece,() => {
      if (pieces.length >= 128) return;
      const [part,info] = Object.entries(resources())[0] || [];
      if (!part) return;
      if (pieces.length === 0 && geometry.value.trim() === '') {
        const size = [Number(form.elements.width.value),Number(form.elements.height.value)];
        geometry.value = JSON.stringify({version:2,minSize:size,maxSize:size});
      }
      const ratio = info.intrinsic[1] / info.intrinsic[0];
      pieces.push({part,viewBox:info.viewBox,bounds:[0,0,24,24*ratio],mode:'fixed',layer:'rear'});
      write();
      draw();
      columns.lastElementChild.open = true;
    }));
    if (version === 2) {
      for (const [key,label] of [['minSize','min'],['maxSize','max']]) {
        const dimensions = settings[key] ?? [Number(form.elements.width.value),Number(form.elements.height.value)];
        for (let axis = 0; axis < 2; axis++) {
          field(builder,label + ' ' + labels[axis ? 'height' : 'width'],dimensions[axis],value => {
            dimensions[axis] = value;
            settings[key] = dimensions;
            form.elements.geometry.value = JSON.stringify(settings);
          },null,1,32768);
        }
      }
    }
  }
  function read() {
    try {
      const next = JSON.parse(raw.value);
      if (!Array.isArray(next) || next.some(piece => !Array.isArray(piece?.bounds))) throw Error();
      pieces = next;
      linked.clear();
      draw();
    } catch {
      builder.replaceChildren(make('p',labels.preview_invalid));
    }
  }
  function schedule() {
    if (!frame || !active) return;
    clearTimeout(timer);
    request?.abort();
    timer = setTimeout(async () => {
      if (!form.checkValidity()) return;
      request = new AbortController();
      const {signal} = request;
      const data = new FormData(form);
      data.set('studio_action','recipes.preview');
      data.set('sampleWidth',width.value);
      try {
        const result = await afAtfRequest(form.action,{method:'POST',body:data,credentials:'same-origin',signal});
        if (signal.aborted) return;
        afAtfRequire(result, typeof result.data?.sample === 'string' && typeof result.data.channel === 'string');
        frame.hidden = false;
        frame.dataset.atfPreviewChannel = result.data.channel;
        try {
          frame.srcdoc = result.data.sample;
        } catch {
          throw new AfAtfResponseError('iframe', result);
        }
        status.value = '';
        afAtfTechDetails(status, null);
      } catch (error) {
        if (!signal.aborted) afAtfShowError(status, error, labels.preview_invalid);
      }
    },350);
  }
  raw.addEventListener('change',read);
  form.addEventListener('af:atf:draft-refresh',read);
  form.elements.family.addEventListener('change',draw);
  form.addEventListener('input',schedule);
  form.addEventListener('change',schedule);
  form.querySelector('[data-atf-recipe-preview]')?.addEventListener('click',() => { active = true; schedule(); });
  if (frame) window.addEventListener('message',event => {
    const data = event.data;
    if (event.source !== frame.contentWindow || event.origin !== 'null' || data?.version !== 1
        || !frame.dataset.atfPreviewChannel || data.channel !== frame.dataset.atfPreviewChannel
        || data.type !== 'inspect-piece' || !Number.isInteger(data.value)) return;
    const panel = columns.children[data.value];
    if (!panel) return;
    panel.open = true;
    panel.querySelector('summary').focus();
  });
  read();
}

(() => {
  const frame = document.querySelector('[data-atf-token-preview]');
  const button = document.querySelector('[data-atf-inspect]');
  if (!frame || !button) return;
  const output = document.querySelector('[data-atf-inspect-selection]');
  const parent = document.querySelector('[data-atf-inspect-parent]');
  const children = document.querySelector('[data-atf-inspect-children]');
  const conflicts = document.querySelector('[data-atf-style-conflicts]');
  const conflictsList = conflicts?.querySelector('ul');
  function showColors(colors) {
    if (!conflictsList) return;
    conflictsList.replaceChildren();
    for (const note of document.querySelectorAll('[data-atf-token-override]')) {
      note.hidden = true;
      note.textContent = '';
    }
    for (const issue of colors.slice(0,8)) {
      if (typeof issue?.property !== 'string') continue;
      const row = document.createElement('li');
      const token = issue.binding?.token;
      const field = typeof token === 'string' ? document.getElementById('atf-token-' + token)?.querySelector('[data-token]') : null;
      const facts = [];
      if (field) {
        const tokenLink = document.createElement('a');
        tokenLink.href = '#atf-token-' + token;
        tokenLink.textContent = token;
        tokenLink.addEventListener('click',() => {
          document.querySelector('[data-atf-mode=advanced]')?.click();
          document.querySelector('[data-atf-area-link][href="#atf-studio-global"]')?.click();
          const group = field.closest('details');
          if (group) group.open = true;
          field.focus();
        });
        row.append(tokenLink,' · ');
        facts.push(conflicts.dataset.saved + ' ' + (field.value || '—'));
      }
      if (issue.binding) facts.push(conflicts.dataset.effective + ' ' + issue.binding.value + ' (' + issue.binding.origin + ')');
      facts.push(conflicts.dataset.base + ' ' + issue.base,conflicts.dataset.computed + ' ' + issue.computed);
      row.append(issue.property + ' · ' + facts.join(' · '));
      if (Array.isArray(issue.candidates) && issue.candidates.length) {
        for (const [index,rule] of issue.candidates.slice(0,8).entries()) {
          if (typeof rule?.id !== 'string' || typeof rule.selector !== 'string') continue;
          const link = document.createElement('a');
          link.href = '#atf-expert-css-modules';
          link.textContent = rule.id;
          link.addEventListener('click', () => {
            document.querySelector('[data-atf-area-link][href="#atf-studio-expert"]')?.click();
            const module = [...document.querySelectorAll('[data-atf-css-editor] input[name="cssId[]"]')]
              .find(input => input.value === rule.id);
            if (module) {
              module.closest('details').open = true;
              module.focus();
            }
          });
          const confirmed = issue.confirmed && index === issue.candidates.length - 1;
          const status = confirmed ? conflicts.dataset.confirmed : conflicts.dataset.candidate;
          row.append(document.createElement('br'),status + ' · ',link,' · '+rule.selector.slice(0,240));
        }
      }
      const winner = Array.isArray(issue.candidates) ? issue.candidates.at(-1) : null;
      const override = typeof token === 'string'
        ? document.getElementById('atf-token-' + token)?.querySelector('[data-atf-token-override]') : null;
      if (override && typeof winner?.id === 'string') {
        override.textContent = (issue.confirmed ? conflicts.dataset.overrideConfirmed : conflicts.dataset.overridePotential)
          + ' · ' + winner.id + ' · ' + issue.property;
        override.hidden = false;
      }
      conflictsList.append(row);
    }
  }
  const entries = new Map([...document.querySelectorAll('[data-atf-inspector-component]')].map(node =>
    [node.dataset.atfInspectorComponent,node]));
  const workspace = frame.closest('[data-atf-workspace]');
  const tree = workspace.querySelector('[data-atf-component-tree]');
  const empty = workspace.querySelector('[data-atf-inspector-empty]');
  const addressable = node => node && typeof node.id === 'string' && /^[a-z][a-z0-9_.-]{0,95}$/.test(node.id)
    && Number.isInteger(node.index) && node.index >= 0 && node.index <= 9999 && typeof node.label === 'string'
    && typeof node.editable === 'boolean';
  const keyFor = node => node.id + ':' + node.index;
  const labelFor = node => node.label.slice(0,120) + ' · ' + (node.index + 1);
  const expanded = new Map();
  let selection;
  function drawTree(nodes) {
    if (!tree) return;
    const list = document.createElement('ul');
    const parents = [];
    const groups = new Map();
    nodes.forEach((node,position) => {
      if (!addressable(node)) return;
      const item = document.createElement('li');
      const pick = document.createElement('button');
      const key = keyFor(node);
      pick.type = 'button';
      pick.textContent = labelFor(node);
      if (!node.editable) pick.textContent += ' · ' + empty.dataset.protected;
      pick.dataset.atfTreeId = key;
      pick.setAttribute('aria-pressed',String(selection?.key === key));
      pick.addEventListener('click',() => afAtfSendPreview(frame,'inspect-select',key + ':pick'));
      const parentNode = Number.isInteger(node.parent) && node.parent >= 0 && node.parent < position ? parents[node.parent] : null;
      if (parentNode) {
        let group = groups.get(parentNode);
        if (!group) {
          group = document.createElement('details');
          group.open = expanded.get(parentNode.key) ?? true;
          group.addEventListener('toggle',() => expanded.set(parentNode.key,group.open));
          const summary = document.createElement('summary');
          summary.append(parentNode.pick);
          group.append(summary,document.createElement('ul'));
          parentNode.item.append(group);
          groups.set(parentNode,group);
        }
        group.lastElementChild.append(item);
      } else list.append(item);
      item.append(pick);
      parents[position] = {key,item,pick};
    });
    tree.querySelector('div').replaceChildren(list);
    tree.hidden = !list.children.length;
  }
  function clearSelection() {
    output.value = '';
    parent.replaceChildren(new Option('—',''));
    children.replaceChildren(new Option('—',''));
    parent.disabled = children.disabled = true;
    if (empty) empty.hidden = false;
    for (const node of entries.values()) node.hidden = true;
    if (tree) tree.hidden = true;
    showColors([]);
  }
  function send() {
    button.disabled = !frame.dataset.atfPreviewChannel;
    if (empty) empty.textContent = button.disabled ? empty.dataset.channel : empty.dataset.empty;
    const enabled = !button.disabled && button.getAttribute('aria-pressed') === 'true';
    afAtfSendPreview(frame,'inspect',enabled ? 'on' : 'off');
    if (!enabled) clearSelection();
  }
  button.addEventListener('click',() => {
    button.setAttribute('aria-pressed',String(button.getAttribute('aria-pressed') !== 'true'));
    send();
  });
  frame.addEventListener('load',() => { clearSelection(); send(); });
  parent.addEventListener('change',() => {
    if (parent.value) afAtfSendPreview(frame,'inspect-related','parent');
  });
  children.addEventListener('change',() => {
    if (children.value !== '') afAtfSendPreview(frame,'inspect-related',children.value);
  });
  window.addEventListener('message',event => {
    const data = event.data;
    if (event.source !== frame.contentWindow || event.origin !== 'null' || data?.version !== 1
        || !frame.dataset.atfPreviewChannel || data.channel !== frame.dataset.atfPreviewChannel
        || button.getAttribute('aria-pressed') !== 'true') return;
    if (data.type === 'inspect-available' && Array.isArray(data.value)) {
      const nodes = data.value.slice(0,256);
      const available = nodes.filter(addressable);
      if (empty) empty.textContent = available.length ? empty.dataset.empty : empty.dataset.unavailable;
      if (!available.some(node => keyFor(node) === selection?.key)) clearComponent();
      drawTree(nodes);
      if (selection) afAtfSendPreview(frame,'inspect-select',selection.key + ':restore');
      return;
    }
    if (data.type !== 'inspect-component' || !addressable(data.value)) return;
    const node = data.value;
    if (!Array.isArray(node.children)) return;
    const key = keyFor(node);
    selection = {key};
    output.value = labelFor(node);
    if (empty) {
      empty.textContent = node.editable && entries.has(node.id) ? empty.dataset.empty : empty.dataset.protected;
      empty.hidden = node.editable && entries.has(node.id);
    }
    for (const [id,section] of entries) section.hidden = !node.editable || id !== node.id;
    for (const pick of tree?.querySelectorAll('[data-atf-tree-id]') || []) {
      pick.setAttribute('aria-pressed',String(pick.dataset.atfTreeId === key));
      if (pick.dataset.atfTreeId === key) {
        for (let group = pick.closest('details'); group && group !== tree; group = group.parentElement.closest('details')) group.open = true;
      }
    }
    if (Array.isArray(node.colors) && (!node.restore || workspace.querySelector('[data-atf-current-mode="expert"]'))) showColors(node.colors);
    parent.replaceChildren(new Option('—',''));
    if (addressable(node.parent)) parent.add(new Option(labelFor(node.parent),'parent'));
    parent.disabled = parent.options.length < 2;
    children.replaceChildren(new Option('—',''));
    node.children.slice(0,128).forEach((child,i) => {
      if (addressable(child)) children.add(new Option(labelFor(child),i));
    });
    children.disabled = children.options.length < 2;
    if (!node.restore) workspace.querySelector('[data-atf-area-link][href="#atf-studio-playground"]')?.click();
  });
  function clearComponent() {
    selection = null;
    output.value = '';
    if (empty) empty.hidden = false;
    for (const node of entries.values()) node.hidden = true;
    parent.disabled = children.disabled = true;
    showColors([]);
  }
  clearSelection();
  send();
})();

document.addEventListener('change',event => {
  const control = event.target;
  if (control.matches('[data-atf-composition]')) {
    control.form.elements.compositionDigest.value = control.selectedOptions[0]?.dataset.digest || '';
  }
});

document.addEventListener('change',event => {
  const control = event.target;
  if (!control.matches('[data-font-id-input]') || !control.value || !control.checkValidity()) return;
  const select = control.form.querySelector('select[name=fontId]');
  if (!select) return;
  if (![...select.options].some(option => option.value === control.value)) select.add(new Option(control.value,control.value));
  select.value = control.value;
});

const fontsMore = document.querySelector('[data-atf-fonts-more]');
if (fontsMore) fontsMore.addEventListener('click', async () => {
  const status = document.querySelector('[data-atf-fonts-status]');
  const page = Number(fontsMore.dataset.atfFontsPage) + 1;
  fontsMore.disabled = true;
  if (status) {
    status.textContent = '';
    afAtfTechDetails(status, null);
  }
  try {
    const result = await afAtfRequest(fontsMore.dataset.atfFontsUrl + '&page=' + page, {credentials:'same-origin',cache:'no-store'});
    afAtfRequire(result, Array.isArray(result.data?.items));
    for (const select of document.querySelectorAll('select[name=fontId]')) {
      for (const item of result.data.items) {
        if ([...select.options].some(option => option.value === item.id)) continue;
        select.add(new Option(item.family + ' · ' + item.weight + ' · ' + item.style + ' · ' + item.format,item.id));
      }
    }
    fontsMore.dataset.atfFontsPage = String(page);
    if (page * 50 >= Number(fontsMore.dataset.atfFontsTotal)) fontsMore.hidden = true;
  } catch (error) {
    if (status) afAtfShowError(status, error, fontsMore.dataset.atfFontsError);
  } finally {
    fontsMore.disabled = false;
  }
});

if ('IntersectionObserver' in window) {
  const thumbnails = new IntersectionObserver(entries => {
    for (const {target,isIntersecting} of entries) {
      if (!isIntersecting) continue;
      thumbnails.unobserve(target);
      afAtfThumbnail(target.dataset.atfThumbnail)
        .then(image => {
          if (!image) return;
          target.src = image;
          target.classList.remove('atf-thumbnail-pending');
        }).catch(error => afAtfThumbnailError(target, error));
    }
  });
  for (const thumbnail of document.querySelectorAll('[data-atf-thumbnail]')) {
    thumbnail.classList.add('atf-thumbnail-pending');
    thumbnail.hidden = false;
    thumbnails.observe(thumbnail);
  }
}
