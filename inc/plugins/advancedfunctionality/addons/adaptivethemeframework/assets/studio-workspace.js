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
  const endpoint = new URL(url, location.href);
  if (endpoint.origin !== location.origin) throw new AfAtfResponseError('network');
  endpoint.searchParams.set('atf_response', 'base64');
  let response, payload;
  try {
    response = await fetch(endpoint, {...options, cache:'no-store', redirect:'error',
      headers:{Accept:'application/vnd.atf.studio+base64'}});
    if (response.ok) payload = await response.text();
  } catch (error) {
    if (options.signal?.aborted) throw error;
    throw new AfAtfResponseError('network');
  }
  if (!response.ok) throw new AfAtfResponseError('http', null, response.status);
  let base64 = response.headers.get('Content-Type')?.split(';')[0] === 'application/vnd.atf.studio+base64';
  if (!base64) {
    const page = new DOMParser().parseFromString(payload, 'text/html');
    const node = page.querySelector('pre[data-atf-response]');
    if (!node) throw new AfAtfResponseError('missing');
    base64 = node.dataset.atfResponse === 'base64';
    payload = node.textContent;
  }
  let result;
  try {
    const json = base64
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

// Bind packaged srcdoc to the browser's actual ACP origin. The marker is
// server-owned markup; the hashed scripts and sandbox remain unchanged.
function afAtfPreviewSource(source) {
  const marker = '<meta data-atf-managed-origin>';
  if (!source.includes(marker)) return source;
  if (!['https:', 'http:'].includes(location.protocol)) throw new AfAtfResponseError('iframe');
  const meta = document.createElement('meta');
  meta.dataset.atfManagedOrigin = location.origin;
  return source.replace(marker, meta.outerHTML);
}

const setup = document.querySelector('[data-atf-setup]');
if (setup) {
  const button = setup.querySelector('button');
  const status = setup.querySelector('output');
  const key = 'atf-studio-setup:' + setup.dataset.atfSetup;
  const initialize = async () => {
    if (button.disabled) return;
    button.disabled = true;
    status.value = status.dataset.working;
    const body = new FormData(setup,button);
    try {
      const result = await afAtfRequest(setup.action,{method:'POST',body,credentials:'same-origin'});
      afAtfRequire(result, typeof result.data?.storage?.verified === 'boolean');
      location.reload();
    } catch (error) {
      afAtfShowError(status,error,status.dataset.error);
      button.disabled = false;
    }
  };
  setup.addEventListener('submit', event => { event.preventDefault(); initialize(); });
  try {
    if (!sessionStorage.getItem(key)) {
      sessionStorage.setItem(key,'1');
      initialize();
    }
  } catch { /* The same form can be submitted directly without browser storage. */ }
}

const management = document.querySelector('[data-atf-management]');
if (management) {
  const url = new URL(location.href);
  const old = url.hash.replace(/^#atf-studio-/,'');
  if (!url.searchParams.has('manage_view') && ['backups','migration','builds','history','packages','imports'].includes(old)
      && old !== management.dataset.atfManagement) {
    url.searchParams.set('manage_view',old);
    location.replace(url);
  }
}

const retry = document.querySelector('[data-atf-retry]');
if (retry) {
  const {action, fields, reason} = JSON.parse(retry.dataset.atfRetry);
  const workspace = retry.closest('[data-atf-workspace]');
  const matching = [...workspace.querySelectorAll('[name=studio_action]')]
    .filter(control => control.value === action && control.form);
  const control = matching.find(({form}) => ['resourceId','resourceVersion','revisionId','collectionId']
    .every(name => !fields[name] || form.querySelector('[name=' + name + ']')?.value === fields[name]));
  if (control) {
    for (const field of control.form.elements) {
      const name = field.name.replace(/\[\]$/, '');
      if (!(name in fields) || field.disabled || ['hidden','button','submit','file'].includes(field.type)) continue;
      const values = [fields[name]].flat().map(String);
      if (['checkbox','radio'].includes(field.type)) field.checked = values.includes(field.value);
      else if (field.multiple) for (const option of field.options) option.selected = values.includes(option.value);
      else field.value = values[0];
    }
    if (reason === 'atf.resource_key' && control.form.elements.slug) {
      control.form.elements.slug.setAttribute('aria-invalid','true');
    }
    for (let panel = control.closest('details'); panel; panel = panel.parentElement.closest('details')) panel.open = true;
  }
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
let afAtfComposition;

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
    busy = false, blocked = false, dragging;
  try {
    const stored = JSON.parse(sessionStorage.getItem(storageKey));
    if (stored?.version === version.value) ({history, cursor} = stored);
  } catch { /* The editor also works with no browser storage. */ }
  const dirty = () => fields.some((field, i) => field.value !== saved[i]);
  const controls = editor => [...editor.elements].filter(field => field.name && !field.disabled &&
    !field.hasAttribute('data-atf-preview-only') && ['INPUT','TEXTAREA','SELECT'].includes(field.tagName)
    && (field.hasAttribute('data-atf-draft-value') || !['hidden','file','submit','button'].includes(field.type)));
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
  const compositionActions = ['families.schema','families.defaults','families.recipe','families.layout',
    'families.visual','families.policy','families.template','families.css'];
  const actionFor = editor => editor.querySelector('button[name=studio_action]')?.value;
  const visualForms = [...workspace.querySelectorAll('form')].filter(editor =>
    !editor.hasAttribute('data-atf-component-recovery') && editor.action === form.action && editor.elements.source?.value === form.elements.source.value
    && editor.elements.revision?.value === form.elements.revision.value
    && compositionActions.includes(actionFor(editor)));
  visualForms.sort((left,right) => compositionActions.indexOf(actionFor(left)) - compositionActions.indexOf(actionFor(right)));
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
  const bookmarkWorkspace = () => {
    for (const editor of workspace.querySelectorAll('form')) bookmark(editor);
  };
  bookmarkWorkspace();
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
  const candidate = (color = false) => workspace.dispatchEvent(new CustomEvent('af:atf:visual-candidate',{detail:{color}}));
  function remember() {
    try { sessionStorage.setItem(storageKey, JSON.stringify({version:version.value, history, cursor})); }
    catch { /* Large checkpoints remain usable in this workspace. */ }
  }
  const versionLabel = form.querySelector('[data-atf-version]');
  function showVersion() {
    versionLabel.value = form.dataset.atfVersionLabel + ' #' + version.value;
  }
  const previewEnabled = Boolean(workspace.querySelector('[data-atf-playground] [data-atf-load-fragment]'));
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
    if (!result.tokens) return;
    form.querySelectorAll('[data-token-row]').forEach(row => {
      const id = row.dataset.tokenRow;
      const origin = result.tokens.provenance[id] || {};
      if (result.familyTokens) row.querySelector('[data-family]').textContent = tokenText(result.familyTokens[id]);
      row.querySelector('[data-effective]').textContent = tokenText(result.tokens.values[id]);
      row.querySelector('[data-origin]').textContent = origin.reference
        ? [origin.source, origin.reference, origin.valueSource].join(' → ') : (origin.source || '');
      row.querySelector('[data-dependents]').textContent = (result.tokens.dependents?.[id] || []).join(', ');
      syncHelpers(row);
    });
  }
  function tokenPatch() {
    const patch = {};
    fields.forEach((field,i) => {
      if (field.dataset.token && field.value !== saved[i]) patch[field.dataset.token] = typedValue(field);
    });
    return patch;
  }
  function scopeDefaults(data, editor) {
    if (!editor.matches('[data-atf-defaults]')) return;
    data.delete('replaceDefaults');
    data.set('patchDefaults','1');
    for (const field of controls(editor)) {
      if (valueOf(field) === baseline.get(field)) data.delete(field.name);
    }
  }
  afAtfComposition = () => {
    const commands = [];
    for (const editor of visualForms) {
      if (!controls(editor).some(field => valueOf(field) !== baseline.get(field))) continue;
      const input = Object.create(null);
      const data = new FormData(editor);
      scopeDefaults(data,editor);
      for (const [name,value] of data) {
        if (['my_post_key','source','revision','expectedVersion','studio_action'].includes(name)) continue;
        if (name.endsWith('[]')) (input[name.slice(0,-2)] ??= []).push(value);
        else input[name] = value;
      }
      commands.push({action:actionFor(editor),fields:input});
    }
    const patch = tokenPatch();
    if (Object.keys(patch).length) commands.push({action:'families.edit',fields:{patch:JSON.stringify(patch)}});
    return {version:version.value,commands};
  };
  workspace.addEventListener('af:atf:preview-tokens',event => {
    refreshPreview({data:event.detail});
  });
  function schedule() {
    workspace.querySelector('[data-back]').disabled = busy || blocked || (!pendingIndex && cursor === 0);
    workspace.querySelector('[data-forward]').disabled = busy || blocked || (pendingIndex === pending.length - 1 && (dirty() || cursor === history.length));
    workspace.querySelector('[data-atf-save]').disabled = busy || blocked || (!dirty() && !localEditor());
    if (blocked || busy) return;
    const changed = dirty() || localEditor();
    output.dataset.state = changed ? 'dirty' : 'saved';
    output.value = changed ? labels.dirty : labels.saved;
    afAtfTechDetails(output, null);
  }
  function change(field, color = false) {
    const changed = readPending();
    if (changed.every((value,i) => value === pending[pendingIndex][i])) return;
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
    if (previewEnabled && !blocked && !busy) candidate(color);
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
    else if (event.target.matches('input:is([type=range],[type=color])[data-token-literal]')) {
      const row = event.target.closest('[data-token-row]');
      const field = row.querySelector('[data-token]');
      field.value = event.target.value + (event.target.dataset.unit || '');
      const color = event.target.type === 'color';
      if (!color) syncHelpers(row);
      change(field,color);
    }
  });
  form.addEventListener('change', event => {
    if (!event.target.matches('[data-token-reference],[data-token-literal]') || !event.target.value) return;
    const row = event.target.closest('[data-token-row]');
    const field = row.querySelector('[data-token]');
    if (!event.target.checkValidity()) return;
    field.value = event.target.value + (event.target.dataset.unit || '');
    if (event.target.matches('[data-token-reference]')) event.target.value = '';
    if (event.target.type !== 'color') syncHelpers(row);
    change(field,event.target.type === 'color');
  });
  form.addEventListener('pointerdown', event => {
    if (event.target.matches('input[type=range][data-token],input[type=range][data-token-literal]')) {
      dragging = event.target;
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
        const next = pending[pendingIndex];
        const changedEditors = new Set();
        tracked.forEach((field,i) => {
          if (valueOf(field) === next[i]) return;
          setValue(field,next[i]);
          if (visualForms.includes(field.form)) changedEditors.add(field.form);
        });
        for (const editor of changedEditors) editor.dispatchEvent(new Event('af:atf:draft-refresh'));
        lastField = null;
        if (previewEnabled) candidate();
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
      !['expectedVersion','my_post_key','studio_action'].includes(field.name)
      && !field.hasAttribute('data-atf-draft-value')).map(field => [field.name,field.value]);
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
      const freshEditor = editors.get(key);
      if (editor.matches('[data-atf-policy-editor]')) {
        for (const selector of ['[data-atf-policy-sources]','[data-atf-policy-badge]']) {
          const card = editor.closest('details');
          const node = freshEditor.closest('details').querySelector(selector);
          if (node) card.querySelector(selector)?.replaceWith(node.cloneNode(true));
        }
        editor.querySelector('[data-atf-policy-comparison]').hidden = true;
      }
      const incoming = controls(freshEditor);
      const live = controls(editor);
      const editorWasClean = live.every(field => valueOf(field) === baseline.get(field));
      live.forEach((field,i) => {
        const next = incoming[i];
        if (next?.name !== field.name || next.dataset.token !== field.dataset.token) return;
        const value = valueOf(next);
        if (valueOf(field) === baseline.get(field)) {
          setValue(field,value);
          baseline.set(field,value);
        } else if (value !== baseline.get(field)) stale.add(editor);
      });
      if (editor.matches('[data-atf-recipe-editor],[data-atf-policy-editor]') || editor.querySelector('[data-atf-animation-editor]')) {
        editor.dispatchEvent(new Event('af:atf:draft-refresh'));
        if (editorWasClean) bookmark(editor);
      }
    }
    if (except !== form && wasClean) saved = read();
    resetPending();
    if (previewEnabled) workspace.dispatchEvent(new Event('af:atf:preview-refresh'));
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
  let comparison;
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
      else {
        schedule();
        if (previewEnabled) candidate();
      }
    }
    conflict.append(button(labels.reload,() => resolve(false)));
    if (!checkpoint && (submitter || editor === form)) conflict.append(button(labels.merge,() => resolve(true)));
  }
  async function save() {
    if (busy || blocked) return;
    const editors = visualForms.filter(editor => controls(editor).some(field => valueOf(field) !== baseline.get(field)));
    if (dirty()) editors.push(form);
    for (const editor of editors) {
      if (!editor.checkValidity()) {
        const invalid = editor.querySelector(':invalid');
        const mode = editor.closest('[data-atf-workspace-mode]')?.dataset.atfWorkspaceMode;
        if (mode) workspace.querySelector('[data-atf-mode="' + mode + '"]')?.click();
        const area = editor.closest('[data-atf-area]');
        if (area?.id) workspace.querySelector('[data-atf-area-link][href="#' + area.id + '"]')?.click();
        for (let panel = invalid?.closest('details'); panel; panel = panel.parentElement.closest('details')) panel.open = true;
        output.value = labels.invalid_draft;
        editor.reportValidity();
        return;
      }
    }
    let savedSteps = 0;
    for (const editor of editors) {
      const outcome = await run(editor, editor === form ? null : editor.querySelector('button[name=studio_action]'));
      if (outcome === 'saved' || outcome === 'refresh') savedSteps++;
      if (outcome !== 'saved' || controls(editor).some(field => valueOf(field) !== baseline.get(field))) {
        if (savedSteps && (dirty() || localEditor())) {
          output.value = labels.partial.replace('{count}', String(savedSteps)) + ' ' + output.value;
        }
        return;
      }
    }
  }
  async function run(editor, submitter, checkpoint) {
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
      data.set('patch',JSON.stringify(tokenPatch()));
    } else {
      scopeDefaults(data,editor);
    }
    const submitted = controls(editor).map(field => [field,valueOf(field)]);
    busy = true;
    schedule();
    editor.setAttribute('aria-busy', 'true');
    output.dataset.state = 'saving';
    output.value = labels.saving;
    afAtfTechDetails(output, null);
    let retry = false, committed = false;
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
      committed = true;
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
      if (editor.hasAttribute('data-atf-component-recovery')) {
        busy = false;
        location.reload();
        return 'refresh';
      }
      if (editor === form && !checkpoint) {
        saved = current;
        submitted.forEach(([field,value]) => baseline.set(field,value));
        resetPending();
        if (previewEnabled) candidate();
        else refreshPreview(result);
      } else {
        submitted.forEach(([field,value]) => baseline.set(field,value));
        resetPending();
        const fresh = await readWorkspace();
        const next = fresh.querySelector('[data-atf-draft] [name=expectedVersion]');
        if (next?.value !== version.value) throw Error();
        updateForms(fresh);
        if (!previewEnabled) refreshPreview(result);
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
      return 'saved';
    } catch (error) {
      afAtfShowError(output, error, labels.save_failed);
      if (committed) {
        output.value = labels.refresh_failed;
        return 'refresh';
      }
    } finally {
      busy = false;
      editor.removeAttribute('aria-busy');
      delete output.dataset.state;
      const message = output.value;
      const tech = output.nextElementSibling;
      const techShown = tech?.hasAttribute('data-atf-tech') && !tech.hidden;
      schedule();
      if (!retry) {
        output.dataset.state = 'attention';
        output.value = message;
        if (techShown) tech.hidden = false;
      }
    }
  }
  function replay(undo) {
    const item = history[cursor - (undo ? 1 : 0)];
    if (item && !dirty() && !localEditor()) run(form,null,{item,undo});
  }
  // The toolbar saves dirty editors, even when the separate Global form is hidden.
  workspace.querySelector('[data-atf-save]')?.addEventListener('click',event => {
    event.preventDefault();
    save();
  });
  form.addEventListener('submit', event => { event.preventDefault(); save(); });
  workspace.addEventListener('submit', event => {
    const editor = event.target;
    if (editor === form || editor.action !== form.action) return;
    const action = event.submitter?.value || editor.querySelector('[name=studio_action]')?.value;
    if (historyActions.has(action) && editor.elements.expectedVersion) {
      event.preventDefault();
      if (editor.matches('[data-atf-policy-editor]') || editor.querySelector('[data-atf-animation-editor]')) run(editor,event.submitter);
      else if (visualForms.includes(editor)) save();
      else if (busy || dirty() || localEditor() || blocked) output.value = labels.save_first;
      else run(editor,event.submitter);
    } else if (busy || dirty() || localEditor() || blocked) {
      event.preventDefault();
      output.value = labels.save_first;
    }
  });
  workspace.addEventListener('click',event => {
    const preset = event.target.closest('[data-atf-pick-default]');
    if (preset) {
      const select = workspace.querySelector('form[data-atf-defaults]')?.elements[preset.dataset.atfPickDefault + 'Revision'];
      const revision = preset.dataset.atfDefaultRevision;
      if (select && [...select.options].some(option => option.value === revision)) {
        select.value = revision;
        select.dispatchEvent(new Event('change',{bubbles:true}));
        select.focus({preventScroll:true});
      }
    }
    const reset = event.target.closest('[data-atf-reset-component-color]');
    if (reset) {
      const field = reset.form.elements[reset.dataset.atfResetComponentColor];
      setValue(field,'');
      change(field,true);
    }
  });
  function editVisual(event) {
    const field = event.target;
    const editor = field.form;
    if (!visualForms.includes(editor)) return;
    if (field.matches('[data-atf-component-color]')) {
      const raw = editor.elements[field.dataset.atfComponentColor];
      raw.value = field.value;
      change(raw,true);
    } else if (visualFields.includes(field)) {
      const color = field.closest('.atf-studio-color-property')?.querySelector('[data-atf-component-color]');
      if (color && /^#[0-9a-f]{6}$/i.test(field.value || field.placeholder)) color.value = field.value || field.placeholder;
      change(field);
    }
  }
  workspace.addEventListener('input',editVisual);
  workspace.addEventListener('change',editVisual);
  workspace.addEventListener('click',event => {
    const shortcut = event.target.closest('[data-atf-effect-component]');
    if (shortcut) {
      const rule = [...workspace.querySelectorAll('[data-atf-animation-rule]')].find(node =>
        node.querySelector('[name=policyTarget]')?.value === shortcut.dataset.atfEffectComponent);
      const target = rule || workspace.querySelector('[data-atf-animation-rule]');
      const field = target?.querySelector('select[name=effectComponent]');
      if (target) target.open = true;
      if (field && [...field.options].some(option => option.value === shortcut.dataset.atfEffectComponent)) {
        field.value = shortcut.dataset.atfEffectComponent;
        field.dispatchEvent(new Event('change',{bubbles:true}));
      }
    }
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
  // Editor setup may set display-dependent defaults and normalize stored values.
  // Capture those values before the first Preview request or user interaction.
  queueMicrotask(() => {
    bookmarkWorkspace();
    resetPending();
    schedule();
  });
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
  let preview = document.querySelector('[data-atf-token-preview]');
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
  const viewport = preview.parentElement;
  const zoomButtons = [...form.querySelectorAll('[data-atf-preview-zoom]')];
  const zoomRange = form.querySelector('[data-atf-zoom-range]');
  const zoomPercent = form.querySelector('[data-atf-zoom-percent]');
  const expand = form.querySelector('[data-atf-preview-expand]');
  const previewPanel = form.closest('.atf-studio-preview');
  const layout = form.closest('.atf-studio-workspace');
  let zoom = 'fit', manualScale = 100, scrollPosition = '';
  const zoomKey = 'af-atf-workspace-zoom:' + (form.elements.snapshot?.value || 'default');
  try {
    const preference = JSON.parse(sessionStorage.getItem(zoomKey));
    if (['fit','actual','manual'].includes(preference?.zoom)) zoom = preference.zoom;
    if (Number.isFinite(preference?.scale)) manualScale = Math.min(200,Math.max(25,preference.scale));
  } catch { /* The preview also works without stored preferences. */ }
  const rememberZoom = () => {
    try {sessionStorage.setItem(zoomKey,JSON.stringify({zoom,scale:manualScale}));} catch { /* Optional preference. */ }
  };
  const fitPreview = () => {
    const width = Number(preview.getAttribute('width'));
    if (!width || !viewport.clientWidth) return;
    const scale = zoom === 'fit' ? Math.min(1, viewport.clientWidth / width) : manualScale / 100;
    viewport.style.setProperty('--atf-preview-scale', String(scale));
    if (zoomRange) zoomRange.value = String(Math.round(scale * 20) * 5);
    if (zoomPercent) zoomPercent.value = Math.round(scale * 100) + '%';
    for (const choice of zoomButtons) choice.setAttribute('aria-pressed', String(choice.dataset.atfPreviewZoom === zoom));
  };
  const setZoom = value => {
    zoom = 'manual';
    manualScale = Math.max(25, Math.min(200, value));
    rememberZoom();
    fitPreview();
  };
  if ('ResizeObserver' in window) new ResizeObserver(fitPreview).observe(viewport);
  for (const button of zoomButtons) button.addEventListener('click', () => {
    zoom = button.dataset.atfPreviewZoom;
    if (zoom === 'fit') viewport.scrollLeft = 0;
    else manualScale = 100;
    rememberZoom();
    fitPreview();
  });
  zoomRange?.addEventListener('input', () => setZoom(Number(zoomRange.value)));
  for (const button of form.querySelectorAll('[data-atf-zoom-step]')) {
    button.addEventListener('click', () => setZoom(Number(zoomRange.value) + Number(button.dataset.atfZoomStep)));
  }
  const syncExpanded = () => {
    expand?.setAttribute('aria-pressed', String(document.fullscreenElement === previewPanel
      || layout?.hasAttribute('data-atf-preview-expanded')));
    fitPreview();
  };
  document.addEventListener('fullscreenchange', syncExpanded);
  document.addEventListener('keydown',event => {
    if (event.key !== 'Escape' || !layout?.hasAttribute('data-atf-preview-expanded')) return;
    layout.removeAttribute('data-atf-preview-expanded');
    syncExpanded();
    expand?.focus();
  });
  expand?.addEventListener('click', async () => {
    if (document.fullscreenElement === previewPanel) {
      await document.exitFullscreen();
    } else if (layout?.hasAttribute('data-atf-preview-expanded')) {
      layout.removeAttribute('data-atf-preview-expanded');
    } else {
      try {
        if (!previewPanel.requestFullscreen) throw new Error();
        await previewPanel.requestFullscreen();
      } catch {
        layout?.setAttribute('data-atf-preview-expanded', '');
      }
    }
    syncExpanded();
  });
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
    fitPreview();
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
    const signal = begin();
    const data = new FormData(form);
    for (const field of ['module','af_view','atf_tab']) data.delete(field);
    data.set('my_post_key',form.dataset.atfPreviewKey);
    data.set('studio_action','preview.document');
    const composition = afAtfComposition?.();
    if (composition?.commands.length) {
      data.set('expectedVersion',composition.version);
      data.set('composition',JSON.stringify(composition.commands));
    }
    if (candidate?.select && candidate.editor) {
      const editor = candidate.editor;
      const draft = new FormData(editor);
      if (editor.matches('[data-atf-template-editor]')) {
        data.set('scenario','component');
        data.set('component',draft.get('component'));
        data.set('variants','default');
        data.set('sizes','default');
        data.set('states','default');
        data.set('state2','');
      } else if (editor.matches('[data-atf-component-rule]')) {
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
      } else if (editor.matches('[data-atf-advanced-policy]')) {
        const kind = draft.get('policyKind'), target = draft.get('policyTarget');
        if (kind === 'animation') {
          const id = target || draft.get('effectComponent');
          const native = ({
            'atf.index.forum-card':'index-grid','atf.index.category':'index-grid','atf.forum.topic-card':'forum-display',
            'atf.postbit.composition':'thread','atf.thread.breadcrumbs':'thread','atf.menu.rail':'navigation','atf.header.panel':'header',
            'atf.thread.editor':'editor','atf.index.statistics':'statistics'
          })[id];
          if (native) {
            const actual = preview.dataset.atfPreviewScenario;
            data.set('scenario',native === 'index-grid' && actual === 'index-full' ? actual : native);
          } else {
            data.set('scenario','component');
            data.set('component',id);
          }
        } else if (kind === 'header') {
          data.set('scenario','header');
          const mode = target.split(':')[0];
          if (mode !== 'appearance') data.set('viewportWidth',({desktop:1440,tablet:834,mobile:390})[mode]);
        } else {
          data.set('scenario',({postbit:'thread',profile:'profile',thread:'thread',
            theme:'index-grid',application:'application','character-sheet':'sheet'})[target]);
        }
      }
    }
    try {
      const result = await afAtfRequest(form.dataset.atfPreviewUrl,{method:'POST',body:data,credentials:'same-origin',signal});
      if (signal.aborted) return;
      const view = result.data;
      afAtfRequire(result, typeof view?.document === 'string' && view.document.length > 0
        && typeof view.channel === 'string' && /^(?:[a-f0-9]{32})?$/.test(view.channel)
        && Number.isInteger(view.width) && view.width > 0
        && typeof view.framedComponent === 'string' && typeof view.values?.scenario === 'string'
        && typeof view.values.component === 'string'
        && Array.isArray(view.issues) && ['variants','sizes','states','state2']
          .every(name => Array.isArray(view.options?.[name]) && typeof view.values[name] === 'string'));
      if (composition?.commands.length && !view.channel) {
        throw new AfAtfResponseError('iframe', result);
      }
      const next = await stageDocument(result, signal);
      if (signal.aborted) {
        next.remove();
        return;
      }
      const keepPosition = preview.dataset.atfPreviewScenario === next.dataset.atfPreviewScenario;
      const outerScroll = viewport.scrollLeft;
      preview.remove();
      preview = next;
      preview.hidden = false;
      preview.setAttribute('data-atf-token-preview','');
      workspace.dispatchEvent(new CustomEvent('af:atf:preview-mounted',{detail:preview}));
      if (!keepPosition) scrollPosition = '';
      else if (scrollPosition) afAtfSendPreview(preview,'restore-scroll',scrollPosition);
      if (view.tokenView?.tokens?.values && view.tokenView.tokens.provenance) {
        workspace.dispatchEvent(new CustomEvent('af:atf:preview-tokens',{detail:view.tokenView}));
      }
      diagnostics.value = '';
      afAtfTechDetails(status, null);
      notices?.replaceChildren();
      issues.value = [...view.issues, ...(view.channel && !next.dataset.atfPreviewChannel
        ? [status.dataset.channelError] : [])].join(' · ');
      for (const name of componentFields.slice(1)) {
        form.elements[name].replaceChildren(...view.options[name]
          .map(option => new Option(option,option,false,option === view.values[name])));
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
      viewport.scrollLeft = keepPosition ? outerScroll : 0;
    } catch (error) {
      if (!signal.aborted) {
        afAtfShowError(status, error, status.dataset.error);
        issues.value = preview.hidden ? '' : status.dataset.stale;
      }
    } finally {
      if (!signal.aborted) form.removeAttribute('aria-busy');
    }
  }
  function stageDocument(result, signal) {
    const view = result.data;
    return new Promise((resolve,reject) => {
      const next = preview.cloneNode(false);
      next.removeAttribute('srcdoc');
      next.removeAttribute('data-atf-token-preview');
      next.width = view.width;
      next.dataset.atfPreviewChannel = view.channel;
      next.dataset.atfPreviewScenario = view.values.scenario;
      next.dataset.atfFramedComponent = view.framedComponent;
      next.setAttribute('sandbox',view.channel ? 'allow-scripts' : '');
      next.hidden = true;
      let documentLoaded = false;
      let channelReady = false;
      const finish = error => {
        clearTimeout(timeout);
        signal.removeEventListener('abort',abort);
        window.removeEventListener('message',acknowledge);
        next.removeEventListener('load',loaded);
        if (error) {
          next.remove();
          reject(error);
        } else resolve(next);
      };
      const abort = () => finish(signal.reason);
      const loaded = () => {
        documentLoaded = true;
        if (!view.channel || channelReady) finish();
      };
      const acknowledge = ({source,origin,data}) => {
        if (source === next.contentWindow && origin === 'null' && data?.version === 1
            && data.channel === view.channel && data.type === 'document-ready' && data.value === true) {
          channelReady = true;
          if (documentLoaded) finish();
        }
      };
      const failed = () => finish(new AfAtfResponseError('iframe',result));
      const timeout = setTimeout(() => {
        if (!documentLoaded) return failed();
        delete next.dataset.atfPreviewChannel;
        finish();
      },5000);
      signal.addEventListener('abort',abort,{once:true});
      try {
        if (view.channel) window.addEventListener('message',acknowledge);
        next.addEventListener('load',loaded,{once:true});
        next.srcdoc = afAtfPreviewSource(view.document);
        preview.after(next);
      } catch {
        failed();
      }
    });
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
  workspace.addEventListener('af:atf:preview-invalidated',() => {
    pending?.abort();
    clearTimeout(timer);
    form.removeAttribute('aria-busy');
    status.value = '';
  });
  workspace.addEventListener('af:atf:preview-refresh',() => requestDocument());
  workspace.addEventListener('af:atf:preview-index', () => {
    form.elements.scenario.value = 'index-grid';
    clearTimeout(timer);
    requestDocument();
  });
  form.closest('[data-atf-workspace]').addEventListener('af:atf:visual-candidate',event => {
    pending?.abort();
    clearTimeout(timer);
    timer = setTimeout(() => requestDocument(event.detail),event.detail?.color ? 600 : 240);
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
    if (event.target === zoomRange) return;
    pending?.abort();
    if (event.target === form.elements.width) form.elements.viewportWidth.value = '';
    clearTimeout(timer);
    timer = setTimeout(requestDocument,200);
    setModes();
  });
  fragment.addEventListener('click',async () => {
    if (!preview.dataset.atfPreviewChannel || afAtfComposition?.().commands.length || preview.dataset.atfPreviewScenario !== 'component'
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
    if (data.type === 'scroll-position' && typeof data.value === 'string' && /^\d{1,7}:\d{1,7}$/.test(data.value)) {
      scrollPosition = data.value;
    } else if (data.type === 'layout-diagnostics' && typeof data.value === 'string') {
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
  queueMicrotask(() => requestDocument());
})();

document.addEventListener('focusin', async event => {
  const textarea = event.target.closest?.('textarea[data-atf-expert-editor]');
  if (!textarea?.dataset.atfEditorUrl || textarea.dataset.atfEditorOpened) return;
  textarea.dataset.atfEditorOpened = 'true';
  try {
    const url = new URL(textarea.dataset.atfEditorUrl, location.href);
    if (url.origin !== location.origin) throw new Error();
    const editor = await import(url.href);
    // A mode switch may have moved focus while the local editor was loading.
    if (document.activeElement !== textarea || !textarea.getClientRects().length) {
      delete textarea.dataset.atfEditorOpened;
      return;
    }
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
  if (!inspectorSearch || !tokenFilter) return;
  const editor = workspace.querySelector('[data-atf-start-area]');
  const filterTokens = () => {
    const easy = editor?.dataset.atfCurrentMode === 'easy';
    const needle = inspectorSearch.value.trim().toLowerCase();
    const filter = easy ? '' : tokenFilter.value;
    for (const group of workspace.querySelectorAll('[data-atf-token-group]')) {
      let visible = false;
      for (const row of group.querySelectorAll('[data-token-row]')) {
        const local = row.querySelector('[data-token]').value !== '';
        const referenced = row.querySelector('[data-dependents]').textContent !== '';
        const name = easy ? row.querySelector('.atf-token-name').textContent : row.textContent;
        row.hidden = (easy && row.dataset.atfWorkspaceMode === 'advanced')
          || !name.toLowerCase().includes(needle)
          || (filter === 'local' && !local) || (filter === 'referenced' && !referenced);
        visible ||= !row.hidden;
      }
      group.hidden = !visible;
      if (visible && needle) group.open = true;
    }
  };
  inspectorSearch?.addEventListener('input',filterTokens);
  tokenFilter.addEventListener('change',filterTokens);
  workspace.addEventListener('af:atf:mode-change',filterTokens);
  workspace.addEventListener('af:atf:open-token',event => {
    const row = document.getElementById('atf-token-' + event.detail);
    if (!row || !workspace.contains(row)) return;
    inspectorSearch.value = tokenFilter.value = '';
    filterTokens();
    workspace.querySelector('[data-atf-area-link][href="#atf-studio-global"]')?.click();
    row.closest('details').open = true;
    [...row.querySelectorAll('[data-token],[data-token-literal]')].find(field => field.getClientRects().length)?.focus();
  });
})();

// Workspace shell (modes, navigation, command mirrors) must initialize even when
// no editable draft form is present, otherwise mode buttons and nav stay inert.
(() => {
  const workspace = document.querySelector('[data-atf-workspace]');
  const editor = workspace?.querySelector('[data-atf-start-area]');
  if (!editor) return;
  const modes = [...workspace.querySelectorAll('[data-atf-mode]')];
  const sections = [...editor.querySelectorAll('[data-atf-area]')];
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
    const modeChanged = editor.dataset.atfCurrentMode !== currentMode;
    editor.dataset.atfCurrentMode = currentMode;
    editor.dataset.atfCurrentArea = activeArea;
    if (modeChanged) workspace.dispatchEvent(new Event('af:atf:mode-change'));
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
  const parkedAreas = new Map();
  function selectMode(value) {
    if (!modes.some(button => button.dataset.atfMode === value && !button.disabled)) value = 'easy';
    currentMode = value;
    for (const button of modes) button.setAttribute('aria-pressed', String(button.dataset.atfMode === value));
  }
  function changeMode(value) {
    const previousMode = currentMode;
    selectMode(value);
    if (!areaVisible(activeArea)) {
      if (currentMode !== previousMode && activeArea) parkedAreas.set(previousMode,activeArea);
      activeArea = areaVisible('playground') ? 'playground' : (areaIds.find(areaVisible) || '');
    }
    const parked = parkedAreas.get(currentMode);
    if (parked && areaVisible(parked)) {
      activeArea = parked;
      parkedAreas.delete(currentMode);
    }
    refresh();
  }
  function areaVisible(area) {
    // Selected components are controlled by the inspector and remain mounted.
    return area === 'components' || sections.some(section =>
      section.dataset.atfArea === area && modeAllows(section.dataset.atfWorkspaceMode));
  }
  function showArea(area, focusId) {
    const target = focusId ? document.getElementById(focusId) : null;
    const required = sections.find(section => section.dataset.atfArea === area)?.dataset.atfWorkspaceMode;
    if (!modeAllows(required)) selectMode(required);
    if (!areaVisible(area)) return;
    parkedAreas.clear();
    activeArea = area;
    refresh();
    if (target && !target.hidden && focusId !== 'atf-studio-playground') {
      if (target.tagName === 'DETAILS') target.open = true;
      target.focus({preventScroll:true});
      target.scrollIntoView({block:'nearest'});
    }
  }
  for (const button of modes) button.addEventListener('click', () => {
    changeMode(button.dataset.atfMode);
    try { sessionStorage.setItem('af-atf-studio-mode',currentMode); } catch { /* Optional preference. */ }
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
      if (link.dataset.atfRecipeRole) {
        const recipe = [...editor.querySelectorAll('[data-atf-recipe-editor]')].find(form =>
          form.elements.editorRole?.value === link.dataset.atfRecipeRole);
        const details = recipe?.querySelector('details');
        if (details) {
          details.open = true;
          details.querySelector('summary')?.focus({preventScroll:true});
          details.scrollIntoView({block:'nearest'});
        }
      }
      history.replaceState(history.state,'','#' + id);
    });
  }
  let selectedMode;
  try { selectedMode = sessionStorage.getItem('af-atf-studio-mode'); } catch { /* Optional preference. */ }
  workspace.addEventListener('click',event => {
    const link = event.target.closest('[data-atf-open-component]');
    if (!link) return;
    const target = document.getElementById(link.hash.slice(1));
    if (!target) return;
    event.preventDefault();
    showArea('playground');
    workspace.dispatchEvent(new CustomEvent('af:atf:open-component',{
      detail:{id:target.dataset.atfInspectorComponent,editor:link.closest('form')}
    }));
  });
  const areaIds = sections.filter(section => section.dataset.atfArea).map(section => section.dataset.atfArea);
  const hashArea = location.hash ? areaOf(location.hash.slice(1)) : '';
  const preferred = editor.dataset.atfStartArea;
  activeArea = areaIds.includes(hashArea) ? hashArea : (areaIds.includes(preferred) ? preferred : (areaIds[0] || ''));
  const required = sections.find(section => section.dataset.atfArea === hashArea)?.dataset.atfWorkspaceMode;
  if (new URLSearchParams(location.search).has('editSvg')) {
    selectedMode = 'expert';
    activeArea = 'expert';
  } else if (required === 'expert' || (required === 'advanced' && selectedMode !== 'expert')) {
    selectedMode = required;
  }
  changeMode(selectedMode);
  if (areaIds.includes(hashArea)) {
    const target = document.getElementById(location.hash.slice(1));
    if (target && !target.hidden) {
      if (target.tagName === 'DETAILS') target.open = true;
      target.scrollIntoView({block:'nearest'});
    }
  }

})();

function afAtfSuggestSlug(name, slug, maxLength) {
  const cyrillic = Object.fromEntries([...'абвгдеёжзийклмнопрстуфхцчшщъыьэюя']
    .map((letter,index) => [letter,['a','b','v','g','d','e','yo','zh','z','i','y','k','l','m','n','o','p','r','s',
      't','u','f','kh','ts','ch','sh','shch','','y','','e','yu','ya'][index]]));
  let previous = slug.value;
  let manual = Boolean(previous);
  slug.addEventListener('input', () => { manual = slug.value !== ''; previous = slug.value; });
  name.addEventListener('input', () => {
    if (manual || slug.value !== previous) return;
    const value = name.value.toLowerCase().normalize('NFKD').replace(/\p{M}/gu,'')
      .replace(/[а-яё]/g, letter => cyrillic[letter])
      .replace(/[^a-z0-9]+/g,'-').replace(/^-+|-+$/g,'');
    const fallback = name.value.trim() ? 'atf-' + [...name.value.trim()].slice(0,12)
      .map(letter => letter.codePointAt(0).toString(36)).join('-') : '';
    const prefixed = value ? (/^\d/.test(value) ? 'atf-' + value : value) : fallback;
    slug.value = previous = prefixed.slice(0,maxLength).replace(/-+$/,'');
  });
}

for (const form of document.querySelectorAll('form.atf-resource-editor')) {
  if (form.elements.asset_name && form.elements.slug) afAtfSuggestSlug(form.elements.asset_name, form.elements.slug, 96);
}

for (const wizard of document.querySelectorAll('[data-atf-create-family]')) {
  const submit = wizard.querySelector('[type=submit]');
  const status = wizard.querySelector('[data-atf-create-status]');
  afAtfSuggestSlug(wizard.elements.name, wizard.elements.slug, 96);
  const source = wizard.elements.creationSource;
  if (source) {
    const figures = wizard.querySelectorAll('[data-atf-source]');
    const preview = () => {
      for (const figure of figures) figure.hidden = figure.dataset.atfSource !== source.value;
    };
    source.addEventListener('change',preview);
    preview();
  }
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
  const queueForm = migration.querySelector('[data-atf-migration-queue]');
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
      else output.value = '';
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
    const issues = [...(plan.blockers || []),...(plan.prerequisites || []),...(plan.queueMessages || plan.queueIssues || [])];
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
  const loadPlan = async (runQueue = false) => {
    const previousDigest = plan?.sourceDigest;
    let result;
    if (runQueue) {
      const body = new FormData(queueForm);
      body.set('studio_action','migration.run_queue');
      result = await afAtfRequest(queueForm.action,{method:'POST',body,credentials:'same-origin'});
    } else {
      result = await afAtfRequest(migration.dataset.atfMigration,{credentials:'same-origin',cache:'no-store'});
    }
    afAtfRequire(result, typeof result.data?.sourceDigest === 'string');
    if (previousDigest !== result.data.sourceDigest) {
      accept.checked = false;
      if (expected && expected.value === previousDigest) expected.value = '';
    }
    plan = result.data;
    planStatus.value = '';
    afAtfTechDetails(planStatus, null);
    renderPlan();
  };
  const invalidatePlan = () => {
    if (expected && expected.value === plan?.sourceDigest) expected.value = '';
    blocked = true;
    plan = null;
    accept.checked = false;
    overview.hidden = checksStep.hidden = confirmStep.hidden = stagesStep.hidden = resultStep.hidden = true;
  };
  const refreshPlan = async (runQueue) => {
    if (busy) return;
    busy = true;
    invalidatePlan();
    runButton.disabled = true;
    if (queueForm) queueForm.querySelector('button').disabled = true;
    planStatus.value = '…';
    try {
      await loadPlan(runQueue);
    } catch (error) {
      afAtfShowError(planStatus, error, planStatus.dataset.error);
    } finally {
      busy = false;
      runButton.disabled = false;
      if (queueForm) queueForm.querySelector('button').disabled = false;
      renderStages();
    }
  };
  runButton.addEventListener('click',() => refreshPlan(false));
  queueForm?.addEventListener('submit',event => {
    event.preventDefault();
    refreshPlan(true);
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
        body.set('studio_action',event.submitter?.value || form.querySelector('button').value);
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
          invalidatePlan();
          afAtfShowError(planStatus, error, planStatus.dataset.error);
        }
        afAtfTechDetails(output, result);
      } catch (error) {
        invalidatePlan();
        afAtfShowError(planStatus, error, output.dataset.failed);
      } finally {
        busy = false;
        renderStages();
      }
    });
  }
}

for (const sourceEditor of document.querySelectorAll('[data-atf-svg-source-editor]')) {
  if (!window.CodeMirror) continue;
  const textarea = sourceEditor.querySelector('textarea');
  let editor;
  sourceEditor.addEventListener('toggle',() => {
    if (!sourceEditor.open) return;
    if (!editor) {
      editor = window.CodeMirror.fromTextArea(textarea,{mode:'xml',theme:'mybb',lineNumbers:true});
      editor.getInputField().setAttribute('aria-label',textarea.labels[0]?.textContent.trim() || 'SVG');
      textarea.required = false;
    }
    editor.refresh();
  });
}

for (const pending of document.querySelectorAll('[data-atf-svg-status]')) {
  let checks = 0;
  const refresh = async () => {
    try {
      const result = await afAtfRequest(pending.dataset.atfSvgStatus,{credentials:'same-origin',cache:'no-store'});
      afAtfRequire(result);
      if (result.data.finished) {
        const url = new URL(pending.dataset.atfSvgRefresh,location.href);
        if (result.data.resourceId) {
          url.searchParams.set('resource',String(result.data.resourceId));
          url.searchParams.delete('resource_new');
        }
        location.replace(url);
      } else if (++checks < 120) {
        setTimeout(refresh,3000);
      }
    } catch {
      // The visible refresh link remains available for manual review.
    }
  };
  setTimeout(refresh,3000);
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

for (const form of document.querySelectorAll('[data-atf-policy-editor]')) {
  const color = form.querySelector('[data-atf-policy-color]');
  const field = form.elements.accent;
  const comparison = form.querySelector('[data-atf-policy-comparison]');
  const button = form.querySelector('[data-atf-policy-compare]');
  const status = form.querySelector('[data-atf-policy-status]');
  const permissions = form.querySelector('[data-atf-policy-permissions]');
  const reset = form.elements.resetPolicy;
  let pending;
  const update = () => {
    if (permissions) permissions.hidden = form.elements.policyOverrideMode.value === 'inherit';
    form.querySelector('.atf-policy-controls').inert = reset.checked;
    field.disabled = reset.checked;
    if (form.elements.policy_effectBudget) form.elements.policy_effectBudget.disabled = reset.checked;
    if (form.elements.policyKind.value === 'forum') {
      form.querySelectorAll('.atf-policy-controls input[pattern],.atf-policy-controls input[type=number]').forEach(input => {
        input.disabled = reset.checked;
      });
    }
    if (/^#[0-9a-f]{6}$/i.test(field.value)) color.value = field.value;
    pending?.abort();
    comparison.hidden = true;
    comparison.querySelectorAll('iframe[srcdoc]').forEach(frame => frame.removeAttribute('srcdoc'));
  };
  const accent = value => {
    field.value = value;
    field.dispatchEvent(new Event('input',{bubbles:true}));
  };
  color.addEventListener('input',() => accent(color.value));
  form.querySelector('[data-atf-policy-clear]').addEventListener('click',() => accent(''));
  form.addEventListener('input',update);
  form.addEventListener('af:atf:draft-refresh',update);
  form.closest('details').addEventListener('toggle',() => {
    if (!form.closest('details').open) update();
  });
  button?.addEventListener('click',async () => {
    if (!reset.checked && !form.reportValidity()) return;
    pending?.abort();
    pending = new AbortController();
    const {signal} = pending;
    const data = new FormData(form);
    data.set('studio_action','preview.policy');
    const layout = form.querySelector('[data-atf-forum-preview-layout]')?.value;
    data.set('scenario',({full:'index-full',page:'forum-display'})[layout] ?? button.dataset.scenario);
    data.set('policyCompare','1');
    data.set('viewportWidth',layout && layout !== 'mobile' ? '834' : '390');
    data.set('personal','configured');
    status.value = '';
    form.setAttribute('aria-busy','true');
    try {
      const result = await afAtfRequest(form.action,{method:'POST',body:data,credentials:'same-origin',signal});
      if (signal.aborted) return;
      afAtfRequire(result,typeof result.data?.before === 'string' && typeof result.data?.document === 'string');
      const frames = comparison.querySelectorAll('iframe');
      frames[0].srcdoc = afAtfPreviewSource(result.data.before);
      frames[1].srcdoc = afAtfPreviewSource(result.data.document);
      comparison.hidden = false;
      afAtfTechDetails(status,null);
    } catch (error) {
      if (!signal.aborted) afAtfShowError(status,error,button.dataset.fallback);
    } finally {
      if (pending?.signal === signal) form.removeAttribute('aria-busy');
    }
  });
  const migrate = form.querySelector('[data-atf-forum-migrate]');
  migrate?.addEventListener('click',async () => {
    const data = new FormData(form);
    data.set('studio_action','forum.legacy');
    migrate.disabled = true;
    form.setAttribute('aria-busy','true');
    try {
      const result = await afAtfRequest(form.action,{method:'POST',body:data,credentials:'same-origin'});
      afAtfRequire(result,typeof result.data?.pending === 'boolean');
      status.value = result.data.pending ? migrate.dataset.pending : migrate.dataset.complete;
      if (!result.data.pending) location.reload();
    } catch (error) {
      afAtfShowError(status,error,migrate.dataset.error);
    } finally {
      migrate.disabled = false;
      form.removeAttribute('aria-busy');
    }
  });
  update();
}

for (const editor of document.querySelectorAll('[data-atf-animation-editor]')) {
  const form = editor.closest('form'), fields = form.elements;
  const cards = [...editor.querySelectorAll('[data-atf-animation-type]')];
  const devices = JSON.parse(form.dataset.atfAnimationStates || '{}');
  const library = JSON.parse(editor.dataset.atfAnimationAssets);
  const labels = JSON.parse(editor.dataset.atfAnimationMessages);
  const preview = editor.querySelector('[data-atf-animation-audition]');
  const status = editor.querySelector('[data-atf-animation-status]');
  const iframe = preview?.querySelector('iframe');
  const keys = ['effectType','trigger','state','easing','direction','policy_duration','policy_delay','policy_iterations','policy_intensity'];
  let request, timer, opened = false;

  const states = () => {
    const target = fields.policyTarget?.value || fields.effectComponent?.value;
    if (!devices[target]) return;
    const current = fields.state.value;
    fields.state.replaceChildren(...Object.entries(devices[target]).map(([key,label]) => new Option(label,key)));
    if (Object.hasOwn(devices[target],current)) fields.state.value = current;
  };
  const update = () => {
    const fixed = Boolean(library[fields.animationRevision?.value]);
    const locked = fixed || (fields.animationAssignment && fields.animationAssignment.value !== 'local');
    for (const field of cards) {
      field.setAttribute('aria-pressed',String(field.dataset.atfAnimationType === fields.effectType.value));
      field.disabled = locked;
    }
    if (!locked && fields.effectType.value === 'transition') fields.trigger.value = 'state';
    fields.state.closest('label').hidden = fields.trigger.value !== 'state';
    const min = fields.trigger.value === 'loop' || fields.effectType.value === 'twinkle' ? 800 : 200;
    fields.policy_duration.min = min;
    for (const key of keys) {
      fields[key].disabled = locked;
      if (fields[key].nextElementSibling instanceof HTMLOutputElement) fields[key].nextElementSibling.value = fields[key].value;
    }
    if (fields.animationRevision) fields.animationRevision.disabled = fields.animationAssignment?.value !== 'local';
    const copy = editor.querySelector('[data-atf-animation-copy]');
    if (copy) copy.disabled = !fixed || fields.animationAssignment?.value !== 'local';
  };
  const load = () => {
    const rule = library[fields.animationRevision?.value]?.rule;
    if (!rule) return;
    for (const key of keys) {
      const value = rule[key === 'effectType' ? 'type' : key.replace(/^policy_/,'')];
      if (key === 'state' && value && ![...fields.state.options].some(option => option.value === value)) {
        fields.state.add(new Option(value,value));
      }
      if (value !== undefined) fields[key].value = value;
    }
  };
  const audition = (play = true) => {
    if (!preview || !opened) return;
    request?.abort();
    clearTimeout(timer);
    timer = setTimeout(async () => {
      request = new AbortController();
      const {signal} = request;
      const data = new FormData();
      data.set('studio_action','animation.preview');
      data.set('my_post_key',fields.my_post_key.value);
      data.set('auditionMotion',fields.auditionMotion.value);
      for (const key of keys) data.set(key,fields[key].value);
      try {
        const result = await afAtfRequest(preview.dataset.atfAnimationAudition,
          {method:'POST',body:data,credentials:'same-origin',signal});
        if (signal.aborted) return;
        afAtfRequire(result,typeof result.data?.sample === 'string');
        iframe.srcdoc = afAtfPreviewSource(result.data.sample);
        iframe.hidden = false;
        status.value = '';
        afAtfTechDetails(status,null);
      } catch (error) {
        if (!signal.aborted) afAtfShowError(status,error,labels.unavailable);
      }
    },play ? 0 : 230);
  };
  for (const card of cards) card.addEventListener('click',() => {
    fields.effectType.value = card.dataset.atfAnimationType;
    fields.effectType.dispatchEvent(new Event('input',{bubbles:true}));
    opened = true;
    audition();
  });
  fields.animationRevision?.addEventListener('change',() => {load(); update(); audition(false);});
  fields.effectComponent?.addEventListener('change',() => {states(); load(); update(); audition(false);});
  editor.querySelector('[data-atf-animation-copy]')?.addEventListener('click',() => {
    fields.animationRevision.value = '0';
    fields.animationRevision.dispatchEvent(new Event('change',{bubbles:true}));
  });
  preview?.querySelector('button')?.addEventListener('click',() => {opened = true; audition();});
  form.addEventListener('input',() => {update(); audition(false);});
  form.addEventListener('af:atf:draft-refresh',() => {states(); load(); update();});
  editor.closest('details[data-atf-animation-rule]')?.addEventListener('toggle',event => {
    if (event.currentTarget.open || !iframe) return;
    clearTimeout(timer);
    request?.abort();
    iframe.removeAttribute('srcdoc');
    iframe.hidden = true;
    opened = false;
  });
  states();
  load();
  update();
}

for (const editor of document.querySelectorAll('[data-atf-material-editor]')) {
  const form = editor.closest('form'), fields = form.elements, raw = fields.materialFinish;
  const presets = JSON.parse(editor.dataset.atfMaterialPresets);
  const gradient = editor.querySelector('[data-atf-gradient]');
  const list = editor.querySelector('[data-atf-gradient-stops]');
  const template = editor.querySelector('[data-atf-stop-template]');
  const sample = editor.querySelector('[data-atf-material-sample]');
  const status = editor.querySelector('[data-atf-material-status]');
  const presetButtons = [...editor.querySelectorAll('[data-atf-finish-preset]')];
  const controls = [...editor.querySelectorAll('[data-atf-finish], [data-atf-finish-source]')];
  const defaults = {
    ...JSON.parse(JSON.stringify(presets.matte.finish)),
    colors:{}, stops:[{at:0,color:'#293545',source:'literal'},{at:100,color:'#101d2d',source:'literal'}],
  };
  let finish, request, timer;
  const renderStops = () => {
    list.replaceChildren();
    finish.stops.forEach(stop => {
      const row = template.content.cloneNode(true);
      row.querySelector('[data-atf-stop-position]').value = stop.at;
      row.querySelector('output').value = stop.at + '%';
      row.querySelector('[data-atf-stop-color]').value = stop.color;
      row.querySelector('[data-atf-stop-source]').value = stop.source;
      list.append(row);
    });
    list.querySelectorAll('[data-atf-stop-remove]').forEach(button => {button.disabled = finish.stops.length <= 2;});
    editor.querySelector('[data-atf-stop-add]').disabled = finish.stops.length >= 8;
  };
  const visibility = () => {
    gradient.hidden = !['linear','radial'].includes(finish.fill);
    for (const radial of editor.querySelectorAll('[data-atf-radial]')) radial.hidden = finish.fill !== 'radial';
  };
  const read = () => {
    finish = raw.value ? JSON.parse(raw.value) : structuredClone(defaults);
    for (const input of controls) {
      const key = input.dataset.atfFinish;
      input.value = key ? finish[key] : (finish.colors[input.dataset.atfFinishSource] || 'literal');
      if (input.nextElementSibling instanceof HTMLOutputElement) input.nextElementSibling.value = input.value;
    }
    visibility();
    renderStops();
  };
  const write = () => {
    raw.value = JSON.stringify(finish);
    raw.dispatchEvent(new Event('input',{bubbles:true}));
  };
  const change = () => {
    if (!sample) return;
    clearTimeout(timer);
    request?.abort();
    timer = setTimeout(async () => {
      request = new AbortController();
      const {signal} = request;
      const data = new FormData();
      data.set('studio_action','materials.preview');
      for (const key of ['my_post_key','source','revision','expectedVersion','mode','base','highlight','shadow','gloss',
        'roughness','depth','opacity','noise','gradient','textureScale','textureRepeat','textureRevision','materialRevision','materialFinish','materialSnapshot']) {
        if (fields[key]) data.set(key,fields[key].value);
      }
      try {
        const result = await afAtfRequest(sample.dataset.atfMaterialSample,{method:'POST',body:data,credentials:'same-origin',signal});
        if (signal.aborted) return;
        afAtfRequire(result,typeof result.data?.style === 'string' && !!result.data.tokens);
        sample.querySelector('[data-atf-material-paint]').style.cssText = result.data.style;
        for (const [property,value] of Object.entries(result.data.tokens)) sample.style.setProperty(property,value);
        status.value = '';
        afAtfTechDetails(status,null);
      } catch (error) {
        if (!signal.aborted) afAtfShowError(status,error,editor.dataset.atfMaterialError);
      }
    },160);
  };
  editor.addEventListener('input',event => {
    const input = event.target;
    if (input.matches('[data-atf-stop-position], [data-atf-stop-color], [data-atf-stop-source]')) {
      const stop = finish.stops[[...list.children].indexOf(input.closest('.atf-material-stop'))];
      if (input.matches('[data-atf-stop-position]')) {
        stop.at = input.valueAsNumber;
        input.closest('.atf-material-stop').querySelector('output').value = stop.at + '%';
      } else if (input.matches('[data-atf-stop-color]')) stop.color = input.value;
      else stop.source = input.value;
      write();
    } else if (input.dataset.atfFinish) {
      finish[input.dataset.atfFinish] = input.type === 'range' ? input.valueAsNumber : input.value;
      visibility();
      write();
    } else if (input.dataset.atfFinishSource) {
      finish.colors[input.dataset.atfFinishSource] = input.value;
      write();
    } else if (input.matches('[data-atf-material-backdrop]')) sample.dataset.background = input.value;
    else if (input.matches('[data-atf-material-shape]')) sample.dataset.shape = input.value;
  });
  editor.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (button?.matches('[data-atf-finish-preset]')) {
      const {finish:next,...values} = presets[button.dataset.atfFinishPreset];
      for (const [key,value] of Object.entries(values)) {
        if (!fields[key]) continue;
        fields[key].value = value;
        if (fields[key].nextElementSibling instanceof HTMLOutputElement) fields[key].nextElementSibling.value = value;
      }
      if (fields.materialRevision) fields.materialRevision.value = '0';
      raw.value = JSON.stringify(next);
      presetButtons.forEach(candidate => candidate.setAttribute('aria-pressed',String(candidate === button)));
      read();
      write();
    } else if (button?.matches('[data-atf-stop-add]') && finish.stops.length < 8) {
      finish.stops.push({at:50,color:fields.base.value,source:'literal'});
      renderStops();
      list.lastElementChild.querySelector('[data-atf-stop-position]').focus();
      write();
    } else if (button?.matches('[data-atf-stop-remove]') && finish.stops.length > 2) {
      finish.stops.splice([...list.children].indexOf(button.closest('.atf-material-stop')),1);
      renderStops();
      editor.querySelector('[data-atf-stop-add]').focus();
      write();
    }
  });
  form.addEventListener('input',() => {
    if (editor.getClientRects().length) change();
  });
  form.addEventListener('af:atf:draft-refresh',() => {
    read();
    if (editor.getClientRects().length) change();
  });
  raw.addEventListener('change',read);
  for (let parent = editor.closest('details'); parent; parent = parent.parentElement.closest('details')) {
    parent.addEventListener('toggle',() => {
      if (editor.getClientRects().length) change();
      else request?.abort();
    });
  }
  read();
  if (editor.getClientRects().length) change();
}
document.addEventListener('input',event => {
  if (event.target.matches('[data-atf-material]')) event.target.nextElementSibling.value = event.target.value;
});

for (const builder of document.querySelectorAll('[data-atf-frame-builder]')) {
  const form = builder.closest('form');
  const labels = JSON.parse(builder.closest('[data-atf-recipe-labels]').dataset.atfRecipeLabels);
  const registry = builder.closest('[data-atf-recipe-labels]').querySelector('[data-atf-builder-resources]').dataset;
  const families = JSON.parse(registry.atfBuilderResources);
  const savedFrames = JSON.parse(registry.atfSavedFrames);
  const scene = form.querySelector('[data-atf-frame-scene]');
  const svgImport = form.querySelector('[data-atf-import-svg]');
  const saved = form.elements.frameRevision;
  const frame = form.querySelector('[data-atf-recipe-sample]');
  const status = form.querySelector('[data-atf-recipe-status]');
  const width = form.querySelector('[data-atf-frame-width]');
  const raw = form.elements.pieces;
  let pieces, base, settings, columns, stage, selected = 0, rule = '', request, timer, active = false;
  const linked = new Map();
  const sides = ['top','right','bottom','left'];
  const nominal = () => [form.elements.width.valueAsNumber || 320,form.elements.height.valueAsNumber || 160];
  const kind = name => name.replaceAll('-','_');
  const partName = part => resources()[part]?.name || part.replaceAll('-',' ');
  const positionChoices = ['north_west','north_east','south_west','south_east','top','right','bottom','left',
    'center','middle_left','middle_right','floating','pendant','inner','outer'];
  const choiceLabels = (prefix, keys) => Object.fromEntries(keys.map(key => [key, labels[prefix + kind(String(key))] || key]));
  function modern() {
    if (settings.version === 2) return;
    const [w,h] = nominal();
    settings = {version:2,minSize:[Math.min(w,160),Math.min(h,64)],maxSize:[Math.max(w,1920),Math.max(h,2048)]};
  }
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
      modern();
      const size = nominal();
      if (info.decoration) {
        const decor = info.decoration;
        const [w,h] = atfDecorationSize(decor,info.viewBox);
        const fraction = {start:0,center:.5,end:1};
        piece.bounds = [size[0] * decor.x / 100 + decor.offsetX - w * fraction[decor.anchorX],
          size[1] * decor.y / 100 + decor.offsetY - h * fraction[decor.anchorY],w,h];
        piece.anchors = {};
        piece.rotate = decor.rotate;
        piece.mirror = decor.mirror;
        piece.scale = 1;
        piece.attach = [decor.anchorX,decor.anchorY];
        piece.layer = decor.layer;
        for (const side of ['top','right','bottom','left']) {
          const overflow = form.elements['overflow_' + side];
          const inset = form.elements['insets_' + side];
          overflow.value = Math.max(Number(overflow.value),decor.overflow);
          if (pieces.length <= 1) inset.value = Math.max(Number(inset.value),decor.safeInset);
        }
      }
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
    raw.value = JSON.stringify(base);
    form.elements.geometry.value = Object.keys(settings).length ? JSON.stringify(settings) : '';
    paintStage();
    raw.dispatchEvent(new Event('input',{bubbles:true}));
  }
  function movePiece(piece,x,y) {
    piece.bounds[0] = Math.round(x * 10) / 10;
    piece.bounds[1] = Math.round(y * 10) / 10;
    const peer = linked.get(piece);
    if (peer) {
      peer.bounds[0] = nominal()[0] - piece.bounds[0] - peer.bounds[2] * (peer.scale || 1);
      peer.bounds[1] = piece.bounds[1];
    }
  }

  function paintStage() {
    if (!stage) return;
    const [w,h] = nominal();
    stage.style.aspectRatio = w + ' / ' + h;
    let guide = stage.querySelector('i');
    if (!guide) {
      guide = make('i');
      guide.setAttribute('aria-hidden','true');
      stage.prepend(guide);
    }
    const safe = settings.responsive?.[rule]?.safeInsets || sides.map(side => Number(form.elements['insets_' + side].value));
    guide.style.inset = safe.map((value,i) => 100 * value / (i % 2 ? w : h) + '%').join(' ');
    const handles = [...stage.querySelectorAll('button')];
    while (handles.length > pieces.length) handles.pop().remove();
    pieces.forEach((piece,index) => {
      let handle = handles[index];
      if (!handle) {
        handle = button('',() => choose(index));
        handle.addEventListener('keydown',event => {
          const delta = {ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[event.key];
          if (!delta) return;
          event.preventDefault();
          const target = pieces[index];
          const step = event.shiftKey ? 10 : 1;
          movePiece(target,target.bounds[0]+delta[0]*step,target.bounds[1]+delta[1]*step);
          write();
          syncPosition(index);
        });
        handle.addEventListener('pointerdown',event => {
          if (event.button !== 0) return;
          const handleId = event.pointerId;
          handle.setPointerCapture(handleId);
          const start = [event.clientX,event.clientY];
          const target = pieces[index];
          const [x,y] = target.bounds;
          const rect = stage.getBoundingClientRect();
          const drag = next => {
            movePiece(target,x+(next.clientX-start[0])*w/rect.width,y+(next.clientY-start[1])*h/rect.height);
            paintStage();
            syncPosition(index);
          };
          const finish = () => {
            handle.removeEventListener('pointermove',drag);
            write();
            choose(index);
          };
          handle.addEventListener('pointermove',drag);
          handle.addEventListener('lostpointercapture',finish,{once:true});
        });
        stage.append(handle);
      }
      const key = [index,piece.part,piece.rotate,piece.mirror,piece.mode].join(':');
      if (key !== handle.dataset.artwork) {
        handle.dataset.artwork = key;
        handle.replaceChildren(make('span',String(index + 1)));
        const info = resources()[piece.part] || {};
        let artwork;
        if (info.thumbnail) {
          artwork = make('img');
          artwork.src = info.thumbnail;
          artwork.alt = '';
          artwork.draggable = false;
        } else if (info.symbol) {
          const ns = 'http://www.w3.org/2000/svg';
          artwork = document.createElementNS(ns,'svg');
          const use = document.createElementNS(ns,'use');
          artwork.setAttribute('aria-hidden','true');
          use.setAttribute('href','#' + info.symbol);
          use.setAttribute('width','100%');
          use.setAttribute('height','100%');
          artwork.append(use);
        }
        if (artwork) {
          const mx = ['x','both'].includes(piece.mirror) ? -1 : 1;
          const my = ['y','both'].includes(piece.mirror) ? -1 : 1;
          artwork.style.transform = 'rotate(' + (piece.rotate || 0) + 'deg) scale(' + mx + ',' + my + ')';
          if (piece.mode?.startsWith('stretch')) artwork.style.objectFit = 'fill';
          handle.prepend(artwork);
        }
      }
      handle.setAttribute('aria-label',labels.piece + ' ' + (index+1) + ' · ' + partName(piece.part));
      handle.setAttribute('aria-pressed',String(index === selected));
      handle.dataset.layer = piece.layer;
      const [x,y,pw,ph] = piece.bounds;
      const scale = piece.scale || 1;
      Object.assign(handle.style,{left:100*x/w+'%',top:100*y/h+'%',width:100*pw*scale/w+'%',height:100*ph*scale/h+'%'});
    });
  }

  function choose(index) {
    selected = index;
    for (const [i,panel] of [...columns.children].entries()) panel.open = i === index;
    paintStage();
  }

  function syncPosition(index) {
    const panel = columns.children[index];
    if (panel) for (const [axis,control] of [...panel.querySelectorAll('[data-atf-position]')].entries()) {
      control.value = pieces[index].bounds[axis];
    }
    const peer = linked.get(pieces[index]);
    if (peer) {
      const controls = columns.children[pieces.indexOf(peer)]?.querySelectorAll('[data-atf-position]');
      controls.forEach((control,axis) => {control.value = peer.bounds[axis];});
    }
  }

  function place(piece,location) {
    modern();
    const [w,h] = nominal();
    const [pw,ph] = piece.bounds.slice(2).map(value => value*(piece.scale || 1));
    const size = Number(builder.querySelector('[data-atf-frame-depth]').value) || 8;
    const startX = ['north_west','south_west','left','middle_left'].includes(location);
    const endX = ['north_east','south_east','right','middle_right'].includes(location);
    const startY = ['north_west','north_east','top','floating'].includes(location);
    const endY = ['south_west','south_east','bottom','pendant'].includes(location);
    const horizontal = ['top','bottom'].includes(location) && resources()[piece.part]?.kind === 'horizontal';
    const vertical = ['left','right'].includes(location) && resources()[piece.part]?.kind === 'vertical';
    let x = startX ? 0 : endX ? w-pw : (w-pw)/2;
    let y = startY ? 0 : endY ? h-ph : (h-ph)/2;
    piece.attach = [startX ? 'start' : endX ? 'end' : 'center',startY ? 'start' : endY ? 'end' : 'center'];
    piece.layer = location === 'center' ? 'rear' : positionChoices.indexOf(location) < 8 ? 'edge' : 'ornament';
    if (horizontal || vertical) {
      const axis = horizontal ? 0 : 1;
      const modes = resources()[piece.part].modes;
      piece.mode = modes.find(mode => mode.startsWith('stretch')) || modes.find(mode => mode.startsWith('repeat')) || 'fixed';
      piece.rotate = 0;
      piece.scale = 1;
      piece.attach[axis] = piece.mode === 'fixed' ? 'center' : 'fill';
      if (piece.mode !== 'fixed') {
        if (horizontal) {x = 0; y = startY ? 0 : h-size; piece.bounds.splice(2,2,w,size);}
        else {x = startX ? 0 : w-size; y = 0; piece.bounds.splice(2,2,size,h);}
      }
    }
    if (location === 'floating' || location === 'pendant') y += location === 'floating' ? -ph/2 : ph/2;
    if (location === 'floating' || location === 'pendant') {
      const overflow = form.elements['overflow_' + (location === 'floating' ? 'top' : 'bottom')];
      overflow.value = Math.max(Number(overflow.value),Math.ceil(ph/2));
    }
    if (location === 'inner' || location === 'outer') {
      piece.layer = 'rear';
      if (resources()[piece.part]?.modes.includes('fit')) {
        const gap = location === 'inner' ? size : -size;
        x = y = gap;
        piece.scale = 1;
        piece.rotate = 0;
        piece.mode = 'fit';
        piece.attach = ['fill','fill'];
        piece.anchors = {};
        piece.bounds.splice(2,2,w-2*gap,h-2*gap);
        if (gap < 0) for (const side of sides) {
          const limit = form.elements['overflow_' + side];
          limit.value = Math.max(Number(limit.value),size);
        }
      } else if (location === 'outer') {
        y = 0;
        piece.attach[1] = 'start';
      }
    }
    movePiece(piece,x,y);
    if (piece.layer !== 'rear' && location !== 'middle_left' && location !== 'middle_right') {
      const side = startY ? 'top' : endY ? 'bottom' : startX ? 'left' : 'right';
      const inset = form.elements['insets_' + side];
      const depth = horizontal || vertical ? size : (startY || endY ? ph : pw);
      inset.value = Math.max(Number(inset.value),Math.ceil(depth));
    }
    if (location === 'middle_left' || location === 'middle_right') {
      const inset = form.elements['insets_' + (startX ? 'left' : 'right')];
      inset.value = Math.max(Number(inset.value),Math.ceil(pw));
    }
  }

  function draw() {
    builder.replaceChildren(make('h3',labels.builder),make('p',labels.position_help));
    stage = make('div');
    stage.className = 'atf-frame-stage';
    builder.append(stage);
    const toolbar = make('div');
    toolbar.className = 'atf-frame-toolbar';
    builder.append(toolbar);
    const depth = field(toolbar,labels.thickness_global,8,() => {},null,1,64);
    depth.dataset.atfFrameDepth = '';
    const addPart = field(toolbar,labels.parts,Object.keys(resources())[0] || '',() => {},
      Object.fromEntries(Object.keys(resources()).map(part => [part,partName(part)])));
    toolbar.append(button(labels.add_piece,() => add(addPart.value)));
    const breakpoints = Object.fromEntries(Object.keys(settings.responsive || {}).map(width => [width,width + ' px']));
    function switchRule(value) {
      rule = String(value);
      if (rule) {
        modern();
        settings.responsive ||= {};
        settings.responsive[rule] ||= {pieces:structuredClone(base)};
        settings.responsive[rule].pieces ||= structuredClone(base);
      }
      pieces = rule ? settings.responsive[rule].pieces : base;
      selected = 0;
      write();
      draw();
    }
    field(toolbar,labels.narrow,rule,switchRule,{'':labels.base,...breakpoints,390:labels.rule_390,834:labels.rule_834});
    const newRule = field(toolbar,labels.custom_width,390,() => {},null,1,32768);
    newRule.step = '1';
    toolbar.append(button(labels.add_rule,() => {
      if (!newRule.reportValidity() || Object.keys(settings.responsive || {}).length >= 8) return;
      switchRule(newRule.value);
    }));
    if (rule) toolbar.append(button(labels.remove_rule,() => {
      delete settings.responsive[rule];
      if (!Object.keys(settings.responsive).length) delete settings.responsive;
      rule = '';
      pieces = base;
      write();
      draw();
    }));
    if (rule) {
      const selectedRule = settings.responsive[rule];
      const responsiveInsets = make('fieldset');
      responsiveInsets.append(make('legend',labels.rule_bounds));
      for (const [fieldName, key] of [['insets','safeInsets'],['overflow','overflow']]) {
        const values = selectedRule[key] || sides.map(side => Number(form.elements[fieldName + '_' + side].value));
        sides.forEach((side,index) => field(responsiveInsets,labels[fieldName] + ' · ' + labels[side],values[index],value => {
          values[index] = value;
          selectedRule[key] = values;
        },null,0,key === 'overflow' ? 256 : 32768));
      }
      builder.append(responsiveInsets);
    }
    columns = make('div');
    columns.className = 'atf-frame-builder';
    builder.append(columns);
    const version = settings.version || 1;
    pieces.forEach((piece,index) => {
      const panel = make('details');
      panel.dataset.partIndex = index;
      panel.append(make('summary',labels.piece + ' ' + (index + 1) + ' · ' + partName(piece.part)));
      columns.append(panel);
      const shapes = Object.fromEntries(Object.entries(resources()).map(([key,value]) => [key,value.name || partName(key)]));
      field(panel,labels.shape,piece.part,part => {
        updateResource(piece,part);
        draw();
        columns.children[index].open = true;
      },shapes);
      const modes = resources()[piece.part]?.modes || [piece.mode];
      field(panel,labels.material_mode,piece.mode,value => { piece.mode = value; },choiceLabels('mode_',modes));
      field(panel,labels.layer,piece.layer,value => { piece.layer = value; },choiceLabels('layer_',['rear','edge','ornament']));
      field(panel,labels.position,'',value => {
        if (!value) return;
        place(piece,value);
        draw();
        choose(index);
      },{'':'—',...choiceLabels('',positionChoices)});
      ['x','y','width','height'].forEach((key,i) => {
        const control = field(panel,labels[key],piece.bounds[i], value => {
          if (i < 2) {movePiece(piece,i === 0 ? value : piece.bounds[0],i === 1 ? value : piece.bounds[1]); syncPosition(index);}
          else piece.bounds[i] = value;
          const peer = linked.get(piece);
          if (peer && i > 1) {
            peer.bounds[i] = value;
            draw();
            columns.children[index].open = true;
          }
        },null,i > 1 ? 0.01 : -32768,32768);
        if (i < 2) control.dataset.atfPosition = '';
      });
      for (const [key, fallback] of [['thickness',1],['phase',0]]) {
        field(panel,labels[key],piece[key] ?? fallback,value => {
          piece[key] = value;
          if (key === 'thickness' && /^(stretch|repeat)-/.test(piece.mode)) {
            const rotated = [90,270].includes(piece.rotate);
            const cross = piece.mode.endsWith('-x') !== rotated ? 3 : 2;
            const size = value / (piece.scale || 1);
            if (piece.attach?.[cross-2] === 'end') piece.bounds[cross-2] += piece.bounds[cross] - size;
            piece.bounds[cross] = size;
            draw();
            choose(index);
          }
          const peer = linked.get(piece);
          if (peer && key === 'thickness') peer[key] = value;
        },null,key === 'phase' ? -32768 : 0.01,32768);
      }
      if (version === 2) {
        const coat = make('input');
        coat.type = 'checkbox';
        coat.checked = Boolean(piece.coat);
        const coating = make('label',labels.coat + ' ');
        coating.append(coat);
        panel.append(coating);
        coat.addEventListener('change',() => { piece.coat = coat.checked; write(); });
        field(panel,labels.rotation,piece.rotate ?? 0,value => { piece.rotate = Number(value); },choices([0,90,180,270]));
        field(panel,labels.mirror,piece.mirror ?? 'none',value => { piece.mirror = value; },choiceLabels('mirror_',['none','x','y','both']));
        field(panel,labels.scale,piece.scale ?? 1,value => { piece.scale = value; },null,0.05,16);
        for (let axis = 0; axis < 2; axis++) {
          field(panel,labels[axis ? 'anchor_y' : 'anchor_x'],piece.attach?.[axis] ?? 'start',value => {
            piece.attach ??= ['start','start'];
            piece.attach[axis] = value;
          },choiceLabels('anchor_',['start','center','end','fill']));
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
      panel.append(button(labels.copy,() => {
        if (pieces.length >= 128) return;
        const copy = structuredClone(piece);
        copy.anchors = {};
        pieces.splice(index+1,0,copy);
        write(); draw(); choose(index+1);
      }));
      panel.append(button(labels.flip,() => {
        modern();
        const [w] = nominal();
        piece.bounds[0] = w-piece.bounds[0]-piece.bounds[2]*(piece.scale || 1);
        piece.mirror = {none:'x',x:'none',y:'both',both:'y'}[piece.mirror || 'none'];
        piece.attach ??= ['start','start'];
        piece.attach[0] = {start:'end',end:'start',center:'center',fill:'fill'}[piece.attach[0]];
        write(); draw(); choose(index);
      }));
      for (const [label,step] of [[labels.up,-1],[labels.down,1]]) {
        panel.append(button(label,() => {
          const next = index+step;
          if (!pieces[next]) return;
          [pieces[index],pieces[next]] = [pieces[next],pieces[index]];
          write(); draw(); choose(next);
        }));
      }
      panel.append(button(labels.remove_piece,() => {
        linked.delete(linked.get(piece));
        linked.delete(piece);
        pieces.splice(index,1);
        write();
        draw();
      }));
    });
    function add(part) {
      const info = resources()[part];
      if (!info || pieces.length >= 128) return;
      if (!pieces.length) modern();
      const ratio = info.intrinsic[1] / info.intrinsic[0];
      const piece = {part,viewBox:info.viewBox,bounds:[0,0,24,24*ratio],mode:'fixed',layer:'rear'};
      if (info.resourceRevisionId) updateResource(piece,part);
      pieces.push(piece);
      write();
      draw();
      columns.lastElementChild.open = true;
    }
    paintStage();
    if (columns.children[selected]) columns.children[selected].open = true;
    const picked = 'library-' + form.dataset.atfPickedDecoration;
    if (resources()[picked]) builder.append(button(form.dataset.atfAddDecoration,() => add(picked)));
    if (version === 2) {
      for (const [key,label] of [['minSize',labels.minimum],['maxSize',labels.maximum]]) {
        const dimensions = settings[key] ?? [Number(form.elements.width.value),Number(form.elements.height.value)];
        for (let axis = 0; axis < 2; axis++) {
          field(builder,label + ' ' + labels[axis ? 'height' : 'width'],dimensions[axis],value => {
            dimensions[axis] = value;
            settings[key] = dimensions;
          },null,1,32768);
        }
      }
    }
  }
  function read() {
    try {
      const next = JSON.parse(raw.value);
      if (!Array.isArray(next) || next.some(piece => !Array.isArray(piece?.bounds))) throw Error();
      base = next;
      rule = '';
      selected = 0;
      settings = JSON.parse(form.elements.geometry.value || '{}');
      pieces = base;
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
      data.set('sampleScene',scene?.value || '');
      try {
        const result = await afAtfRequest(form.action,{method:'POST',body:data,credentials:'same-origin',signal});
        if (signal.aborted) return;
        afAtfRequire(result, typeof result.data?.sample === 'string' && typeof result.data.channel === 'string');
        frame.hidden = false;
        frame.style.width = width.value ? Number(width.value) + 'px' : '100%';
        frame.dataset.atfPreviewChannel = result.data.channel;
        try {
          frame.srcdoc = afAtfPreviewSource(result.data.sample);
        } catch {
          throw new AfAtfResponseError('iframe', result);
        }
        builder.querySelectorAll('[data-atf-overflow]').forEach(node => delete node.dataset.atfOverflow);
        status.value = result.data.issues?.length ? result.data.issues.join(' · ') : labels.ready;
        afAtfTechDetails(status, null);
      } catch (error) {
        if (signal.aborted) return;
        builder.querySelectorAll('[data-atf-overflow]').forEach(node => delete node.dataset.atfOverflow);
        afAtfShowError(status, error, labels.preview_invalid);
        const problem = error.result?.data?.frameOverflow;
        if (!Number.isInteger(problem?.index) || typeof problem.part !== 'string' || !problem.edges) return;
        const excess = sides.filter(side => Number.isFinite(problem.edges[side]))
          .map(side => labels[side] + ' ' + Math.ceil(problem.edges[side] * 100) / 100 + ' px');
        status.value += ' · ' + labels.piece + ' ' + (problem.index + 1) + ' · ' + partName(problem.part) + ' · ' + excess.join(', ');
        if (pieces[problem.index]?.part === problem.part) {
          const panel = columns?.children[problem.index];
          const handle = stage?.querySelectorAll('button')[problem.index];
          if (panel) panel.dataset.atfOverflow = '';
          if (handle) handle.dataset.atfOverflow = '';
        }
      }
    },350);
  }
  svgImport.addEventListener('change',() => {
    const part = svgImport.value;
    const info = resources()[part];
    if (!info) return;
    if (base.length && !window.confirm(labels.import_replace)) { svgImport.value = ''; return; }
    const [w,h] = nominal();
    rule = '';
    settings = {};
    modern();
    base = pieces = [{part,resourceRevisionId:info.resourceRevisionId,viewBox:info.viewBox,
      bounds:[0,0,w,h],attach:['fill','fill'],mode:'fit',layer:'rear'}];
    write(); draw(); choose(0);
  });
  saved.addEventListener('change',() => {
    if (!saved.value || saved.value === '0') {
      form.elements.frameLoaded.value = '0';
      return;
    }
    const resource = savedFrames[saved.value];
    if (!resource) return;
    const {composition,material,effect} = resource;
    const {passport} = composition;
    for (const [key,value] of Object.entries({...composition,...material,...effect})) {
      if (typeof value !== 'object' && !['recipe','resourceRevisionId'].includes(key) && form.elements[key]) form.elements[key].value = value;
    }
    form.elements.materialRevision.value = '0';
    form.elements.materialFinish.value = material.finish ? JSON.stringify(material.finish) : '';
    form.elements.materialFinish.dispatchEvent(new Event('change'));
    form.elements.recipeRevision.value = '0';
    form.elements.textureRevision.value = material.texture?.resourceRevisionId || '0';
    form.elements.accentRevision.value = material.color?.resourceRevisionId || '0';
    for (const [field,values] of [['insets',passport.safeInsets],['overflow',passport.overflow]]) {
      sides.forEach((side,i) => {form.elements[field+'_'+side].value = values[i];});
    }
    const {version,minSize,maxSize,responsive} = passport;
    form.elements.geometry.value = JSON.stringify({version,minSize,maxSize,responsive});
    form.elements.frameLoaded.value = '1';
    raw.value = JSON.stringify(passport.pieces);
    read(); write();
  });
  for (const choice of form.querySelectorAll('[data-atf-frame-viewport]')) choice.addEventListener('click',() => {
    width.value = choice.dataset.atfFrameViewport;
    active = true;
    schedule();
  });
  if (scene) scene.addEventListener('change',() => {active = true; schedule();});
  raw.addEventListener('change',read);
  form.elements.geometry.addEventListener('change',read);
  form.addEventListener('af:atf:draft-refresh',read);
  form.elements.family.addEventListener('change',draw);
  form.addEventListener('input',event => {
    if (['width','height'].includes(event.target.name) || event.target.name.startsWith('insets_')) paintStage();
  });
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
  let frame = document.querySelector('[data-atf-token-preview]');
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
        tokenLink.addEventListener('click',event => {
          event.preventDefault();
          field.closest('[data-atf-workspace]').dispatchEvent(new CustomEvent('af:atf:open-token',{detail:token}));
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
  let selection, requestedComponent;
  for (const control of workspace.querySelectorAll('[data-atf-select-forum]')) {
    control.addEventListener('click', () => {
      requestedComponent = control.dataset.atfSelectForum;
      button.setAttribute('aria-pressed','true');
      if (['index-grid','index-full'].includes(frame.dataset.atfPreviewScenario) && frame.dataset.atfPreviewChannel) send();
      else workspace.dispatchEvent(new Event('af:atf:preview-index'));
    });
  }
  workspace.addEventListener('af:atf:open-component',event => {
    requestedComponent = event.detail.id;
    button.setAttribute('aria-pressed','true');
    const existing = [...(tree?.querySelectorAll('[data-atf-tree-id]') ?? [])]
      .find(node => node.dataset.atfTreeId.split(':')[0] === requestedComponent);
    if (existing && frame.dataset.atfPreviewChannel) send();
    else workspace.dispatchEvent(new CustomEvent('af:atf:visual-candidate',{
      detail:{editor:event.detail.editor,select:true}
    }));
  });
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
    if (empty && (button.disabled || !selection)) empty.textContent = button.disabled ? empty.dataset.channel : empty.dataset.empty;
    const enabled = !button.disabled && button.getAttribute('aria-pressed') === 'true';
    afAtfSendPreview(frame,'inspect',enabled ? 'on' : 'off');
    if (!enabled) clearSelection();
  }
  button.addEventListener('click',() => {
    button.setAttribute('aria-pressed',String(button.getAttribute('aria-pressed') !== 'true'));
    send();
  });
  frame.addEventListener('load',() => { clearSelection(); send(); });
  workspace.addEventListener('af:atf:preview-mounted',event => {
    if (frame.dataset.atfPreviewScenario !== event.detail.dataset.atfPreviewScenario) {
      selection = null;
      clearSelection();
    }
    frame = event.detail;
    send();
  });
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
      if (requestedComponent) {
        const current = available.find(node => node.id === requestedComponent);
        requestedComponent = null;
        if (current) {
          afAtfSendPreview(frame,'inspect-select',keyFor(current) + ':restore');
          return;
        }
      }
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
    for (const [id,section] of entries) {
      const hidden = !node.editable || id !== node.id;
      if (section.hidden !== hidden) section.hidden = hidden;
    }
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
    if (!node.restore && workspace.querySelector('[data-atf-start-area]')?.dataset.atfCurrentArea === 'global') {
      workspace.querySelector('[data-atf-area-link][href="#atf-studio-playground"]')?.click();
    }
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

for (const editor of document.querySelectorAll('[data-atf-palette-editor]')) {
  const preview = editor.querySelector('[data-atf-palette-preview]');
  function update() {
    for (const row of editor.querySelectorAll('[data-atf-palette-color]')) {
      const color = row.querySelector('input[type=color]');
      const override = row.querySelector('input[type=checkbox]');
      const property = '--atf-' + override.value.replaceAll('.', '-');
      if (override.checked) preview.style.setProperty(property, color.value);
      else preview.style.removeProperty(property);
    }
  }
  editor.addEventListener('input', event => {
    const row = event.target.closest('[data-atf-palette-color]');
    if (row && event.target.matches('input[type=color]')) row.querySelector('input[type=checkbox]').checked = true;
    update();
  });
  update();
}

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
          if (!image) { target.hidden = true; return; }
          target.src = image;
          target.classList.remove('atf-thumbnail-pending');
        }).catch(error => {
          target.hidden = true;
          afAtfThumbnailError(target, error);
        });
    }
  });
  for (const thumbnail of document.querySelectorAll('[data-atf-thumbnail]')) {
    thumbnail.classList.add('atf-thumbnail-pending');
    thumbnail.hidden = false;
    thumbnails.observe(thumbnail);
  }
}

{
  let activePicker;
  document.addEventListener('click', event => {
    const option = event.target.closest('[data-atf-pick-revision]');
    if (option && window.parent !== window) {
      window.parent.postMessage({type:'atf-library-selection', revision:option.dataset.atfPickRevision}, location.origin);
      return;
    }
    const link = event.target.closest('a[data-atf-library-picker]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey) return;
    const select = link.closest('form')?.elements.namedItem(link.dataset.atfLibraryPicker);
    if (!(select instanceof HTMLSelectElement) || typeof HTMLDialogElement === 'undefined') return;
    event.preventDefault();
    const dialog = document.createElement('dialog');
    dialog.className = 'atf-library-picker';
    const frame = document.createElement('iframe');
    frame.title = link.textContent;
    frame.src = link.href;
    const close = document.createElement('button');
    close.type = 'button';
    close.textContent = link.dataset.atfPickerClose;
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
      activePicker = undefined;
      dialog.remove();
      link.focus();
    }, {once:true});
    dialog.append(close, frame);
    document.body.append(dialog);
    activePicker = {dialog, frame, select};
    dialog.showModal();
  });
  window.addEventListener('message', event => {
    const picker = activePicker;
    if (!picker || event.origin !== location.origin || event.source !== picker.frame.contentWindow
        || event.data?.type !== 'atf-library-selection' || typeof event.data.revision !== 'string') return;
    const {select, dialog} = picker;
    if (!Array.from(select.options).some(option => option.value === event.data.revision && !option.disabled)) return;
    select.value = event.data.revision;
    select.dispatchEvent(new Event('change', {bubbles:true}));
    dialog.close();
  });
}


document.addEventListener('change', event => {
  const select = event.target.closest('[data-atf-library-template]');
  if (!select) return;
  for (const fields of select.form.querySelectorAll('[data-atf-library-slots]')) {
    fields.hidden = fields.disabled = fields.dataset.atfLibrarySlots !== select.value;
  }
});

function atfDecorationSize(settings, box) {
  const rotated = Number(settings.rotate) % 180 !== 0;
  const ratio = rotated ? box[3] / box[2] : box[2] / box[3];
  const width = Math.min(Number(settings.width), Number(settings.height) * ratio);
  return [width, width / ratio];
}

for (const preview of document.querySelectorAll('[data-svg-preview]')) {
  const frame = preview.querySelector('[data-svg-frame]');
  const report = preview.querySelector('[data-svg-result]');
  const form = preview.closest('[data-atf-svg-studio]').querySelector('.atf-svg-settings');
  const box = JSON.parse(preview.dataset.svgBox);
  const initial = JSON.parse(preview.dataset.svgPlacement);
  const controls = Object.fromEntries(Array.from(preview.querySelectorAll('[data-svg-control]'), input =>
    [input.dataset.svgControl, input]));
  function update() {
    const doc = frame.contentDocument;
    const stage = doc?.querySelector('[data-svg-stage]');
    if (!stage) return;
    const settings = {...initial};
    if (form) for (const key of Object.keys(initial)) {
      const input = form.elements['decor_' + key];
      if (input?.checkValidity() && input.value !== '') settings[key] = input.value;
    }
    const targetWidth = Number(controls.viewport.value);
    frame.style.width = targetWidth + 'px';
    stage.style.width = targetWidth + 'px';
    const backdrop = controls.background.value;
    stage.dataset.bg = backdrop;
    stage.style.backgroundColor = {light:'#f3f4f6',dark:'#141923',custom:controls.custom.value}[backdrop] || '';
    let component;
    for (const sample of stage.querySelectorAll('[data-svg-state]')) {
      sample.hidden = controls.scene.value !== 'component' || sample.dataset.svgState !== controls.state.value;
      if (!sample.hidden) component = sample;
    }
    const stageBox = stage.getBoundingClientRect();
    const target = component?.getBoundingClientRect() || stageBox;
    const safe = stage.querySelector('[data-svg-safe]');
    const inset = Math.min(Number(settings.safeInset), target.width / 2, target.height / 2);
    const content = [target.left + inset,target.top + inset,target.right - inset,target.bottom - inset];
    Object.assign(safe.style,{
      left:(content[0] - stageBox.left) + 'px', top:(content[1] - stageBox.top) + 'px',
      width:(content[2] - content[0]) + 'px', height:(content[3] - content[1]) + 'px'
    });
    const art = stage.querySelector('[data-svg-art]');
    const svg = art.querySelector('svg');
    const [w,h] = atfDecorationSize(settings,box);
    const rotated = Number(settings.rotate) % 180 !== 0;
    const anchors = {start:0,center:.5,end:1};
    const a = anchors[settings.anchorX], b = anchors[settings.anchorY];
    const left = target.left - stageBox.left + target.width * Number(settings.x) / 100 + Number(settings.offsetX) - w * a;
    const top = target.top - stageBox.top + target.height * Number(settings.y) / 100 + Number(settings.offsetY) - h * b;
    Object.assign(art.style,{
      left:(left + (rotated ? (w-h)/2 : 0)) + 'px', top:(top + (rotated ? (h-w)/2 : 0)) + 'px',
      width:(rotated ? h : w) + 'px', height:(rotated ? w : h) + 'px',
      opacity:Number(settings.opacity) / 100, zIndex:{rear:0,edge:1,ornament:2}[settings.layer],
      transform:'rotate(' + settings.rotate + 'deg) scale(' + (['x','both'].includes(settings.mirror) ? -1 : 1)
        + ',' + (['y','both'].includes(settings.mirror) ? -1 : 1) + ')'
    });
    if (component) { component.style.position = 'relative'; component.style.zIndex = '1'; }
    art.toggleAttribute('data-solid', settings.material === 'solid');
    art.querySelector('i').style.backgroundColor = settings.color;
    try {
      const shape = svg.getBBox();
      const matrix = svg.getScreenCTM();
      if (!matrix || shape.width === 0 || shape.height === 0) {
        report.textContent = report.dataset.empty;
        return;
      }
      const vertices = [[shape.x,shape.y],[shape.x + shape.width,shape.y],
        [shape.x,shape.y + shape.height],[shape.x + shape.width,shape.y + shape.height]]
        .map(([x,y]) => new DOMPoint(x,y).matrixTransform(matrix));
      const x = vertices.map(p => p.x), y = vertices.map(p => p.y);
      const [l,t,r,bottom] = [Math.min(...x),Math.min(...y),Math.max(...x),Math.max(...y)];
      const bleed = Number(settings.overflow);
      const clipped = l < target.left-bleed || t < target.top-bleed || r > target.right+bleed || bottom > target.bottom+bleed;
      const overlap = !!component && l < content[2] && r > content[0] && t < content[3] && bottom > content[1];
      const numbers = [shape.x,shape.y,shape.width,shape.height].map(num => Number(num.toFixed(2)));
      const messages = [report.dataset.bounds + ' ' + numbers.join(' · '),
        report.dataset.fit + ' ' + w.toFixed(1) + ' × ' + h.toFixed(1) + ' px'];
      if (clipped) messages.push(report.dataset.clipped);
      if (shape.x < box[0] || shape.y < box[1] || shape.x + shape.width > box[0] + box[2]
          || shape.y + shape.height > box[1] + box[3]) messages.push(report.dataset.sourceClip);
      if (overlap) messages.push(report.dataset.overlap);
      messages.push(report.dataset.visual);
      report.textContent = messages.join(' · ');
      report.dataset.clippedResult = String(clipped);
      report.dataset.overlapResult = String(overlap);
    } catch (_) {
      report.textContent = report.dataset.empty;
    }
  }
  preview.addEventListener('input', update);
  form?.addEventListener('input', update);
  frame.addEventListener('load', update);
  update();
}

for (const composition of document.querySelectorAll('[data-atf-composition]')) {
  composition.form.elements.compositionDigest.value = composition.selectedOptions[0]?.dataset.digest || '';
}

document.addEventListener('change', async event => {
  const file = event.target.closest('[data-atf-script-file]');
  if (!file) return;
  const source = file.files[0];
  const textarea = file.closest('details').querySelector('textarea');
  if (source && source.size <= Number(textarea.maxLength)) {
    textarea.value = await source.text();
    textarea.dispatchEvent(new Event('af:atf:editor-refresh'));
    textarea.dispatchEvent(new Event('input', {bubbles:true}));
  } else if (source) {
    file.setCustomValidity(file.dataset.atfScriptFile);
    file.reportValidity();
    file.setCustomValidity('');
  }
  file.value = '';
});

for (const form of document.querySelectorAll('[data-atf-script-preview]')) {
  const viewport = form.querySelector('[data-atf-script-viewport]');
  const status = form.querySelector('[data-atf-script-status]');
  const output = form.querySelector('output');
  let pending;
  let timer, readyTimeout, frame, channel;
  const stop = () => {
    pending?.abort();
    clearTimeout(readyTimeout);
    frame = null;
    channel = null;
    clearTimeout(timer);
    viewport.replaceChildren();
    status.replaceChildren();
    output.value = '';
  };
  form.querySelector('[data-atf-script-stop]').addEventListener('click',stop);
  form.addEventListener('change',stop);
  window.addEventListener('message', event => {
    const data = event.data;
    if (!frame || !channel || event.source !== frame.contentWindow || event.origin !== 'null'
        || data?.version !== 1 || data.type !== 'atf:script-preview-ready'
        || data.channel !== channel || Object.keys(data).length !== 3) return;
    channel = null;
    clearTimeout(readyTimeout);
    output.value = output.dataset.atfScriptReady;
  });
  form.addEventListener('submit',async event => {
    event.preventDefault();
    stop();
    const controller = new AbortController();
    pending = controller;
    try {
      const data = new FormData(form);
      data.set('studio_action','script.preview');
      if (event.submitter?.name === 'scriptDemo') data.set('scriptDemo','1');
      const result = await afAtfRequest(form.action,{method:'POST',body:data,signal:controller.signal});
      afAtfRequire(result,typeof result.data?.document === 'string' && Array.isArray(result.data?.modules));
      if (controller.signal.aborted) return;
      for (const module of result.data.modules) {
        const row = document.createElement('li');
        row.textContent = [module.id,module.version,module.issue].filter(Boolean).join(' · ');
        status.append(row);
      }
      channel = result.data.channel;
      if (typeof channel !== 'string' || !/^[a-f0-9]{32}$/.test(channel)) throw new AfAtfResponseError('iframe');
      frame = document.createElement('iframe');
      frame.setAttribute('sandbox','allow-scripts');
      frame.title = event.submitter?.textContent || 'JavaScript Preview';
      frame.style.width = Number(form.elements.width.value) + 'px';
      frame.style.height = '480px';
      frame.srcdoc = afAtfPreviewSource(result.data.document);
      viewport.replaceChildren(frame);
      output.value = output.dataset.atfScriptStarting;
      readyTimeout = setTimeout(() => {
        stop();
        output.value = output.dataset.atfScriptError;
      },10000);
      timer = setTimeout(stop,120000);
    } catch (error) {
      if (!controller.signal.aborted) afAtfShowError(output,error,output.dataset.atfScriptError);
    }
  });
}
