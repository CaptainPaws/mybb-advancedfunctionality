'use strict';
(function () {
  if (window.atfPresentationPreferencesReady) return;
  const seed = document.currentScript?.hasAttribute('data-atf-preferences-uid') ? document.currentScript : document.querySelector('[data-atf-preferences-uid]');
  if (!seed) return;
  window.atfPresentationPreferencesReady = true;
  const guest = Number(seed.dataset.atfPreferencesUid) === 0;
  const storage = {forum_layout:'af-presentation-preferences:v1:forum_layout', postbit_sidebar_hidden:'af-presentation-preferences:v1:postbit_sidebar_hidden'};
  const initial = {forum_layout:seed.dataset.atfPreferencesLayout || 'full', postbit_sidebar_hidden:seed.dataset.atfPreferencesSidebar === 'hidden'};
  if (guest) {
    try {
      const layout = localStorage.getItem(storage.forum_layout), sidebar = localStorage.getItem(storage.postbit_sidebar_hidden);
      if (layout === 'full' || layout === 'grid') initial.forum_layout = layout;
      if (sidebar === '0' || sidebar === '1') initial.postbit_sidebar_hidden = sidebar === '1';
    } catch (_) { /* Defaults remain usable if storage cannot be read. */ }
  }
  const styleConfig = seed.dataset.atfForumStyleConfig ? JSON.parse(seed.dataset.atfForumStyleConfig) : null;
  storage.forum_style = 'af-presentation-preferences:v1:forum_style';

  function normalizeStyle(value) {
    return {
      accent: styleConfig.accents.includes(value?.accent) ? value.accent : '',
      background: value?.background !== 'default' && styleConfig.backgrounds.includes(value?.background) ? value.background : ''
    };
  }
  function applyStyle(style) {
    document.documentElement.dataset.atfStyleAccent = style.accent || styleConfig.defaults.accent;
    document.documentElement.dataset.atfStyleBackground = style.background || styleConfig.defaults.background;
    if (window.ATF?.visual) document.dispatchEvent(new CustomEvent('atf:preferences-applied'));
  }

  let initialStyle;
  if (styleConfig) {
    initialStyle = normalizeStyle(styleConfig.state);
    if (guest) {
      try {
        initialStyle = normalizeStyle(JSON.parse(localStorage.getItem(storage.forum_style)));
      } catch (_) { /* Defaults remain available if storage cannot be read. */ }
    }
    applyStyle(initialStyle);
  }

  const familyConfig = seed.dataset.atfFamilyConfig ? JSON.parse(seed.dataset.atfFamilyConfig) : null;
  if (familyConfig?.policy) document.documentElement.dataset.atfMotion = familyConfig.policy.motion;
  function writeFamilyCookie(value, key = 'atf_visual_family') {
      return setRawCookie(key, encodeURIComponent(value));
    }
  function setRawCookie(key, raw) {
      // The server must see the choice before rendering SVG and component markup.
      const {name, path, domain, secure} = familyConfig.cookie;
      const pair = name.replace(/atf_visual_family$/, key) + '=' + (raw ?? '');
      document.cookie = pair + '; Max-Age=' + (raw === null ? 0 : 31536000) + '; Path=' + (path || '/') + '; SameSite=Lax'
        + (domain ? '; Domain=' + domain : '') + (secure ? '; Secure' : '');
      return document.cookie.split(/;\s*/).includes(pair);
    }

  if (familyConfig) {
    storage.visual_family = 'af-presentation-preferences:v1:visual_family';
    const available = value => typeof value === 'string'
      && (value === '' || Object.prototype.hasOwnProperty.call(familyConfig.choices, value));

    // Stage a versioned copy only when explicitly enabled during cutover.
    if (guest && familyConfig.migratePreferences && !familyConfig.preview) {
      try {
        const key = 'af-presentation-preferences:v2';
        if (localStorage.getItem(key) === null) {
          const selected = familyConfig.hasCookie ? familyConfig.selected : localStorage.getItem(storage.visual_family);
          const family = selected || familyConfig.default;
          const legacyStyle = localStorage.getItem(storage.forum_style);
          if (typeof family === 'string' && /^[a-z][a-z0-9_-]{0,47}$/.test(family)
              && (legacyStyle === null || legacyStyle.length <= 1024)) {
            const value = JSON.parse(legacyStyle || '{}');
            const saved = {legacyStyle, palette:value?.accent, background:value?.background};
            const global = {...initial};
            const motion = familyConfig.policy?.motion;
            if (['full', 'moderate', 'minimal'].includes(motion)) global.motion = motion;
            if (typeof familyConfig.policy?.hidePersonal === 'boolean') global.hidePersonal = familyConfig.policy.hidePersonal;
            localStorage.setItem(key, JSON.stringify({schemaVersion:2, selected, global, families:{[family]:saved}}));
          }
        }
      } catch (_) { /* Keep all v1 keys and the server cookie. */ }
    }

    if (guest && familyConfig.cookie && !familyConfig.hasCookie) {
      try {
        const saved = localStorage.getItem(storage.visual_family);
        // Mirror a prior browser preference for the next navigation. Do not
        // switch only the attribute when this document was rendered differently.
        if (available(saved) && saved !== familyConfig.selected) writeFamilyCookie(saved);
      } catch (_) { /* The server-selected family remains usable. */ }
    }

    let saving = false;
    window.ATFVisualFamily = {
      get: () => ({
        active: familyConfig.active,
        selected: familyConfig.selected,
        default: familyConfig.default,
        choices: {...familyConfig.choices}
      }),
      async save(value, postKey) {
        if (!available(value)) throw new Error(familyConfig.unavailable);
        if (saving) return;
        saving = true;
        try {
          if (guest) {
            if (!familyConfig.cookie || !writeFamilyCookie(value)) throw new Error(familyConfig.failure);
            try { localStorage.setItem(storage.visual_family, value); } catch (_) { /* Cookie still works. */ }
          } else {
            const body = new URLSearchParams({preference_key:'visual_family', visual_family:value, my_post_key:postKey ?? ''});
            const response = await fetch(familyConfig.endpoint, {
              method:'POST', credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}, body
            });
            const result = await response.json();
            if (!response.ok || result.visual_family !== value) throw new Error(familyConfig.failure);
          }
          window.location.reload();
        } catch (_) {
          saving = false;
          throw new Error(familyConfig.failure);
        }
      }
    };
  }

  document.addEventListener('click', async event => {
    const button = event.target.closest('[data-atf-family-save], [data-atf-family-preview]');
    const form = button?.closest('[data-atf-family-controls]');
    if (!form || !familyConfig) return;
    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;
    form.setAttribute('aria-busy', 'true');
    const postKey = form.elements.my_post_key.value;
    const setPreview = async family => {
      const response = await fetch(form.action, {
        method: 'POST', credentials: 'same-origin',
        body: new URLSearchParams({family, my_post_key: postKey, ajax: '1'})
      });
      if (!response.ok) throw new Error(familyConfig.failure);
    };
    try {
      if (button.hasAttribute('data-atf-family-preview')) {
        await setPreview(button.dataset.atfFamilyPreview);
        window.location.reload();
      } else {
        if (familyConfig.preview) await setPreview('');
        await window.ATFVisualFamily.save(button.dataset.atfFamilySave, postKey);
      }
    } catch (_) {
      const status = form.querySelector('[role="status"]');
      if (status) status.textContent = familyConfig.failure;
      form.removeAttribute('aria-busy');
    }
  });

  function initializeStyleEditor() {
    const editors = Array.from(document.querySelectorAll('[data-atf-style-editor]'));
    if (!styleConfig || !editors.length) return;
    let saved = initialStyle, current = initialStyle, busy = false;
    const en = styleConfig.english;

    function render() {
      applyStyle(current);
      editors.forEach(form => {
        const selections = {accent: current.accent || styleConfig.defaults.accent, background: current.background || 'default'};
        form.querySelectorAll('input[type="radio"]').forEach(input => {
          input.checked = input.value === selections[input.name];
          input.disabled = busy;
        });
        form.querySelector('[data-atf-style-reset]').disabled = busy;
        form.setAttribute('aria-busy', String(busy));
      });
    }

    async function save(form, choices) {
      if (busy) return;
      current = normalizeStyle(choices);
      busy = !guest;
      render();
      const status = form.querySelector('[role="status"]');
      status.textContent = busy ? (en ? 'Saving…' : 'Сохранение…') : '';
      try {
        const value = JSON.stringify(current);
        if (guest) {
          localStorage.setItem(storage.forum_style, value);
          saved = current;
        } else {
          const body = new URLSearchParams({
            preference_key:'forum_style', forum_style:value, my_post_key:form.elements.my_post_key.value
          });
          const response = await fetch(form.action, {
            method:'POST', credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}, body
          });
          const result = await response.json();
          if (!response.ok || typeof result.forum_style?.accent !== 'string'
              || typeof result.forum_style?.background !== 'string') throw new Error('Style save failed');
          saved = normalizeStyle(result.forum_style);
        }
        status.textContent = en ? 'Saved' : 'Сохранено';
      } catch (_) {
        status.textContent = en ? 'Could not save the style. Your previous choices were restored.'
          : 'Не удалось сохранить оформление. Предыдущий выбор восстановлен.';
      } finally {
        current = saved;
        busy = false;
        render();
      }
    }

    render();
    editors.forEach(form => {
      form.addEventListener('change', event => {
        const key = event.target.name;
        if (key === 'accent' || key === 'background') save(form, {...current, [key]: event.target.value});
      });
      form.querySelector('[data-atf-style-reset]').addEventListener('click', () => save(form, {accent:'', background:''}));
      form.addEventListener('submit', event => event.preventDefault());
    });
  }

  document.documentElement.dataset.atfPostbitSidebar = initial.postbit_sidebar_hidden ? 'hidden' : 'visible';
  if (guest && document.documentElement.dataset.atfChoices) {
    try {
      const root = document.documentElement;
      const choices = JSON.parse(root.dataset.atfChoices);
      const local = JSON.parse(localStorage.getItem('af-presentation-preferences:v2'));
      const slug = root.dataset.atfBuildFamily;
      const savedFamily = local?.schemaVersion === 2 && local.families?.[slug];
      if (familyConfig?.migratePreferences && !familyConfig.preview && savedFamily && !Object.hasOwn(savedFamily, 'resources')
          && root.dataset.atfLegacyMap) {
        const map = JSON.parse(root.dataset.atfLegacyMap);
        const resources = {};
        let complete = true;
        for (const role of ['palette', 'background']) {
          const key = savedFamily[role];
          if (!key || key === 'default') continue;
          if (typeof key !== 'string' || !Object.hasOwn(map[role] || {}, key)) { complete = false; continue; }
          const uuid = map[role][key];
          if (Object.hasOwn(choices[role] || {}, uuid)) resources[role] = uuid;
          else complete = false;
        }
        savedFamily.resources = resources;
        // Keep the original fields and retry unresolved IDs on later visits.
        if (complete) localStorage.setItem('af-presentation-preferences:v2', JSON.stringify(local));
      }
      const requested = savedFamily?.resources;
      for (const role of ['palette', 'background', 'header']) {
        const revision = choices[role]?.[requested?.[role]];
        if (Number.isSafeInteger(revision) && revision > 0) root.setAttribute('data-atf-' + role, String(revision));
        else if (role === 'background' && revision === null) root.dataset.atfBackground = 'none';
      }
    } catch (_) { /* The server has already selected verified defaults. */ }
  }
  function appearancePanel(form) {
    if (form.dataset.bound) return;
    form.dataset.bound = '1';
    const model = JSON.parse(form.dataset.atfAppearance);
    const fields = form.elements, status = form.querySelector('[role=status]');
    const key = 'af-presentation-preferences:v2';
    const roles = ['palette', 'background', 'header'];
    let saved = model.saved, resetAll = false, resetCurrent = false, pending = false;
    const touched = new Set();
    if (guest) {
      try {
        const local = JSON.parse(localStorage.getItem(key));
        if (local?.schemaVersion === 2) {
          saved = {...local, ...saved, families:{...local.families, ...saved.families}};
        }
      } catch (_) { /* No account data is used in guest mode. */ }
    }
    function populate(select, choices, selected, allowDefault) {
      select.replaceChildren();
      if (allowDefault) select.add(new Option(model.labels.default, ''));
      for (const [id, label] of Object.entries(choices)) select.add(new Option(label, id));
      if (Object.hasOwn(choices, selected)) select.value = selected;
    }
    const root = document.documentElement;
    const keys = ['atfBuildFamily', 'atfPalette', 'atfBackground', 'atfHeader', 'atfMotion'];
    const initialAttrs = Object.fromEntries(keys.map(name => [name, root.dataset[name]]));
    const currentSheet = document.querySelector('link[data-atf-build]');
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    let draftSheet, previewSerial = 0;
    const ornaments = new Map();
    const familyNodes = new Map();
    let structuralRequest;
    function restoreStructure() {
      structuralRequest?.abort();
      for (const [original, replacement] of ornaments) {
        if (replacement.isConnected) replacement.replaceWith(original);
      }
      ornaments.clear();
      for (const [node, value] of familyNodes) node.dataset.atfVisualFamily = value;
      familyNodes.clear();
      document.querySelector('[data-atf-preview-sprite]')?.remove();
      document.dispatchEvent(new CustomEvent('atf:header-preview'));
    }
    async function previewStructure(slug, serial) {
      restoreStructure();
      const nodes = [...document.querySelectorAll('span[data-atf-frame-role]')];
      const endpoint = new URL(form.action);
      endpoint.searchParams.set('action', 'atf_appearance_structure');
      const body = new URLSearchParams({family:slug, header:fields.header.value, my_post_key:fields.my_post_key.value,
        afnRevision:document.querySelector('[data-afn-revision]')?.dataset.afnRevision ?? ''});
      for (const role of new Set(nodes.map(node => node.dataset.atfFrameRole))) body.append('roles[]', role);
      const controller = new AbortController();
      structuralRequest = controller;
      try {
        const response = await fetch(endpoint, {method:'POST', body, credentials:'same-origin', signal:controller.signal});
        if (!response.ok || serial !== previewSerial) return;
        const result = await response.json();
        if (serial !== previewSerial) return;
        const template = document.createElement('template');
        if (result.sprite && result.family !== initialAttrs.atfBuildFamily) {
          template.innerHTML = result.sprite;
          const sprite = template.content.firstElementChild;
          if (sprite && ![...sprite.querySelectorAll('[id]')].some(item => document.getElementById(item.id))) {
            sprite.setAttribute('data-atf-preview-sprite', '');
            document.body.prepend(sprite);
          }
        }
        for (const node of nodes) {
          if (!node.isConnected || !Object.hasOwn(result.frames, node.dataset.atfFrameRole)) continue;
          template.innerHTML = result.frames[node.dataset.atfFrameRole];
          const replacement = template.content.firstElementChild ?? document.createComment('atf-frame');
          ornaments.set(node, replacement);
          node.replaceWith(replacement);
        }
        for (const node of document.querySelectorAll('[data-atf-visual-family]')) {
          familyNodes.set(node, node.dataset.atfVisualFamily);
          node.dataset.atfVisualFamily = result.family;
        }
        document.dispatchEvent(new CustomEvent('atf:header-preview', {detail:result}));
        document.dispatchEvent(new CustomEvent('atf:preferences-applied'));
      } catch (_) { /* An interrupted preview leaves the original structure intact. */ }
    }
    function restorePage() {
      ++previewSerial;
      restoreStructure();
      draftSheet?.remove();
      draftSheet = undefined;
      for (const name of keys) {
        if (initialAttrs[name] === undefined) delete root.dataset[name];
        else root.dataset[name] = initialAttrs[name];
      }
      document.dispatchEvent(new CustomEvent('atf:preferences-applied'));
    }
    function preview() {
      const slug = fields.family.value;
      const choice = model.preview[slug];
      if (!choice) return;
      const serial = ++previewSerial;
      const resource = choice.resources.background?.[fields.background.value];
      for (const [selector, url] of [['[data-atf-family-preview]', choice.thumbnail], ['[data-atf-resource-preview]', resource?.image]]) {
        const image = form.querySelector(selector);
        image.hidden = !url;
        if (url) image.src = url;
        else image.removeAttribute('src');
      }
      const apply = () => {
        if (serial !== previewSerial) return;
        root.dataset.atfBuildFamily = slug;
        for (const role of roles) {
          const revision = choice.resources[role]?.[fields[role].value]?.id ?? choice.defaults[role];
          const attribute = 'data-atf-' + role;
          if (role === 'background' && (fields[role].value === 'none' || revision === null)) {
            root.setAttribute(attribute, 'none');
          } else if (Number.isSafeInteger(revision)) root.setAttribute(attribute, revision);
          else root.removeAttribute(attribute);
        }
        root.dataset.atfMotion = motion.matches ? 'minimal' : fields.motion.value;
        previewStructure(slug, serial);
        document.dispatchEvent(new CustomEvent('atf:preferences-applied'));
      };
      if (draftSheet?.integrity === choice.integrity && draftSheet.sheet) {
        apply();
        return;
      }
      draftSheet?.remove();
      draftSheet = undefined;
      if (currentSheet?.integrity === choice.integrity) {
        apply();
        return;
      }
      const link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = choice.css;
      link.integrity = choice.integrity;
      link.addEventListener('load', apply, {once:true});
      link.addEventListener('error', () => { if (serial === previewSerial) restorePage(); }, {once:true});
      draftSheet = link;
      document.head.append(link);
    }
    function load(clear) {
      const slug = fields.family.value;
      const resources = clear || resetAll ? {} : saved.families?.[slug]?.resources || {};
      touched.clear();
      let unavailable = false;
      for (const role of roles) {
        const choices = model.choices[slug]?.[role] || {};
        const selected = role === 'background' && resources[role] === null ? 'none' : resources[role];
        populate(fields[role], choices, selected, true);
        fields[role].closest('label').hidden = Object.keys(choices).length === 0;
        if (typeof resources[role] === 'string' && !Object.hasOwn(choices, resources[role])) unavailable = true;
      }
      const label = model.names[slug] || '';
      form.querySelector('[data-atf-current-family]').textContent = model.labels.selected.replace('{1}', label);
      const thumbnail = form.querySelector('[data-atf-family-preview]');
      const url = model.preview[slug]?.thumbnail;
      thumbnail.hidden = !url;
      if (url) thumbnail.src = url;
      else thumbnail.removeAttribute('src');
      status.textContent = unavailable ? model.labels.unavailable : '';
    }
    function restore() {
      resetAll = false;
      resetCurrent = false;
      const preferred = saved.selected || familyConfig?.selected;
      populate(fields.family, model.names, Object.hasOwn(model.names, preferred) ? preferred : model.default, false);
      fields.hidePersonal.checked = saved.global?.hidePersonal === true;
      fields.motion.value = ['minimal','moderate','full'].includes(saved.global?.motion) ? saved.global.motion : 'moderate';
      load(false);
    }
    fields.family.addEventListener('change', () => { resetCurrent = false; load(false); preview(); });
    for (const role of [...roles, 'motion']) fields[role].addEventListener('change', () => {
      touched.add(role);
      preview();
    });
    const cancelPreview = () => { restore(); restorePage(); };
    form.closest('dialog')?.addEventListener('close', cancelPreview);
    form.closest('[data-af-am-drawer-shell]')?.addEventListener('af-menu-drawer-close', cancelPreview);
    form.addEventListener('reset', event => { event.preventDefault(); restore(); restorePage(); });
    form.querySelectorAll('[data-clear]').forEach(button => button.addEventListener('click', () => {
      if (button.dataset.clear === 'all') {
        resetAll = true;
        fields.family.value = model.default;
        fields.motion.value = 'moderate';
        fields.hidePersonal.checked = false;
      }
      resetCurrent = true;
      load(true);
      preview();
      status.textContent = model.labels.reset_notice;
    }));
    form.addEventListener('submit', async event => {
      event.preventDefault();
      if (pending) return;
      pending = true;
      const slug = fields.family.value, data = new FormData(form);
      data.set('version', model.version);
      data.set('resetAll', resetAll ? '1' : '0');
      data.set('resetCurrent', resetCurrent ? '1' : '0');
      const remembered = saved.families?.[slug]?.resources || {};
      for (const role of roles) {
        if (!resetAll && !resetCurrent && !touched.has(role) && !fields[role].value && typeof remembered[role] === 'string') {
          data.set('keep_' + role, '1');
        }
      }
      form.querySelector('fieldset').disabled = true;
      try {
        const response = await fetch(form.action, {method:'POST', credentials:'same-origin', body:data, cache:'no-store'});
        if (!response.ok || !(await response.json()).saved) throw Error();
        if (guest) {
          const resources = {};
          for (const role of roles) {
            if (fields[role].value) resources[role] = fields[role].value;
            else if (data.has('keep_' + role)) resources[role] = remembered[role];
          }
          const families = resetAll ? {} : {...saved.families};
          families[slug] = resetCurrent ? {resources} : {...families[slug], resources};
          const next = {schemaVersion:2, selected:slug, families, global:{...saved.global, motion:fields.motion.value, hidePersonal:fields.hidePersonal.checked}};
          try { localStorage.setItem(key, JSON.stringify(next)); } catch (_) { /* Cookies already hold recent choices. */ }
        }
        location.reload();
      } catch (_) {
        pending = false;
        form.querySelector('fieldset').disabled = false;
        restorePage();
        status.textContent = model.labels.save_error;
      }
    });
    restore();
  }
  function initialize() {
    document.querySelectorAll('[data-atf-appearance]').forEach(appearancePanel);
    initializeStyleEditor();
    const forms = Array.from(document.querySelectorAll('[data-atf-layout-preferences]'));
    let saved = {...initial}, current = {...initial}, busy = false;
    function render() {
      document.body.classList.toggle('atf-forum-layout--grid', current.forum_layout === 'grid');
      document.body.classList.toggle('atf-forum-layout--full', current.forum_layout === 'full');
      const state = current.postbit_sidebar_hidden ? 'hidden' : 'visible';
      const changed = document.body.dataset.atfPostbitSidebar !== state;
      document.documentElement.dataset.atfPostbitSidebar = state;
      document.body.dataset.atfPostbitSidebar = state;
      forms.forEach(form => {
        form.querySelectorAll('[name="forum_layout"]').forEach(input => { input.checked = input.value === current.forum_layout; });
        const input = form.elements.postbit_sidebar_visible;
        if (input) input.checked = !current.postbit_sidebar_hidden;
        form.querySelectorAll('input[type="radio"], input[type="checkbox"]').forEach(input => { input.disabled = busy; });
        form.setAttribute('aria-busy', String(busy));
      });
      if (changed) document.dispatchEvent(new CustomEvent('af-element-effects-refresh'));
    }
    async function save(form, key, value) {
      if (busy) { render(); return; }
      current[key] = value; busy = !guest; render();
      const status = form.querySelector('[role="status"]');
      status.textContent = guest ? '' : 'Сохранение…';
      try {
        if (guest) {
          localStorage.setItem(storage[key], key === 'forum_layout' ? value : value ? '1' : '0');
          saved[key] = value;
        } else {
          const body = new URLSearchParams({preference_key:key, my_post_key:form.elements.my_post_key.value});
          body.set(key, key === 'forum_layout' ? value : value ? '1' : '0');
          const response = await fetch(form.action, {method:'POST', credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}, body});
          const result = await response.json();
          const valid = key === 'forum_layout' ? ['full','grid'].includes(result[key]) : typeof result[key] === 'boolean';
          if (!response.ok || !valid) throw new Error(result.error || 'Не удалось сохранить настройку.');
          saved[key] = result[key];
        }
        current[key] = saved[key]; busy = false; render(); status.textContent = 'Сохранено';
      } catch (error) {
        current[key] = saved[key]; busy = false; render();
        status.textContent = (guest ? 'Хранилище браузера недоступно.' : error.message || 'Не удалось сохранить настройку.') + ' Изменение отменено; повторите попытку.';
      }
    }
    render();
    forms.forEach(form => {
      form.addEventListener('change', event => {
        if (event.target.name === 'postbit_sidebar_visible') save(form, 'postbit_sidebar_hidden', !event.target.checked);
        else if (event.target.name === 'forum_layout' && ['full','grid'].includes(event.target.value)) save(form, 'forum_layout', event.target.value);
      });
      form.addEventListener('submit', event => event.preventDefault());
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once:true});
  else initialize();
}());

/* Shared native disclosure enhancement, used by posts and standalone profile signatures. */
(() => {
  window.afAtfInitializeSignatures = function () {
    if (window.afAtfSignatureReady) return;
    window.afAtfSignatureReady = true;
    function sync(details) {
      const summary = details.querySelector(':scope > .atf-post__signature-toggle');
      if (!summary) return;
      summary.setAttribute('aria-expanded', String(details.open));
      const content = details.querySelector(':scope > .atf-post__signature-content');
      if (!details.open && content?.contains(document.activeElement)) summary.focus();
    }
    // One delegated listener covers appended/replaced posts without observers.
    document.addEventListener('toggle', event => {
      if (event.target.matches?.('details[data-atf-signature]')) sync(event.target);
    }, true);
    const initialize = () => document.querySelectorAll('details[data-atf-signature]').forEach(sync);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once:true});
    else initialize();
  };
  window.afAtfInitializeSignatures();
})();

/* Explicitly called by lazy feature dialogs; no DOM observer or editor runtime. */
window.afAtfDecorateSurface = function (surface) {
  if (!surface || !document.body.classList.contains('atf-active')) return;
  surface.classList.add('atf-interactive-surface');
};
document.addEventListener('toggle', function (event) {
  if (!event.target.matches?.('details[data-atf-quick-settings]')) return;
  event.target.querySelector('summary').setAttribute('aria-expanded', String(event.target.open));
}, true);

/* Enhance only native, actually rendered moderator forms. Forum-jump-only
   panels retain their existing markup and presentation. */
(() => {
  function initializeModeration() {
    if (!document.body.classList.contains('atf-active')) return;
    document.querySelectorAll('.atf-thread__moderation').forEach(panel => {
      const forms = Array.from(panel.children).filter(node => node.tagName === 'FORM');
      if (!forms.some(form => form.id === 'inlinemoderation_options' || form.id === 'moderator_options')) return;
      panel.classList.add('atf-thread__moderation--managed');
      forms.forEach(form => {
        if (!form.matches('#inlinemoderation_options, #moderator_options') && !form.querySelector('select.forumjump')) return;
        form.querySelectorAll('input[type="submit"], button[type="submit"]').forEach(control => {
          control.classList.add('atf-button', 'atf-thread-mod-submit');
        });
        if (form.querySelector('.atf-thread-mod-actions')) return;
        const actions = document.createElement('div');
        actions.className = 'atf-thread-mod-actions';
        form.querySelectorAll('input[type="submit"], button[type="submit"], input[type="button"][onclick*="inlineModeration.clearChecked"]').forEach(control => {
          if (control.matches('input[type="button"]')) {
            control.title = 'Снять выделение сообщений';
            control.setAttribute('aria-label', control.title);
            const reset = document.createElement('span');
            reset.className = 'atf-thread-mod-clear';
            reset.appendChild(control);
            reset.insertAdjacentHTML('beforeend', '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4v6h6M4 10a8 8 0 1 1 1 8"/></svg>');
            actions.prepend(reset);
          } else actions.appendChild(control);
        });
        if (actions.children.length) form.appendChild(actions);
        // Native inline moderation separates its inputs with &nbsp;. Without
        // controls these whitespace nodes would become anonymous grid items.
        Array.from(form.childNodes).forEach(node => {
          if (node.nodeType === Node.TEXT_NODE && !node.textContent.trim()) node.remove();
        });
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeModeration, {once:true});
  else initializeModeration();
})();

/* Share viewport placement between the page jump and index subforum popovers. */
(() => {
  let active = null;
  const owners = new WeakMap();
  function close(popup, restoreFocus) {
    if (popup.hidePopover && popup.matches(':popover-open')) popup.hidePopover();
    popup.style.display = 'none';
    const owner = owners.get(popup);
    if (owner) { owner.setAttribute('aria-expanded', 'false'); if (restoreFocus) owner.focus(); }
    if (active === popup) active = null;
  }
  let subforums = null;
  function place(popup, owner) {
    const rect = owner.getBoundingClientRect(), view = window.visualViewport;
    const left = view?.offsetLeft || 0, top = view?.offsetTop || 0;
    const width = view?.width || document.documentElement.clientWidth, height = view?.height || innerHeight;
    if (popup.classList.contains('atf-subforums-popover')) {
      popup.style.setProperty('--atf-popover-view-width', Math.max(0, width - 16) + 'px');
      popup.style.setProperty('--atf-popover-view-height', Math.max(0, height - 16) + 'px');
    }
    popup.style.position = 'fixed';
    popup.style.left = Math.max(left + 8, Math.min(rect.left, left + width - popup.offsetWidth - 8)) + 'px';
    const y = rect.bottom + popup.offsetHeight + 6 > top + height ? rect.top - popup.offsetHeight - 6 : rect.bottom + 6;
    popup.style.top = Math.max(top + 8, Math.min(y, top + height - popup.offsetHeight - 8)) + 'px';
  }
  function position() {
    if (active) {
      const owner = owners.get(active);
      if (owner?.isConnected) place(active, owner);
      else close(active, false);
    }
    if (subforums) {
      const {popup, owner} = subforums;
      if (owner.getClientRects().length) place(popup, owner);
      else popup.hidePopover();
    }
  }
  function initializeSubforums() {
    document.querySelectorAll('.atf-subforums-chip[popovertarget]').forEach(owner => {
      const popup = document.getElementById(owner.getAttribute('popovertarget'));
      if (!popup?.showPopover) return;
      owner.setAttribute('aria-expanded', 'false');
      popup.addEventListener('toggle', event => {
        const open = event.newState === 'open';
        owner.setAttribute('aria-expanded', String(open));
        if (open) {
          if (active) close(active, false);
          subforums = {popup, owner};
          place(popup, owner);
        } else if (subforums?.popup === popup) {
          subforums = null;
        }
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeSubforums, {once:true});
  else initializeSubforums();
  document.addEventListener('click', event => {
    const owner = event.target.closest('.go_page');
    if (!owner || !document.body.classList.contains('atf-active')) return;
    const popup = document.getElementById(owner.id + '_popup');
    if (!popup?.classList.contains('drop_go_page')) return;
    // The native jQuery handler has already decided whether to open or close.
    if (popup.style.display === 'none') { close(popup, false); return; }
    if (active && active !== popup) close(active, false);
    if (subforums?.popup.matches(':popover-open')) subforums.popup.hidePopover();
    if (!owners.has(popup)) {
      owners.set(popup, owner);
      const button = document.createElement('button');
      button.type = 'button'; button.className = 'atf-page-jump-close';
      button.textContent = '×'; button.setAttribute('aria-label', document.querySelector('[data-atf-close-label]')?.dataset.atfCloseLabel || 'Закрыть');
      button.addEventListener('click', () => close(popup, true));
      popup.appendChild(button);
      new MutationObserver(() => {
        if (popup.style.display === 'none' && active === popup) close(popup, false);
      }).observe(popup, {attributes:true, attributeFilter:['style']});
    }
    active = popup;
    owner.setAttribute('aria-expanded', 'true'); owner.setAttribute('aria-controls', popup.id);
    if (popup.showPopover) { popup.setAttribute('popover', 'manual'); if (!popup.matches(':popover-open')) popup.showPopover(); }
    position();
    popup.querySelector('input[name="page"]')?.focus();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && active) { event.preventDefault(); close(active, true); }
  });
  window.addEventListener('resize', position);
  window.addEventListener('scroll', position, true);
  window.visualViewport?.addEventListener('resize', position);
  window.visualViewport?.addEventListener('scroll', position);
})();

/* Native parser/AJAX owners render content. ATF adds decoration and refreshes only scores. */
(() => {
  const handledResults = new WeakSet();
  function refreshReputation(result) {
    if (handledResults.has(result)) return;
    handledResults.add(result);
    const modal = result.closest('.modal');
    modal?.classList.add('atf-reputation-dialog');
    window.afAtfDecorateSurface?.(result);
    let identity = null;
    for (let node = result.parentElement; node && !identity; node = node.parentElement) {
      identity = Array.from(node.classList).map(name => /^modal_(\d+)_(\d+)$/.exec(name)).find(Boolean);
    }
    if (!identity || !/^\d+$/.test(identity[2]) || !document.getElementById('post_' + identity[2])) return;
    const pid = identity[2], url = new URL(location.href);
    if (!/\/showthread\.php$/.test(url.pathname)) return;
    url.searchParams.set('pid', pid); url.searchParams.delete('page'); url.hash = '';
    fetch(url.href, {credentials:'same-origin', cache:'no-store'}).then(response => {
      if (!response.ok) throw new Error('Reputation refresh failed');
      return response.text();
    }).then(html => {
      const fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('post_' + pid);
      const current = document.getElementById('post_' + pid);
      const replacement = fresh?.querySelector('.atf-post-reputation');
      const widget = current?.querySelector('.atf-post-reputation');
      if (!replacement || !widget) throw new Error('Reputation widget unavailable');
      widget.replaceWith(document.importNode(replacement, true));
    }).catch(() => { result.dataset.atfRefreshFailed = '1'; });
  }
  function enhance(root) {
    if (!document.body.classList.contains('atf-active') || root.nodeType !== 1) return;
    if (root.matches('[data-atf-reputation-result]')) refreshReputation(root);
    root.querySelectorAll('[data-atf-reputation-result]').forEach(refreshReputation);
  }
  function ready() {
    enhance(document.body);
    new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(enhance)))
      .observe(document.body, {childList:true, subtree:true});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready, {once:true}); else ready();
})();

/* Keep MyBB's collapse handler and cookie; supply keyboard and expanded state. */
(() => {
  function initializeIndex() {
    const index = document.getElementById('atf-index');
    if (!index) return;

    index.querySelectorAll('.atf-forum-category__collapse .expander').forEach(expander => {
      const sync = () => {
        expander.setAttribute('aria-expanded', String(!expander.src.endsWith('collapse_collapsed.png')));
        expander.setAttribute('aria-label', expander.alt);
      };
      expander.tabIndex = 0;
      expander.setAttribute('role', 'button');
      expander.setAttribute('aria-controls', expander.id.replace(/_img$/, '_e'));
      expander.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          expander.click();
        }
      });
      expander.addEventListener('click', () => queueMicrotask(sync));
      sync();
    });

  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeIndex, {once:true});
  else initializeIndex();
})();
