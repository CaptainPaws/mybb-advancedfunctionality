(function () {
  'use strict';

  if (window.__afAdvancedEditorLoaded) return;
  window.__afAdvancedEditorLoaded = true;

  var P = window.afAePayload || window.afAdvancedEditorPayload || {};
  var CFG = (P && P.cfg) ? P.cfg : {};
  var TOOLBAR_BUILD_CACHE = null;
  var AVAILABLE_MAP_CACHE = null;
  var CUSTOM_DEF_MAP_CACHE = null;
  var HELP_MODAL_ID = 'af-ae-format-help-modal';
  var EDITOR_MODE_STORAGE_KEY = 'af_ae_editor_mode';


  function getFormatHelpConfig() {
    var fh = (P && P.formatHelp && typeof P.formatHelp === 'object') ? P.formatHelp : null;
    if (!fh) return { enabled: false, title: '', content: '', position: 'right' };

    var enabled = Number(fh.enabled) === 1 || fh.enabled === true;
    var title = asText(fh.title).trim();
    var content = asText(fh.content).trim();
    var position = asText(fh.position).toLowerCase().trim();
    if (position !== 'left' && position !== 'right') position = 'right';

    return {
      enabled: !!(enabled && content),
      title: title || 'Подсказка по форматированию',
      content: content,
      position: position
    };
  }

  if (window.MyBB && MyBB.settings && (
    Number(MyBB.settings.clickable_mycode_editor) === 1 ||
    Number(MyBB.settings.clickableeditor) === 1
  )) {
    try { console.warn('Clickable MyCode Editor disabled due to Advanced Editor'); } catch (e) {}
  }

  function asText(x) { return String(x == null ? '' : x); }

  function log() {
    if (!window.__afAeDebug && !window.AE_DEBUG) return;
    try { console.log.apply(console, arguments); } catch (e) {}
  }

  function hasJq() { return !!(window.jQuery && window.jQuery.fn); }
  function hasSceditor() { return hasJq() && typeof window.jQuery.fn.sceditor === 'function'; }
  function isEditPostPage() {
    try {
      var p = String((window.location && window.location.pathname) || '').toLowerCase();
      if (p.indexOf('editpost.php') !== -1) return true;
      var h = String((window.location && window.location.href) || '').toLowerCase();
      return h.indexOf('editpost.php') !== -1;
    } catch (e) {}
    return false;
  }

  function editpostDebugEnabled() {
    return isEditPostPage() && window.__afAeEditpostDebug !== false;
  }

  function debugEditpost() {
    if (!editpostDebugEnabled()) return;
    try { console.log.apply(console, arguments); } catch (e) {}
  }

  function isHidden(el) {
    if (!el || el.nodeType !== 1) return true;
    if (el.disabled) return true;
    if (el.type === 'hidden') return true;
    if (el.offsetParent === null && el.getClientRects().length === 0) return true;
    return false;
  }

  function isShowthreadPage() {
    try {
      var path = String((window.location && window.location.pathname) || '').toLowerCase();
      return /(?:^|\/)showthread\.php$/.test(path);
    } catch (e) {}
    return false;
  }

  // MyBB's jEditable Quick Edit inserts a textarea into #pid_PID and only
  // assigns quickedit_PID after it has triggered the edit event. Do not depend
  // on ATF-only intermediate wrappers: the pid host and owning form are the
  // stable native MyBB contract.
  function isQuickEditTextarea(ta) {
    if (!ta || ta.nodeType !== 1 || ta.tagName !== 'TEXTAREA') return false;
    if (!isShowthreadPage()) return false;
    if ((ta.getAttribute('name') || '') !== 'value') return false;

    var match = String(ta.id || '').match(/^quickedit_(\d+)$/);
    if (!match || !ta.closest) return false;

    var form = ta.form || ta.closest('form');
    var post = ta.closest('.post');
    var host = ta.closest('#pid_' + match[1]);

    return !!(form && post && host && host.contains(form) && post.contains(host));
  }

  function isEligibleTextarea(ta) {
    if (!ta || ta.nodeType !== 1 || ta.tagName !== 'TEXTAREA') return false;

    if (ta.closest('.sceditor-container')) return false;
    var cls = ta.className || '';
    if (/\bsceditor-source\b/i.test(cls)) return false;

    if (ta.getAttribute('data-af-ae-skip') === '1') return false;

    if (isQuickEditTextarea(ta)) return true;

    var name = (ta.getAttribute('name') || '').toLowerCase();
    if (name === 'subject') return false;

    return true;
  }

  function normalizeLayout(x) {
    if (!x || typeof x !== 'object' || !Array.isArray(x.sections)) {
      return {
        v: 1,
        sections: [
          {
            id: 'main',
            type: 'group',
            title: 'Основное',
            items: [
              'bold', 'italic', 'underline', 'strike', 'subscript', 'superscript',
              '|',
              'font', 'size', 'color', 'removeformat',
              '|',
              'undo', 'redo', 'pastetext', 'horizontalrule',
              '|',
              'left', 'center', 'right', 'justify',
              '|',
              'bulletlist', 'orderedlist',
              '|',
              'quote', 'code',
              '|',
              'link', 'unlink', 'email', 'image', 'youtube', 'emoticon', 'af_stikers',
              '|',
              // ВАЖНО: больше НЕ добавляем af_togglemode по умолчанию
              'maximize'
            ]
          },
          { id: 'addons', type: 'group', title: 'Доп. кнопки', items: [] }
        ]
      };
    }
    if (!x.v) x.v = 1;
    if (!Array.isArray(x.sections)) x.sections = [];
    return x;
  }


  function buildAvailableMap() {
    if (AVAILABLE_MAP_CACHE) return AVAILABLE_MAP_CACHE;
    var map = Object.create(null);
    var list = Array.isArray(P.available) ? P.available : [];
    list.forEach(function (b) {
      if (!b || !b.cmd) return;
      map[String(b.cmd)] = b;
    });
    AVAILABLE_MAP_CACHE = map;
    return AVAILABLE_MAP_CACHE;
  }

  function buildCustomDefMap() {
    if (CUSTOM_DEF_MAP_CACHE) return CUSTOM_DEF_MAP_CACHE;
    var map = Object.create(null);
    var list = Array.isArray(P.customDefs) ? P.customDefs : [];
    list.forEach(function (b) {
      if (!b || !b.cmd) return;
      map[String(b.cmd)] = b;
    });
    CUSTOM_DEF_MAP_CACHE = map;
    return CUSTOM_DEF_MAP_CACHE;
  }

  function getToolbarBundle() {
    if (TOOLBAR_BUILD_CACHE) return TOOLBAR_BUILD_CACHE;

    var layout = sanitizeLayout(P.layout || null);
    var availableMap = buildAvailableMap();
    var out = buildToolbarFromLayout(layout);

    TOOLBAR_BUILD_CACHE = {
      layout: layout,
      availableMap: availableMap,
      out: out
    };
    log('AE toolbar built', { toolbar: out.toolbar });
    return TOOLBAR_BUILD_CACHE;
  }

  function afAeParseBbTagFromOpenClose(openTag, closeTag) {
    openTag = asText(openTag).trim();
    closeTag = asText(closeTag).trim();

    // ждём формат вида: [tag] или [tag=...]
    var m = openTag.match(/^\[([a-z0-9_]+)(?:=([^\]]*))?\]/i);
    if (!m) return null;

    var tag = String(m[1] || '').toLowerCase();
    var defAttr = (typeof m[2] !== 'undefined') ? String(m[2] || '') : '';

    var hasClose = false;
    if (closeTag) {
      var mc = closeTag.match(/^\[\/([a-z0-9_]+)\]/i);
      if (mc && String(mc[1] || '').toLowerCase() === tag) hasClose = true;
    } else {
      // self-closing типа [hr]
      hasClose = false;
    }

    return {
      tag: tag,
      defaultAttr: defAttr,
      openRaw: openTag,
      closeRaw: closeTag,
      hasClose: hasClose
    };
  }

  function afAeEscAttr(s) {
    s = asText(s);
    return s
      .replace(/&/g, '&amp;')
      .replace(/"/g, '&quot;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
  }

  function afAeMakePlaceholderOpenClose(tagInfo, attrsOrDefault) {
    var tag = tagInfo.tag;
    var attr = (attrsOrDefault != null) ? String(attrsOrDefault) : String(tagInfo.defaultAttr || '');
    var dataAttr = attr ? (' data-af-bb-attr="' + afAeEscAttr(attr) + '"') : '';
    // inline placeholder по умолчанию
    var open = '<span class="af-ae-bb af-ae-bb-' + afAeEscAttr(tag) + '" data-af-bb="' + afAeEscAttr(tag) + '"' + dataAttr + '>';
    var close = '</span>';
    return { open: open, close: close };
  }

  // Универсальная проверка режима
  function afAeIsSourceMode(ed) {
    try {
      if (!ed) return false;
      if (typeof ed.sourceMode === 'function') return !!ed.sourceMode();
      if (typeof ed.isSourceMode === 'function') return !!ed.isSourceMode();
    } catch (e) {}
    return false;
  }

  function afAeGetSourceTextarea(ed) {
    try {
      // Некоторые сборки SCEditor держат ссылку так
      if (ed && ed.sourceEditor && ed.sourceEditor.nodeType === 1) return ed.sourceEditor;
    } catch (e0) {}

    try {
      // Пробуем найти textarea внутри контейнера
      var cont = null;
      try { cont = (ed && typeof ed.getContainer === 'function') ? ed.getContainer() : null; } catch (e1) { cont = null; }
      if (!cont && ed && ed.container && ed.container.nodeType === 1) cont = ed.container;
      if (cont && cont.querySelector) {
        var ta = cont.querySelector('textarea.sceditor-textarea');
        if (ta) return ta;
        // fallback: первый textarea в контейнере
        ta = cont.querySelector('textarea');
        if (ta) return ta;
      }
    } catch (e2) {}

    return null;
  }

  function afAeInsertIntoTextareaAtCursor(ta, text) {
    try {
      if (!ta) return false;
      text = String(text == null ? '' : text);

      // Фокус обязателен, иначе selectionStart/End может быть 0/0 или не обновиться
      try { ta.focus(); } catch (e0) {}

      var start = 0, end = 0;
      try {
        start = (typeof ta.selectionStart === 'number') ? ta.selectionStart : ta.value.length;
        end = (typeof ta.selectionEnd === 'number') ? ta.selectionEnd : start;
      } catch (e1) {
        start = ta.value.length;
        end = start;
      }

      var v = String(ta.value || '');
      ta.value = v.slice(0, start) + text + v.slice(end);

      var pos = start + text.length;
      try { ta.selectionStart = ta.selectionEnd = pos; } catch (e2) {}

      // триггерим input, чтобы SCEditor/валидаторы увидели изменение
      try { ta.dispatchEvent(new Event('input', { bubbles: true })); } catch (e3) {}
      return true;
    } catch (e) {}
    return false;
  }

  function afAeInsertOpenClose(ed, open, close) {
    open = String(open == null ? '' : open);
    close = String(close == null ? '' : close);

    // SOURCE MODE — вставляем прямо в source-textarea
    try {
      if (afAeIsSourceMode(ed)) {
        var src = afAeGetSourceTextarea(ed);
        if (src) {
          return afAeInsertIntoTextareaAtCursor(src, open + close);
        }
      }
    } catch (e0) {}

    // WYSIWYG/общий случай — BBCode через insert()
    try {
      if (ed && typeof ed.insert === 'function') {
        ed.insert(open, close);
        return true;
      }
    } catch (e1) {}

    // fallback: через val()
    try {
      if (ed && typeof ed.val === 'function') {
        var cur = ed.val();
        ed.val(String(cur || '') + open + close);
        return true;
      }
    } catch (e2) {}

    return false;
  }
 

  function buildAllowedCmdSet() {
    var s = Object.create(null);
    var list = Array.isArray(P.available) ? P.available : [];
    list.forEach(function (b) {
      if (!b || !b.cmd) return;
      s[String(b.cmd)] = true;
    });
    s['|'] = true;

    // Канон dropdown-команд: af_menu_dropdown1, af_menu_dropdown2, ...
    // (sanitize должен их пропускать всегда)
    return s;
  }


  function ensureToggleCommand(layout) {
    // Никакой авто-вставки кнопки переключения режимов.
    // Кнопка появляется ТОЛЬКО если ты сама добавила её в layout из ACP.
    return layout;
  }


  function sanitizeLayout(lay) {
    lay = normalizeLayout(lay);

    var allowed = buildAllowedCmdSet();

    (lay.sections || []).forEach(function (sec) {
      if (!sec || typeof sec !== 'object') return;

      sec.id = String(sec.id || ('sec_' + Math.random().toString(16).slice(2)));
      sec.type = String(sec.type || 'group').toLowerCase();
      sec.title = String(sec.title || (sec.type === 'dropdown' ? '★' : 'Секция'));

      if (!Array.isArray(sec.items)) sec.items = [];

      sec.items = sec.items
        .map(function (x) { return String(x == null ? '' : x).trim(); })
        .filter(function (cmd) {
          if (!cmd) return false;
          // Formatting Help is a dedicated edge control, never a toolbar group item.
          if (cmd === 'af_formathelp') return false;
          if (cmd === '|') return true;

          // канон dropdown-команд
          if (/^af_menu_dropdown\d+$/i.test(cmd)) return true;

          return !!allowed[cmd];
        });
    });

    // ВАЖНО: больше НЕ вызываем ensureToggleCommand(lay)
    // Никакой автодобавки af_togglemode.
    return lay;
  }



  function buildToolbarFromLayout(lay) {
    var parts = [];
    var menus = [];

    var dropdownN = 0;

    (lay.sections || []).forEach(function (sec, idx) {
      if (!sec) return;

      var type = String(sec.type || 'group').toLowerCase();
      var id = String(sec.id || ('sec' + idx));
      var title = String(sec.title || '');
      var items = Array.isArray(sec.items) ? sec.items.filter(function (cmd) {
          return cmd !== 'af_formathelp';
        }) : [];

      if (type === 'dropdown') {
        dropdownN++;
        var cmd = 'af_menu_dropdown' + dropdownN;

        parts.push(cmd);
        menus.push({
          id: id,          // внутренний id секции
          cmd: cmd,        // имя команды SCEditor
          title: (title || '★'),
          items: items.slice()
        });
        parts.push('|');
        return;
      }

      var group = [];
      items.forEach(function (it) {
        it = String(it || '').trim();
        if (!it) return;

        if (it === '|') {
          if (group.length) parts.push(group.join(','));
          group = [];
          parts.push('|');
          return;
        }

        group.push(it);
      });

      if (group.length) parts.push(group.join(','));
      parts.push('|');
    });

    var toolbar = parts.join(',');
    toolbar = toolbar.replace(/,+\|,+/g, '|').replace(/\|{2,}/g, '|');
    toolbar = toolbar.replace(/^,|,$/g, '').replace(/^\|+|\|+$/g, '');

    return { toolbar: toolbar, menus: menus };
  }

  function setCommand(name, def) {
    try {
      if (jQuery.sceditor.command && typeof jQuery.sceditor.command.set === 'function') {
        jQuery.sceditor.command.set(name, def);
        return true;
      }
    } catch (e0) {}
    try {
      if (!jQuery.sceditor.commands) jQuery.sceditor.commands = {};
      jQuery.sceditor.commands[name] = def;
      return true;
    } catch (e1) {}
    return false;
  }

  function getCommand(name) {
    try {
      if (jQuery.sceditor.command && typeof jQuery.sceditor.command.get === 'function') {
        return jQuery.sceditor.command.get(name);
      }
    } catch (e0) {}
    try {
      if (jQuery.sceditor.commands) return jQuery.sceditor.commands[name];
    } catch (e1) {}
    return null;
  }


  function afAeEnsureFormatHelpEdge(ta) {
    // The lightweight shell has its own dedicated help button. Do not inject
    // another one into the hidden native SCEditor toolbar.
    if (ta && (ta.__afAeShell || (ta.closest && ta.closest('[data-af-editor-shell="1"]')))) return;
    var cfg = getFormatHelpConfig();
    if (!cfg.enabled || !ta) return;

    var cont = ta.previousElementSibling;
    var tb = cont ? cont.querySelector('.sceditor-toolbar') : null;
    if (!tb || !tb.parentNode) return;

    var row = null;
    if (tb.parentNode.classList && tb.parentNode.classList.contains('af-ae-toolbar-row')) {
      row = tb.parentNode;
    } else {
      row = document.createElement('div');
      row.className = 'af-ae-toolbar-row';
      tb.parentNode.insertBefore(row, tb);
      row.appendChild(tb);
    }

    row.setAttribute('data-af-ae-help-position', cfg.position === 'left' ? 'left' : 'right');

    var edge = row.querySelector('.af-ae-help-edge');
    if (!edge) {
      edge = document.createElement('div');
      edge.className = 'af-ae-help-edge';
      row.appendChild(edge);
    }

    var btn = edge.querySelector('button.af-ae-help-edge-btn');
    if (!btn) {
      btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'af-ae-help-edge-btn';
      btn.setAttribute('title', 'Подсказка по форматированию');
      btn.setAttribute('aria-label', 'Подсказка по форматированию');
      btn.innerHTML = '<i class="fa-regular fa-circle-question" aria-hidden="true"></i>';
      btn.addEventListener('click', function () {
        afAeOpenFormatHelpModal();
      });
      edge.appendChild(btn);
    }
  }

  function afAeEnsureFormatHelpModal() {
    var cfg = getFormatHelpConfig();
    if (!cfg.enabled) return null;

    var root = document.getElementById(HELP_MODAL_ID);
    if (root) return root;

    root = document.createElement('div');
    root.id = HELP_MODAL_ID;
    root.className = 'af-ae-help-modal';
    root.setAttribute('aria-hidden', 'true');
    root.innerHTML = '' +
      '<div class="af-ae-help-overlay" data-af-ae-close="1"></div>' +
      '<div class="af-ae-help-dialog" role="dialog" aria-modal="true" aria-labelledby="af-ae-help-title">' +
        '<button type="button" class="af-ae-help-close" aria-label="Close" data-af-ae-close="1">×</button>' +
        '<div class="af-ae-help-title" id="af-ae-help-title"></div>' +
        '<div class="af-ae-help-body"></div>' +
      '</div>';

    document.body.appendChild(root);

    root.addEventListener('click', function (e) {
      var t = e.target;
      if (t && t.getAttribute && t.getAttribute('data-af-ae-close') === '1') {
        afAeCloseFormatHelpModal();
      }
    });

    return root;
  }

  function afAeOpenFormatHelpModal() {
    var cfg = getFormatHelpConfig();
    if (!cfg.enabled) return;

    var root = afAeEnsureFormatHelpModal();
    if (!root) return;

    var title = root.querySelector('.af-ae-help-title');
    var body = root.querySelector('.af-ae-help-body');
    if (title) title.textContent = cfg.title;
    if (body) body.innerHTML = cfg.content;

    root.classList.add('is-open');
    root.setAttribute('aria-hidden', 'false');
  }

  function afAeBindFormatHelpEsc() {
    if (window.__afAeHelpEscBound) return;
    window.__afAeHelpEscBound = true;

    document.addEventListener('keydown', function (e) {
      if (e && e.key === 'Escape') {
        afAeCloseFormatHelpModal();
      }
    });
  }

  function afAeCloseFormatHelpModal() {
    var root = document.getElementById(HELP_MODAL_ID);
    if (!root) return;

    root.classList.remove('is-open');
    root.setAttribute('aria-hidden', 'true');
  }

  function afAeEnsureMycodePassthroughBbcode(inst) {
    if (!hasSceditor()) return;

    function getBb() {
      try {
        var bb = jQuery.sceditor.plugins && jQuery.sceditor.plugins.bbcode
          ? jQuery.sceditor.plugins.bbcode.bbcode
          : null;
        if (bb && typeof bb.set === 'function') return bb;
      } catch (e0) {}

      try {
        if (inst && typeof inst.getPlugin === 'function') {
          var p = inst.getPlugin('bbcode');
          if (p && p.bbcode && typeof p.bbcode.set === 'function') return p.bbcode;
        }
      } catch (e1) {}

      return null;
    }

    var bb = getBb();
    if (!bb) return;

    if (bb.__afAeMycodePassthroughPatched) return;
    bb.__afAeMycodePassthroughPatched = true;

    // Берём все customDefs: DB-кнопки + pack-кнопки (если ты их туда кладёшь)
    var defs = buildCustomDefMap();
    Object.keys(defs).forEach(function(cmd) {
      if (!cmd) return;

      // не трогаем системные команды/дропдауны
      if (/^af_menu_dropdown\d+$/i.test(cmd)) return;
      if (cmd === 'af_togglemode') return;

      var d = defs[cmd] || {};
      var ti = afAeParseBbTagFromOpenClose(d.opentag, d.closetag);
      if (!ti || !ti.tag) return;

      var tag = ti.tag;

      // уже есть правило — не перетираем
      try {
        if (bb.get && bb.get(tag)) return;
      } catch (e0) {}

      try {
        bb.set(tag, {
          isInline: true,
          html: function(token, attrs, content) {
            var a = '';
            try { a = (attrs && attrs.defaultattr != null) ? String(attrs.defaultattr) : ''; } catch (e1) { a = ''; }
            var ph = afAeMakePlaceholderOpenClose({ tag: tag, defaultAttr: '' }, a);
            return ph.open + (content || '') + ph.close;
          },
          format: function(el, content) {
            try {
              var a = '';
              try { a = (el && el.getAttribute) ? String(el.getAttribute('data-af-bb-attr') || '') : ''; } catch (e2) { a = ''; }
              a = (a || '').trim();

              var open = '[' + tag + (a ? '=' + a : '') + ']';
              var close = '[/'+ tag +']';
              return open + (content || '') + close;
            } catch (e3) {
              return '[' + tag + ']' + (content || '') + '[/'+ tag +']';
            }
          }
        });
      } catch (eSet) {
        // если bb.set на этот тег не принял — просто игнорим
      }
    });
  }
  
  function ensureToggleCommandDefinition() {
    if (!window.jQuery || !jQuery.sceditor) return;
    if (getCommand('af_togglemode')) return;

    setCommand('af_togglemode', {
      tooltip: 'BBCode ⇄ Визуальный',
      exec: function () {
        try { afAeSafeToggleMode(this); } catch (e0) {}
      },
      txtExec: function () {
        try { this.exec(); } catch (e2) {}
      }
    });
  }

  function ensureMybbTagAliases() {
    if (!hasSceditor()) return;

    if (window.__afAeMybbTagAliasesDone) return;
    window.__afAeMybbTagAliasesDone = true;

    function hard(cmd, open, close) {
      cmd = String(cmd || '').trim();
      if (!cmd) return;

      setCommand(cmd, {
        tooltip: cmd,

        exec: function () {
          // железно: sourceMode -> пишем в source textarea; иначе insert()
          try {
            afAeInsertOpenClose(this, open, close);
          } catch (e0) {}
        },

        txtExec: function () {
          try {
            afAeInsertOpenClose(this, open, close);
          } catch (e1) {}
        },

        __afAeHardMybbAlias: true
      });
    }

    // ВОТ ОН — [hr] в sourceMode должен работать идеально
    hard('horizontalrule', '[hr]\n', '');

    // остальные алиасы
    hard('subscript', '[sub]', '[/sub]');
    hard('superscript', '[sup]', '[/sup]');

    hard('af_Subscript', '[sub]', '[/sub]');
    hard('af_Superscript', '[sup]', '[/sup]');

    hard('af_subscript', '[sub]', '[/sub]');
    hard('af_superscript', '[sup]', '[/sup]');
  }

  function ensureCustomCommands() {
    if (!hasSceditor()) return;

    var defs = buildCustomDefMap();

    Object.keys(defs).forEach(function (cmd) {
      var b = defs[cmd] || {};
      var handler = asText(b.handler).trim();
      var openTag = asText(b.opentag);
      var closeTag = asText(b.closetag);

      var title = asText(b.title || b.name || cmd).trim();
      var tooltip = title || cmd;

      // dropdown команды отдельно
      if (/^af_menu_dropdown\d+$/i.test(cmd)) return;

      // toggle mode отдельно
      if (cmd === 'af_togglemode') {
        if (getCommand(cmd)) return;
        setCommand(cmd, {
          tooltip: tooltip || 'BBCode / WYSIWYG',
          exec: function () {
            try { afAeSafeToggleMode(this); } catch (e0) {}
          },
          txtExec: function () { try { this.exec(); } catch (e2) {} }
        });
        return;
      }

      if (getCommand(cmd)) return;

      // если есть pack-handler — оставляем как есть (он сам решит что вставлять)
      function tryHandler(ed, caller) {
        if (!handler) return false;
        try {
          var fn = window['af_ae_' + handler + '_exec'];
          if (typeof fn === 'function') {
            fn(ed, b, caller || null);
            return true;
          }
        } catch (e0) {}

        try {
          if (window.afAeBuiltinHandlers && typeof window.afAeBuiltinHandlers[handler] === 'function') {
            window.afAeBuiltinHandlers[handler](ed, caller || null);
            return true;
          }
        } catch (e1) {}

        try {
          if (window.afAeBuiltinHandlers && typeof window.afAeBuiltinHandlers[cmd] === 'function') {
            window.afAeBuiltinHandlers[cmd](ed, caller || null);
            return true;
          }
        } catch (e2) {}

        return false;
      }

      function insertInSource(ed) {
        // sourceMode: вставляем РЕАЛЬНЫЙ BBCode (MyBB MyCode)
        try {
          if (ed && typeof ed.insertText === 'function') {
            ed.insertText(String(openTag || '') + String(closeTag || ''));
            return true;
          }
        } catch (e0) {}

        try {
          if (ed && typeof ed.insert === 'function') {
            ed.insert(openTag, closeTag);
            return true;
          }
        } catch (e1) {}

        try {
          if (ed && typeof ed.val === 'function') {
            var cur = ed.val();
            ed.val(String(cur || '') + String(openTag || '') + String(closeTag || ''));
            return true;
          }
        } catch (e2) {}

        return false;
      }

      function insertInWysiwyg(ed) {
        // ВАЖНО: в формате bbcode editor.insert() ожидает BBCode, а не HTML.
        // Поэтому в WYSIWYG тоже вставляем BBCode.
        try {
          if (ed && typeof ed.insert === 'function') {
            ed.insert(openTag, closeTag);
            return true;
          }
        } catch (e0) {}

        // fallback: если insert внезапно недоступен — вставим как текст
        try {
          if (ed && typeof ed.insertText === 'function') {
            ed.insertText(String(openTag || '') + String(closeTag || ''));
            return true;
          }
        } catch (e1) {}

        return false;
      }

      setCommand(cmd, {
        tooltip: tooltip,

        exec: function (caller) {
          var ed = this;
          try {
            // handler имеет приоритет
            if (tryHandler(ed, caller || null)) return;

            if (afAeIsSourceMode(ed)) {
              insertInSource(ed);
              return;
            }

            insertInWysiwyg(ed);
          } catch (e0) {}
        },

        txtExec: function (caller) {
          var ed = this;
          try {
            if (tryHandler(ed, caller || null)) return;
            insertInSource(ed);
          } catch (e1) {}
        }
      });
    });
  }

  function svgStarMarkup() {
    return '' +
      '<svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' +
      '<path d="M12 17.3l-6.18 3.73 1.64-7.03L2 9.24l7.19-.62L12 2l2.81 6.62 7.19.62-5.46 4.76 1.64 7.03z"></path>' +
      '</svg>';
  }

  function resolveCaller(a, b) {
    // DOM
    if (a && a.nodeType === 1) return a;
    if (b && b.nodeType === 1) return b;

    // jQuery object
    if (a && a.jquery && a[0] && a[0].nodeType === 1) return a[0];
    if (b && b.jquery && b[0] && b[0].nodeType === 1) return b[0];

    // event -> currentTarget/target
    if (a && a.currentTarget && a.currentTarget.nodeType === 1) return a.currentTarget;
    if (b && b.currentTarget && b.currentTarget.nodeType === 1) return b.currentTarget;

    if (a && a.target && a.target.nodeType === 1) return a.target;
    if (b && b.target && b.target.nodeType === 1) return b.target;

    return null;
  }

  function openDropdown(editor, caller, menu, availableMap) {
    if (!editor || typeof editor.createDropDown !== 'function') return false;

    // caller должен быть DOM-элементом (как в floatbb)
    var el = resolveCaller(caller, null);

    // Если кликнули по svg/div внутри кнопки — поднимаемся к <a>
    try {
      if (el && el.nodeType === 1 && el.closest) {
        var a = el.closest('a.sceditor-button');
        if (a) el = a;
      }
    } catch (e0) {}

    if (!el || el.nodeType !== 1) return false;

    // Закрываем предыдущий dropdown
    try { if (typeof editor.closeDropDown === 'function') editor.closeDropDown(true); } catch (e1) {}

    var wrap = null;
    try { wrap = buildDropdownContent(editor, menu, availableMap, el); } catch (e2) { wrap = null; }
    if (!wrap) return false;

    // ВАЖНО: ровно как ты показала:
    // sceditor-dropdown sceditor-sceditor-af_menu_dropdown1-picker
    var id = 'sceditor-sceditor-' + String(menu && menu.cmd ? menu.cmd : 'af_menu_dropdown') + '-picker';

    try {
      editor.createDropDown(el, id, wrap);
      return true;
    } catch (e3) {
      // Фоллбек: иногда сборки хотят jQuery(caller)
      try {
        if (window.jQuery) {
          editor.createDropDown(window.jQuery(el), id, wrap);
          return true;
        }
      } catch (e4) {}
    }

    return false;
  }

  function buildDropdownContent(editor, menu, availableMap, dropdownCaller) {
    var wrap = document.createElement('div');
    wrap.className = 'af-ae-dd';

    var customDefs = null;
    try { customDefs = buildCustomDefMap(); } catch (e0) { customDefs = Object.create(null); }

    function addSeparator() {
      var sep = document.createElement('div');
      sep.className = 'sceditor-separator';
      wrap.appendChild(sep);
    }

    function isVisibleEl(el) {
      try {
        if (!el || el.nodeType !== 1) return false;
        if (el.disabled) return false;
        if (el.offsetParent === null && el.getClientRects().length === 0) return false;
        return true;
      } catch (e) { return false; }
    }

    function findToolbarCallerForCmd(ed, cmd) {
      cmd = String(cmd || '').trim();
      if (!cmd) return null;

      var sel = 'a.sceditor-button-' + cmd;

      try {
        var cont = null;
        try { cont = (ed && typeof ed.getContainer === 'function') ? ed.getContainer() : null; } catch (e0) { cont = null; }
        if (!cont && ed && ed.container && ed.container.nodeType === 1) cont = ed.container;

        if (cont && cont.querySelector) {
          var a1 = cont.querySelector(sel);
          if (isVisibleEl(a1)) return a1;

          var near = cont.closest ? cont.closest('.sceditor-container') : null;
          if (near && near.querySelector) {
            var a2 = near.querySelector(sel);
            if (isVisibleEl(a2)) return a2;
          }
        }
      } catch (e1) {}

      try {
        var all = document.querySelectorAll(sel);
        if (all && all.length) {
          for (var i = all.length - 1; i >= 0; i--) {
            if (isVisibleEl(all[i])) return all[i];
          }
          return all[0] || null;
        }
      } catch (e2) {}

      return null;
    }

    function getDefByCmdAnyCase(map, cmd) {
      if (!map || !cmd) return null;
      if (map[cmd]) return map[cmd];

      // кейс-инсенситив
      var low = String(cmd).toLowerCase();
      if (map[low]) return map[low];

      // перебор ключей (редко, но безопасно)
      try {
        var keys = Object.keys(map);
        for (var i = 0; i < keys.length; i++) {
          if (String(keys[i]).toLowerCase() === low) return map[keys[i]];
        }
      } catch (e) {}
      return null;
    }

    // ---- глобальный резолвер "cmd -> {open,close}" ----
    function resolveInsertForCmd(cmd) {
      cmd = String(cmd || '').trim();
      var low = cmd.toLowerCase();

      // 1) если есть opentag/closetag в availableMap
      try {
        var b1 = getDefByCmdAnyCase(availableMap, cmd);
        if (b1) {
          var ot1 = String(b1.opentag || b1.openTag || b1.open || '').trim();
          var ct1 = String(b1.closetag || b1.closeTag || b1.close || '').trim();
          if (ot1 || ct1) return { open: ot1, close: ct1 };
        }
      } catch (e1) {}

      // 2) если есть opentag/closetag в customDefs
      try {
        var b2 = getDefByCmdAnyCase(customDefs, cmd);
        if (b2) {
          var ot2 = String(b2.opentag || b2.openTag || b2.open || '').trim();
          var ct2 = String(b2.closetag || b2.closeTag || b2.close || '').trim();
          if (ot2 || ct2) return { open: ot2, close: ct2 };
        }
      } catch (e2) {}

      // 3) алиасы команд -> MyBB теги (глобально)
      // сюда добавляешь любые “несовпадающие” команды
      var ALIAS = {
        horizontalrule: { open: '[hr]\n', close: '' },

        subscript: { open: '[sub]', close: '[/sub]' },
        superscript: { open: '[sup]', close: '[/sup]' },

        // твои кастомные имена
        af_subscript: { open: '[sub]', close: '[/sub]' },
        af_superscript: { open: '[sup]', close: '[/sup]' },

      };

      if (ALIAS[low]) return ALIAS[low];

      // 4) общий фоллбек
      // Для стандартных команд лучше ничего не делать, чем гадить мусором.
      if (getCommand(cmd)) {
        return { open: '', close: '' };
      }
      return { open: '[' + cmd + ']', close: '[/' + cmd + ']' };

    }

    function execCmd(cmd, callerEl) {
      cmd = String(cmd || '').trim();
      if (!cmd) return;

      if (/^af_menu_dropdown\d+$/i.test(cmd)) return;

      try { if (editor && typeof editor.focus === 'function') editor.focus(); } catch (e0) {}

      var caller = findToolbarCallerForCmd(editor, cmd) || dropdownCaller || callerEl || null;

      // 1) НОРМАЛЬНЫЙ штатный запуск SCEditor: ВАЖНО — БЕЗ .call(editor,...)
      try {
        if (editor && editor.command && typeof editor.command.exec === 'function') {
          editor.command.exec(cmd, caller);
          return;
        }
      } catch (e1) {}

      // 2) Фоллбек №1: дергаем definition команды напрямую (если она есть)
      try {
        var def = getCommand(cmd);
        if (def) {
          var isSrc = false;
          try { isSrc = afAeIsSourceMode(editor); } catch (e2a) { isSrc = false; }

          if (isSrc && typeof def.txtExec === 'function') {
            def.txtExec.call(editor, caller);
            return;
          }
          if (typeof def.exec === 'function') {
            def.exec.call(editor, caller);
            return;
          }
        }
      } catch (e2) {}

      // 3) Фоллбек №2: ВСТАВЛЯЕМ ТОЛЬКО если это реально "неизвестная" команда.
      // Сначала пытаемся получить реальные open/close из available/customDefs/alias.
      var ins = resolveInsertForCmd(cmd);

      try {
        // важно: sourceMode -> вставляем в source textarea по курсору
        if (editor) {
          if (afAeInsertOpenClose(editor, ins.open || '', ins.close || '')) return;
        }
      } catch (e3) {}


      try {
        if (editor && typeof editor.val === 'function') {
          var cur = editor.val();
          editor.val(String(cur || '') + String(ins.open || '') + String(ins.close || ''));
        }
      } catch (e4) {}
    }

    function addItem(cmd, titleText) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'af-ae-dd-item';
      btn.setAttribute('data-cmd', String(cmd || ''));
      btn.textContent = String(titleText || cmd || '').trim() || cmd;

      btn.addEventListener('click', function (ev) {
        try { ev.preventDefault(); } catch (e0) {}

        // Закрываем текущее меню ДО dispatch команды:
        // если команда открывает собственный dropdown/dialog,
        // он не должен быть сразу же закрыт этим же обработчиком.
        try { if (editor && typeof editor.closeDropDown === 'function') editor.closeDropDown(true); } catch (e1) {}

        execCmd(cmd, btn);
      });

      wrap.appendChild(btn);
    }

    function expandItems(arr) {
      var out = [];
      (arr || []).forEach(function (raw) {
        raw = String(raw || '').trim();
        if (!raw) return;

        if (raw === '|') { out.push('|'); return; }

        if (raw.indexOf(',') !== -1) {
          raw.split(',').forEach(function (p) {
            p = String(p || '').trim();
            if (p) out.push(p);
          });
          return;
        }

        out.push(raw);
      });
      return out;
    }

    var items0 = (menu && Array.isArray(menu.items)) ? menu.items : [];
    var items = expandItems(items0);

    var hasAny = false;

    for (var i = 0; i < items.length; i++) {
      var cmd = String(items[i] || '').trim();
      if (!cmd) continue;

      if (cmd === '|') { addSeparator(); continue; }
      if (/^af_menu_dropdown\d+$/i.test(cmd)) continue;

      var b = (availableMap && availableMap[cmd]) ? availableMap[cmd] : null;
      var title = b ? (b.title || b.name || cmd) : cmd;

      addItem(cmd, title);
      hasAny = true;
    }

    if (!hasAny) {
      var empty = document.createElement('div');
      empty.className = 'smalltext';
      empty.style.padding = '6px 2px';
      empty.textContent = 'Пустое меню';
      wrap.appendChild(empty);
    }

    return wrap;
  }

  function ensureDropdownCommands(out, availableMap) {
    if (!hasSceditor()) return;
    if (!out || !Array.isArray(out.menus) || !out.menus.length) return;

    out.menus.forEach(function (m) {
      if (!m || !m.cmd) return;

      // уже патчили — не трогаем
      try {
        var ex = getCommand(m.cmd);
        if (ex && ex.__afAeDropdownPatched) return;
      } catch (eX) {}

      setCommand(m.cmd, {
        tooltip: asText(m.title || '★'),

        // SCEditor иногда дергает dropDown, иногда exec/txtExec — дадим всё
        dropDown: function (caller) {
          openDropdown(this, caller, m, availableMap);
        },
        exec: function (caller) {
          openDropdown(this, caller, m, availableMap);
        },
        txtExec: function (caller) {
          openDropdown(this, caller, m, availableMap);
        },

        __afAeDropdownPatched: true
      });
    });
  }

  function decorateDropdownButtons(ta, out) {
    try {
      var cont = ta.previousElementSibling;
      var tb = cont ? cont.querySelector('.sceditor-toolbar') : null;
      if (!tb || !out || !Array.isArray(out.menus)) return;

      function parseRgb(s) {
        s = String(s || '').trim();
        var m = s.match(/rgba?\(\s*([0-9.]+)\s*,\s*([0-9.]+)\s*,\s*([0-9.]+)(?:\s*,\s*([0-9.]+))?\s*\)/i);
        if (m) return { r: +m[1], g: +m[2], b: +m[3], a: (m[4] == null ? 1 : +m[4]) };
        return null;
      }
      function isTransparentRgb(x) { return !x || (typeof x.a === 'number' && x.a <= 0.02); }
      function getBg(el) {
        var cur = el;
        for (var i = 0; i < 8 && cur; i++) {
          var cs = null;
          try { cs = getComputedStyle(cur); } catch (e) { cs = null; }
          if (cs) {
            var bg = parseRgb(cs.backgroundColor);
            if (bg && !isTransparentRgb(bg)) return bg;
          }
          cur = cur.parentElement;
        }
        return null;
      }

      // автоцвет иконок (mask) — если уже есть, не трогаем
      try {
        var already = getComputedStyle(tb).getPropertyValue('--af-ae-icon-color');
        if (!String(already || '').trim()) {
          var bgc = getBg(tb) || getBg(cont) || getBg(document.body);
          var r = bgc ? bgc.r : 255, g = bgc ? bgc.g : 255, b = bgc ? bgc.b : 255;
          var lum = (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
          var chosen = (lum < 0.48) ? 'rgba(255,255,255,.92)' : 'rgba(0,0,0,.72)';
          tb.style.setProperty('--af-ae-icon-color', chosen);
        }
      } catch (eCol) {}

      function isUrl(x) {
        x = String(x || '').trim();
        return /^(https?:)?\/\//i.test(x) || x.startsWith('/');
      }

      function isSvg(x) {
        x = String(x || '').trim();
        if (!x) return false;
        if (!(x.startsWith('<svg') && x.includes('</svg>'))) return false;
        var low = x.toLowerCase();
        if (low.includes('<script') || low.includes('onload=') || low.includes('onerror=')) return false;
        return true;
      }

      function looksLikeSvgUrl(u) {
        u = String(u || '').trim().toLowerCase();
        return u.includes('.svg') || u.startsWith('data:image/svg');
      }

      function titleSpec(t) {
        t = String(t || '').trim();
        if (isSvg(t)) return { kind: 'svg', value: t };
        if (isUrl(t)) return { kind: 'url', value: t };
        if (t) return { kind: 'text', value: t };
        return { kind: 'svg', value: svgStarMarkup() };
      }

      function applyUrlIcon(el, url) {
        url = String(url || '').trim();
        if (!url) return;

        el.style.backgroundImage = 'none';
        el.style.webkitMaskImage = 'none';
        el.style.maskImage = 'none';
        el.style.backgroundColor = '';

        if (looksLikeSvgUrl(url)) {
          el.style.webkitMaskImage = 'url("' + url.replace(/"/g, '\\"') + '")';
          el.style.maskImage = 'url("' + url.replace(/"/g, '\\"') + '")';
          el.style.webkitMaskRepeat = 'no-repeat';
          el.style.maskRepeat = 'no-repeat';
          el.style.webkitMaskPosition = 'center';
          el.style.maskPosition = 'center';
          el.style.webkitMaskSize = '16px 16px';
          el.style.maskSize = '16px 16px';
          el.style.backgroundColor = 'var(--af-ae-icon-color, currentColor)';
        } else {
          el.style.backgroundImage = 'url("' + url.replace(/"/g, '\\"') + '")';
          el.style.backgroundRepeat = 'no-repeat';
          el.style.backgroundPosition = 'center';
          el.style.backgroundSize = '16px 16px';
        }
      }

      out.menus.forEach(function (m) {
        var a = tb.querySelector(':scope > .sceditor-group > a.sceditor-button-' + m.cmd);
        if (!a) return;

        // чтобы currentColor работал
        try { a.style.color = 'var(--af-ae-icon-color, currentColor)'; } catch (e0) {}

        var d = a.querySelector('div');
        if (!d) return;

        var spec = titleSpec(m.title);

        d.innerHTML = '';
        d.textContent = '';
        d.style.backgroundImage = 'none';
        d.style.textIndent = '0';

        d.style.display = 'flex';
        d.style.alignItems = 'center';
        d.style.justifyContent = 'center';
        d.style.height = '16px';
        d.style.lineHeight = '16px';
        d.style.padding = '0';

        d.style.width = '16px';
        a.style.width = '';
        a.style.minWidth = '';
        a.style.padding = '';

        if (spec.kind === 'url') {
          applyUrlIcon(d, spec.value);
        } else if (spec.kind === 'svg') {
          d.innerHTML = spec.value;
        } else {
          d.textContent = String(spec.value).trim();
          d.style.fontSize = '12px';
          d.style.fontWeight = '700';

          d.style.width = 'auto';
          d.style.padding = '0 6px';

          a.style.width = 'auto';
          a.style.minWidth = '16px';
          a.style.padding = '0 2px';
        }
      });
    } catch (e) {}
  }

  function afAeEnsureFrontendCodeCss() {
    if (window.__afAeFrontendCodeCssDone) return;
    window.__afAeFrontendCodeCssDone = true;
  }

  function afAeApplyWysiwygLocalFontsCss(inst) {
    try {
      if (!inst || typeof inst.getBody !== 'function') return;

      var body = null;
      try { body = inst.getBody(); } catch (e0) { body = null; }
      if (!body || !body.ownerDocument) return;

      var doc = body.ownerDocument;
      var head = doc.head || doc.getElementsByTagName('head')[0];
      if (!head) return;

      if (doc.getElementById('af-ae-local-fonts-iframe')) return;

      var hostStyle = document.getElementById('af-ae-local-fonts');
      if (!hostStyle) return;

      var cssText = hostStyle.textContent || hostStyle.innerText || '';
      if (!cssText) return;

      var st = doc.createElement('style');
      st.id = 'af-ae-local-fonts-iframe';
      st.type = 'text/css';
      st.appendChild(doc.createTextNode(cssText));
      head.appendChild(st);
    } catch (e) {}
  }

  function afAeApplyWysiwygAtfTheme(inst) {
    try {
      if (!document.body || !inst || typeof inst.getBody !== 'function') return;
      var body = inst.getBody();
      if (!body || !body.ownerDocument) return;
      var doc = body.ownerDocument;
      var head = doc.head || doc.getElementsByTagName('head')[0];
      if (!head) return;
      var frame = doc.defaultView && doc.defaultView.frameElement;
      var shell = frame && frame.closest('[data-af-editor-shell="1"]');
      if (!shell && !document.body.classList.contains('atf-active')) return;
      var host = window.getComputedStyle(shell || document.body);
      var surface = host.getPropertyValue('--af-ae-editor-surface').trim() || host.getPropertyValue('--atf-ui-field').trim() || host.getPropertyValue('--atf-color-surface').trim() || host.backgroundColor || '#fff';
      var text = host.getPropertyValue('--atf-color-text').trim() || host.color || '#333';
      var muted = host.getPropertyValue('--atf-color-text-muted').trim() || '#aeb5ca';
      var accent = host.getPropertyValue('--atf-color-accent').trim() || '#788dff';
      var link = host.getPropertyValue('--atf-ui-link').trim() || accent;
      var scrollbar = host.getPropertyValue('--atf-ui-scrollbar').trim() || muted;
      var scheme = host.colorScheme || 'normal';

      // WYSIWYG lives in an iframe and cannot inherit typography from the
      // source textarea. Reuse the exact metrics captured before SCEditor init
      // so Source and WYSIWYG do not jump between different default fonts.
      var metrics = null;
      try {
        var frame = doc.defaultView && doc.defaultView.frameElement;
        var shell = frame && frame.closest ? frame.closest('[data-af-editor-shell="1"]') : null;
        var sourceTa = shell && shell.__afAeTextarea;
        metrics = sourceTa && sourceTa.__afAeSurfaceMetrics ? sourceTa.__afAeSurfaceMetrics : null;
      } catch (eMetrics) {}
      var family = metrics && metrics.fontFamily ? metrics.fontFamily : 'Verdana, Arial, Helvetica, sans-serif';
      var size = metrics && metrics.fontSize ? metrics.fontSize : '14px';
      var weight = metrics && metrics.fontWeight ? metrics.fontWeight : '400';
      var lineHeight = metrics && metrics.lineHeight ? metrics.lineHeight : '1.25';
      var letterSpacing = metrics && metrics.letterSpacing ? metrics.letterSpacing : 'normal';

      var style = doc.getElementById('af-ae-atf-iframe-theme') || doc.createElement('style');
      style.id = 'af-ae-atf-iframe-theme';
      style.textContent = 'html,body{background:' + surface + ';color:' + text
        + ';caret-color:' + accent + ';font-family:' + family + ';font-size:' + size
        + ';font-weight:' + weight + ';line-height:' + lineHeight
        + ';letter-spacing:' + letterSpacing + ';margin:0;padding:0;box-sizing:border-box}'
        + 'html body{background:' + surface + '!important;color:' + text + '!important;color-scheme:' + scheme + ';box-sizing:border-box;min-height:100%;padding:10px}'
        + 'html body p,html body table,html body code:before{color:inherit}blockquote>cite[hidden]{display:none!important}blockquote>cite{border-bottom:0!important}'
        + 'a{color:' + link + '}::placeholder{color:' + muted + ';opacity:.8}'
        + '::-webkit-scrollbar-thumb{background:' + scrollbar + ';border-radius:999px}';
      head.appendChild(style);
    } catch (e) {}
  }

  function afAeApplyWysiwygCodeQuoteCss(inst) {
    try {
      if (!inst || typeof inst.getBody !== 'function') return;

      var body = null;
      try { body = inst.getBody(); } catch (e0) { body = null; }
      if (!body || !body.ownerDocument) return;

      var doc = body.ownerDocument;
      var head = doc.head || doc.getElementsByTagName('head')[0];
      if (!head) return;

      if (doc.getElementById('af-ae-wysiwyg-codequote')) return;

      var css =
        "blockquote{padding:10px 12px;margin:10px 0;border-left:4px solid rgba(255,255,255,.15);background:rgba(0,0,0,.18);}\n" +
        "blockquote cite{display:block;opacity:.75;font-style:normal;margin-bottom:6px;}\n" +
        "code{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,'Liberation Mono','Courier New',monospace;" +
        "padding:.12em .35em;border-radius:6px;background:rgba(0,0,0,.22);border:1px solid rgba(255,255,255,.10);}\n" +
        "pre,pre code{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,'Liberation Mono','Courier New',monospace;}\n" +
        "pre{padding:10px 12px;margin:10px 0;background:rgba(0,0,0,.28);" +
        "border:1px solid rgba(255,255,255,.12);border-radius:10px;overflow:auto;white-space:pre;}\n" +
        "pre code{background:transparent;border:0;padding:0;}\n" +
        ".codeblock{margin:12px 0;border:1px solid rgba(255,255,255,.12);border-radius:10px;overflow:hidden;background:rgba(0,0,0,.18)}\n" +
        ".codeblock .title{padding:8px 10px;font-weight:700;opacity:.85;border-bottom:1px solid rgba(255,255,255,.10)}\n" +
        ".codeblock .body{padding:10px 12px}\n";

      // Match the actual theme's rendered quotation rather than shipping a
      // second hard-coded visual for WYSIWYG. The preview uses the live forum
      // CSS, while the iframe otherwise cannot inherit that CSS.
      try {
        var host = document.querySelector('.post_body, .atf-post__message, .post-content, .af-ccp-preview-body');
        var quoteSample = document.querySelector('.post_body blockquote.mycode_quote:not(.af-aqr-tquote):not(.af-aqr-spoiler), .atf-post__message blockquote.mycode_quote:not(.af-aqr-tquote):not(.af-aqr-spoiler)');
        var generated = false;
        if (!quoteSample && (host || document.body.classList.contains('atf-active'))) {
          host = host || document.body;
          quoteSample = document.createElement('blockquote');
          quoteSample.className = 'mycode_quote';
          quoteSample.innerHTML = '<cite>Цитата</cite><span>Текст цитаты</span>';
          quoteSample.style.position = 'absolute';
          quoteSample.style.visibility = 'hidden';
          quoteSample.style.pointerEvents = 'none';
          host.appendChild(quoteSample);
          generated = true;
        }
        if (quoteSample) {
          var computed = window.getComputedStyle(quoteSample);
          var properties = ['background-color', 'background-image', 'background-size', 'background-position', 'color',
            'border-top', 'border-right', 'border-bottom', 'border-left',
            'border-radius', 'padding', 'margin', 'box-shadow', 'font-family',
            'font-size', 'line-height'];
          var declaration = properties.map(function (prop) {
            return prop + ':' + computed.getPropertyValue(prop) + ';';
          }).join('');
          css += '\nblockquote.mycode_quote:not(.af-aqr-tquote),blockquote:not(.af-aqr-tquote){' + declaration + '}\n';
          var citeSample = quoteSample.querySelector('cite');
          if (citeSample) {
            var citeStyle = window.getComputedStyle(citeSample);
            css += 'blockquote:not(.af-aqr-tquote) cite{display:' + citeStyle.display +
              ';color:' + citeStyle.color + ';font-weight:' + citeStyle.fontWeight +
              ';font-style:' + citeStyle.fontStyle + ';margin:' + citeStyle.margin +
              ';padding:' + citeStyle.padding + ';border-bottom:' + citeStyle.borderBottom + ';}\n';
          }
          if (generated) quoteSample.remove();
        }
      } catch (eMatch) {}

      var style = doc.createElement('style');
      style.id = 'af-ae-wysiwyg-codequote';
      style.type = 'text/css';
      style.appendChild(doc.createTextNode(css));
      head.appendChild(style);
    } catch (e) {}
  }

  function decorateCustomButtons(ta) {
    try {
      var cont = ta.previousElementSibling;
      var tb = cont ? cont.querySelector('.sceditor-toolbar') : null;
      if (!tb) return;

      var customDefs = buildCustomDefMap();

      function asText(x) { return String(x == null ? '' : x); }

      function guessBburl() {
        var bburl = '';
        try { bburl = asText((CFG && CFG.bburl) ? CFG.bburl : '').replace(/\/+$/, ''); } catch (e0) { bburl = ''; }
        if (bburl) return bburl;

        try {
          if (window.MyBB && window.MyBB.settings && window.MyBB.settings.bburl) {
            bburl = asText(window.MyBB.settings.bburl).replace(/\/+$/, '');
            if (bburl) return bburl;
          }
        } catch (e1) {}

        try { return (location && location.origin) ? String(location.origin) : ''; } catch (e2) {}
        return '';
      }

      function getAssetsBaseUrl() {
        var bburl = guessBburl();
        if (!bburl) return '';
        return bburl + '/inc/plugins/advancedfunctionality/addons/advancededitor/assets/';
      }

      function isSvgMarkupSafe(x) {
        x = String(x || '').trim();
        if (!x) return false;
        if (!(x.startsWith('<svg') && x.includes('</svg>'))) return false;
        var low = x.toLowerCase();
        if (low.includes('<script') || low.includes('onload=') || low.includes('onerror=')) return false;
        return true;
      }

      function looksLikeSvgUrl(u) {
        u = String(u || '').trim().toLowerCase();
        return u.includes('.svg') || u.startsWith('data:image/svg');
      }

      function resolveIconUrl(icon) {
        icon = String(icon || '').trim();
        if (!icon) return '';

        // уже абсолютный
        if (/^(https?:)?\/\//i.test(icon) || icon.startsWith('/') || icon.startsWith('data:')) return icon;

        // защита от "assets/assets/..."
        if (icon.startsWith('assets/')) icon = icon.slice('assets/'.length);

        var base = getAssetsBaseUrl(); // bburl + '/inc/plugins/.../assets/'
        if (!base) return icon;

        icon = icon.replace(/^\.?\//, '');
        return base + icon;
      }

      function applyMaskIcon(el, url) {
        url = resolveIconUrl(url);
        if (!url) return;

        // сброс любых старых спрайтов SCEditor
        el.style.backgroundImage = 'none';
        el.style.backgroundRepeat = '';
        el.style.backgroundPosition = '';
        el.style.backgroundSize = '';

        el.style.webkitMaskImage = 'url("' + url.replace(/"/g, '\\"') + '")';
        el.style.maskImage = 'url("' + url.replace(/"/g, '\\"') + '")';
        el.style.webkitMaskRepeat = 'no-repeat';
        el.style.maskRepeat = 'no-repeat';
        el.style.webkitMaskPosition = 'center';
        el.style.maskPosition = 'center';
        el.style.webkitMaskSize = '16px 16px';
        el.style.maskSize = '16px 16px';

        // ВАЖНО: цвет иконки именно через background-color при mask
        el.style.backgroundColor = 'var(--af-ae-icon-color, currentColor)';
      }

      Object.keys(customDefs).forEach(function (cmd) {
        if (!cmd || !/^af_/i.test(cmd)) return;

        var a = tb.querySelector(':scope > .sceditor-group > a.sceditor-button-' + cmd);
        if (!a) return;

        var b = customDefs[cmd] || {};
        var t = String(b.title || b.hint || cmd).trim();
        if (t) {
          try { a.setAttribute('title', t); } catch (e0) {}
        }

        var d = a.querySelector('div');
        if (!d) return;

        // базовая геометрия: если div “нулевой”, маска тоже “не видна”
        d.style.display = 'flex';
        d.style.alignItems = 'center';
        d.style.justifyContent = 'center';
        d.style.width = '16px';
        d.style.height = '16px';
        d.style.lineHeight = '16px';
        d.style.padding = '0';

        // жёсткий сброс
        d.innerHTML = '';
        d.textContent = '';
        d.style.backgroundImage = 'none';
        d.style.webkitMaskImage = 'none';
        d.style.maskImage = 'none';
        d.style.backgroundColor = '';

        var icon = String(b.icon || '').trim();

        // SVG markup
        if (icon && isSvgMarkupSafe(icon)) {
          d.innerHTML = icon;
          return;
        }

        // URL/path
        if (icon) {
          // svg -> mask, raster -> background-image
          if (looksLikeSvgUrl(icon)) {
            applyMaskIcon(d, icon);
            return;
          }

          // растровая картинка
          var u = resolveIconUrl(icon);
          if (u) {
            d.style.backgroundImage = 'url("' + u.replace(/"/g, '\\"') + '")';
            d.style.backgroundRepeat = 'no-repeat';
            d.style.backgroundPosition = 'center';
            d.style.backgroundSize = '16px 16px';
            return;
          }
        }

        // fallback label
        var label = String(b.label || 'AE').trim();
        d.textContent = label || 'AE';
        d.style.fontSize = '11px';
        d.style.fontWeight = '800';
      });
    } catch (e) {}
  }

  function safeGetInstance($ta) {
    try { return $ta.sceditor('instance'); } catch (e) { return null; }
  }

  function destroyTextareaInstance(ta, reason) {
    if (!ta || !hasJq()) return;

    var $ta = window.jQuery(ta);
    var inst = safeGetInstance($ta);
    if (!inst) {
      ta.__afAeInited = false;
      restoreQuickEditPresentation(ta);
      return;
    }

    try {
      if (inst.__afAeOwned && typeof inst.destroy === 'function') {
        inst.destroy();
      } else {
        try { $ta.sceditor('destroy'); } catch (e1) {}
      }
      log('[AE] editor destroyed', {
        textareaName: ta.name || '',
        reason: reason || 'unknown'
      });
    } catch (e2) {
      log('[AE] destroy error', e2);
    } finally {
      ta.__afAeInited = false;
      restoreQuickEditPresentation(ta);
    }
  }

  function setQuickEditPresentation(ta) {
    if (!isQuickEditTextarea(ta)) return;
    var post = ta.closest('.post');
    if (!post) return;
    var count = post.querySelector('.af-ccp-postcount');
    if (count && !count.hasAttribute('data-af-ae-was-hidden')) {
      count.setAttribute('data-af-ae-was-hidden', count.hidden ? '1' : '0');
      count.hidden = true;
    }
  }

  function restoreQuickEditPresentation(ta) {
    if (!ta || !ta.closest) return;
    var post = ta.closest('.post');
    if (!post) return;
    var count = post.querySelector('.af-ccp-postcount[data-af-ae-was-hidden]');
    if (count) {
      count.hidden = count.getAttribute('data-af-ae-was-hidden') === '1';
      count.removeAttribute('data-af-ae-was-hidden');
    }
    var form = ta.form || ta.closest('form');
    if (form) {
      form.classList.remove('atf-editor', 'atf-editor--quick-edit', 'atf-quick-edit');
    }
  }

  function updateOriginal(inst) {
    if (!inst) return;
    try { inst.updateOriginal(); } catch (e) {}
  }

  function applyBbcodeNormalizers(value) {
    var out = String(value == null ? '' : value);
    var list = window.afAeBbcodeNormalizers;
    if (!Array.isArray(list) || !list.length) {
      return out;
    }

    for (var i = 0; i < list.length; i++) {
      var fn = list[i];
      if (typeof fn !== 'function') continue;
      try {
        out = String(fn(out));
      } catch (e) {}
    }

    return out;
  }

  function getEditorText(inst, ta) {
    var value = '';
    try {
      if (inst && afAeIsSourceMode(inst)) {
        var src = afAeGetSourceTextarea(inst);
        if (src && typeof src.value === 'string') return String(src.value || '');
      }
    } catch (e0) {}

    try {
      if (inst && typeof inst.val === 'function') {
        value = String(inst.val() || '');
        return value;
      }
    } catch (e1) {}

    try { return String((ta && ta.value) || ''); } catch (e2) {}
    return '';
  }

  function bindSubmitSync(form, ta) {
    if (!form || !ta || ta.getAttribute('data-af-atf-message') === '1') return;

    function ownsMessage() {
      return ta.form === form && ta.getAttribute('data-af-atf-message') !== '1';
    }

    var key = '__afAeSubmitBound_' + (ta.name || ta.id || 'message');
    if (form[key]) return;
    form[key] = true;

    function syncNow() {
      var inst = null;
      var before = String(ta.value || '');
      var beforeEditor = '';

      try {
        inst = safeGetInstance(window.jQuery(ta));
      } catch (eInst) {
        inst = null;
      }

      try { beforeEditor = getEditorText(inst, ta); } catch (eGet) { beforeEditor = ''; }

      debugEditpost('[AE] submit_sync', {
        beforeTextareaLength: before.length,
        beforeEditorLength: beforeEditor.length,
        hasInstance: !!inst
      });

      try {
        // 1) стандартный метод SCEditor
        try { if (inst && typeof inst.updateOriginal === 'function') inst.updateOriginal(); } catch (e0) {}

        // 2) железный фоллбек: значение из инстанса в textarea
        try {
          if (inst && typeof inst.val === 'function') {
            var v = getEditorText(inst, ta);
            if (typeof v === 'string') {
              v = applyBbcodeNormalizers(v);
              ta.value = v;
            }
          } else {
            ta.value = applyBbcodeNormalizers(ta.value);
          }
        } catch (e1) {
          try { ta.value = applyBbcodeNormalizers(ta.value); } catch (e2) {}
        }
      } catch (e3) {}

      debugEditpost('[AE] submit_sync', {
        afterTextareaLength: String(ta.value || '').length,
        hasInstance: !!inst
      });

      return {
        hasInstance: !!inst,
        editorText: String(beforeEditor || ''),
        textareaText: String(ta.value || '')
      };
    }

    form.addEventListener('submit', function (e) {
      if (!ownsMessage()) return;
      var state = syncNow();
      var editorText = String(state.editorText || '').trim();
      var textareaText = String(state.textareaText || '').trim();

      if (editorText !== '' && textareaText === '') {
        try {
          var reInst = safeGetInstance(window.jQuery(ta));
          if (reInst && typeof reInst.updateOriginal === 'function') reInst.updateOriginal();
        } catch (eRetry) {}

        textareaText = String(ta.value || '').trim();
        if (textareaText === '') {
          e.preventDefault();
          debugEditpost('[AE] submit_sync_blocked_empty', {
            editorLength: editorText.length,
            textareaLength: textareaText.length
          });
          try { window.alert('Editor not ready. Please wait a moment and submit again.'); } catch (eAlert) {}
        }
      }

      if (!state.hasInstance && String(ta.value || '').trim() === '' && String(ta.__afAeInitialContent || '').trim() !== '') {
        e.preventDefault();
        debugEditpost('[AE] submit_sync_blocked_not_ready', { initialLength: String(ta.__afAeInitialContent).length });
        try { window.alert('Editor not ready. Please wait a moment and submit again.'); } catch (eAlert2) {}
      }
    }, true);

    form.addEventListener('click', function (e) {
      if (!ownsMessage()) return;
      try {
        var t = e.target;
        if (!t) return;
        if (t.tagName === 'BUTTON' || t.tagName === 'INPUT') {
          var type = (t.getAttribute('type') || '').toLowerCase();
          if (type === 'submit') syncNow();
        }
      } catch (e0) {}
    }, true);
  }

  function bindEditpostFormGuards(root) {
    if (!isEditPostPage()) return;
    root = root || document;
    if (!root.querySelectorAll) return;

    var forms = root.querySelectorAll('form');
    for (var i = 0; i < forms.length; i++) {
      var form = forms[i];
      var ta = form.querySelector('textarea[name="message"]');
      if (!ta) continue;
      try { bindSubmitSync(form, ta); } catch (e) {}
    }
  }

  function registerPageShowRecovery() {
    if (window.__afAePageShowBound) return;
    window.__afAePageShowBound = true;

    window.addEventListener('pageshow', function (event) {
      var persisted = !!(event && event.persisted);
      if (persisted) return;
      bindEditpostFormGuards(document);
    });
  }


  function normalizeEditorModeValue(mode) {
    mode = asText(mode).toLowerCase().trim();
    if (mode === 'source' || mode === 'partial' || mode === 'full') return mode;
    return '';
  }

  function isRememberModeEnabled() {
    try {
      return Number((CFG && CFG.rememberModeEnabled) ? CFG.rememberModeEnabled : 0) === 1;
    } catch (e) {}
    return false;
  }

  function getWysiwygModeSafe() {
    var mode = normalizeEditorModeValue((CFG && CFG.wysiwygMode) ? CFG.wysiwygMode : '');
    if (mode === 'full' || mode === 'partial') return mode;
    return 'partial';
  }

  function loadRememberedEditorMode() {
    if (!isRememberModeEnabled()) return '';

    try {
      if (!window.localStorage) return '';
      var mode = normalizeEditorModeValue(window.localStorage.getItem(EDITOR_MODE_STORAGE_KEY));
      if (!mode) {
        try { window.localStorage.removeItem(EDITOR_MODE_STORAGE_KEY); } catch (eR) {}
      }
      return mode;
    } catch (e) {
      return '';
    }
  }

  function saveRememberedEditorMode(mode) {
    if (!isRememberModeEnabled()) return;

    mode = normalizeEditorModeValue(mode);
    if (!mode) return;

    try {
      if (!window.localStorage) return;
      window.localStorage.setItem(EDITOR_MODE_STORAGE_KEY, mode);
    } catch (e) {}
  }

  function resolveStartupEditorMode(ta) {
    if (window.afAeResolveEditorMode) return window.afAeResolveEditorMode(ta);
    var remembered = loadRememberedEditorMode();
    if (remembered) return remembered;

    var dem = String((CFG && CFG.defaultEditorMode) ? CFG.defaultEditorMode : 'bbcode').toLowerCase().trim();
    if (dem === 'wysiwyg_full') return 'full';
    if (dem === 'wysiwyg_partial') return 'partial';
    return 'source';
  }

  function detectInstanceEditorMode(inst) {
    if (!inst) return '';

    try {
      if (typeof inst.sourceMode === 'function' && inst.sourceMode()) return 'source';
    } catch (e) {}

    return getWysiwygModeSafe();
  }

  function applyInstanceEditorMode(inst, mode) {
    mode = normalizeEditorModeValue(mode);
    if (!inst || !mode) return;

    try {
      if (mode === 'source') {
        inst.sourceMode(true);
      } else {
        if (CFG) CFG.wysiwygMode = mode;
        inst.sourceMode(false);
      }
    } catch (e) {}
  }

  function bindRememberModeHooks(inst) {
    if (!inst || inst.__afAeRememberModePatched) return;
    inst.__afAeRememberModePatched = true;

    function persistModeAfterChange() {
      var mode = detectInstanceEditorMode(inst);
      if (mode) saveRememberedEditorMode(mode);
    }

    if (typeof inst.toggleSourceMode === 'function') {
      var origToggle = inst.toggleSourceMode;
      inst.toggleSourceMode = function () {
        var out = origToggle.apply(this, arguments);
        persistModeAfterChange();
        return out;
      };
    }

    if (typeof inst.sourceMode === 'function') {
      var origSourceMode = inst.sourceMode;
      inst.sourceMode = function () {
        var out = origSourceMode.apply(this, arguments);
        if (arguments.length > 0) persistModeAfterChange();
        return out;
      };
    }
  }

  function ensurePostKeyInput(form) {
    if (!form || !P.postKey) return;
    try {
      if (form.querySelector('input[name="my_post_key"]')) return;
      var input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'my_post_key';
      input.value = String(P.postKey || '');
      form.appendChild(input);
    } catch (e) {}
  }

  function afAeSafeToggleMode(inst) {
    if (!inst) return;

    inst.toggleSourceMode();
  }

  function initGlobalEditorEnvironment() {
    if (window.__afAeGlobalInitDone) return;
    window.__afAeGlobalInitDone = true;

    var bundle = getToolbarBundle();
    var availableMap = bundle.availableMap;
    var out = bundle.out;

    try { ensureDropdownCommands(out, availableMap); } catch (eD) {}
    try { ensureCustomCommands(); } catch (eC) {}
    try { ensureToggleCommandDefinition(); } catch (eT) {}
    try { afAeBindFormatHelpEsc(); } catch (eFE) {}
    try { ensureMybbTagAliases(); } catch (eTA) {}
    try { afAeEnsureMycodePassthroughBbcode(null); } catch (eM) {}
    try { if (window.afAeWysiwygBbcodes && typeof window.afAeWysiwygBbcodes.init === 'function') window.afAeWysiwygBbcodes.init(null); } catch (eWB) {}
  }

  function initOneTextarea(ta) {
    var existingInstance = ta && window.jQuery && safeGetInstance(window.jQuery(ta));
    if (existingInstance) return true;
    if (ta && ta.__afAeLifecycle === 'initializing') return false;
    if (!isEligibleTextarea(ta)) return false;
    if (isHidden(ta)) return false;

    if (!hasSceditor()) return false;

    var $ = window.jQuery;
    var $ta = $(ta);

    if ($ta.data('sceditor')) return true;
    if (ta.__afAeInited) return true;

    if (typeof ta.__afAeInitialContent === 'undefined') {
      ta.__afAeInitialContent = String(ta.value || '');
    }

    var bundle = getToolbarBundle();
    var out = bundle.out;

    var existing = safeGetInstance($ta);
    if (existing) {
      ta.__afAeInited = true;
      existing.__afAeOwned = true;

      try { bindSubmitSync(ta.form, ta); } catch (e1) {}
      if (isEditPostPage()) debugEditpost('[AE] editor_ready', { textareaName: ta.name || '', existing: true });
      log('AE editor ready', { textareaName: ta.name || '', existing: true });

      try { afAeApplyWysiwygCodeQuoteCss(existing); } catch (e2) {}
      try { afAeApplyWysiwygAtfTheme(existing); } catch (e2a) {}
      try { afAeApplyWysiwygLocalFontsCss(existing); } catch (e2b) {}
      try { bindRememberModeHooks(existing); } catch (e2c) {}
      try { if (window.afAeWysiwygBbcodes && typeof window.afAeWysiwygBbcodes.applyInstance === 'function') window.afAeWysiwygBbcodes.applyInstance(existing); } catch (eW1) {}

      try {
        decorateDropdownButtons(ta, out);
        decorateCustomButtons(ta);
        afAeEnsureFormatHelpEdge(ta);
      } catch (e3) {}

      announceEditorReady(ta, existing);

      return true;
    }

    try {
      // регаем всё ДО создания инстанса
      ensurePostKeyInput(ta.form);

      if (isQuickEditTextarea(ta)) {
        // MyBB writes a measured pixel width inline. SCEditor reads it during
        // construction, so normalize only this verified dynamic surface.
        ta.style.width = '100%';
        ta.style.maxWidth = '100%';
        ta.style.boxSizing = 'border-box';
      }

      var startupMode = ta.__afAeRequestedMode || resolveStartupEditorMode(ta);
      var startInSourceMode = (startupMode === 'source');
      // Configure converters before SCEditor parses the initial message.
      if (!startInSourceMode) CFG.wysiwygMode = startupMode;

      ta.__afAeInitError = null;
      ta.__afAeLifecycle = 'initializing';
      $ta.sceditor({
        format: 'bbcode',
        // The lightweight shell already owns the ONLY visible toolbar.
        // Native SCEditor buttons would create a nested duplicate toolbar.
        toolbar: ta.__afAeShell ? '' : out.toolbar,
        toolbarExclude: ta.__afAeShell ? 'source' : '',
        toolbarContainer: ta.__afAeShell ? document.createElement('div') : null,

        // ВАЖНО: WYSIWYG iframe CSS
        style: (P.sceditorContentCss || P.sceditorCss || ''),

        height: ta.__afAeSurfaceMetrics ? ta.__afAeSurfaceMetrics.height : 180,
        width: '100%',
        resizeEnabled: true,
        resizeWidth: false,
        autoExpand: false,
        startInSourceMode: startInSourceMode
      });

      var inst = safeGetInstance($ta);
      if (inst) {
        ta.__afAeLifecycle = 'initialized';
        ta.__afAeInited = true;
        inst.__afAeOwned = true;
        // Normalize the supported SCEditor APIs once; integrations always
        // resolve the same instance and its actual native surface.
        if (!inst.resizeTo && inst.dimensions) inst.resizeTo = function (width, height) { return inst.dimensions(width, height); };
        if (!inst.getContainer) inst.getContainer = function () { return inst.getContentAreaContainer().parentNode; };
        if (!inst.getSourceEditor) inst.getSourceEditor = function () { return inst.getContainer().querySelector('textarea'); };
        inst.__afAeToolbarSig = asText(out.toolbar);

        try { bindSubmitSync(ta.form, ta); } catch (e4) {}
        if (isEditPostPage()) debugEditpost('[AE] editor_ready', { textareaName: ta.name || '', existing: false });
        log('AE editor ready', { textareaName: ta.name || '', existing: false });

        try { afAeApplyWysiwygCodeQuoteCss(inst); } catch (e5) {}
        try { afAeApplyWysiwygAtfTheme(inst); } catch (e5a) {}
        try {
          var themeFrame = inst.getBody().ownerDocument.defaultView.frameElement;
          themeFrame.addEventListener('load', function () { afAeApplyWysiwygAtfTheme(inst); });
          requestAnimationFrame(function () { afAeApplyWysiwygAtfTheme(inst); });
        } catch (eTheme) {}
        try { afAeApplyWysiwygLocalFontsCss(inst); } catch (e5b) {}
        try { if (window.afAeWysiwygBbcodes && typeof window.afAeWysiwygBbcodes.applyInstance === 'function') window.afAeWysiwygBbcodes.applyInstance(inst); } catch (eW2) {}

        try {
          applyInstanceEditorMode(inst, startupMode);
          bindRememberModeHooks(inst);
        } catch (eDM) {}

        decorateDropdownButtons(ta, out);
        decorateCustomButtons(ta);
        afAeEnsureFormatHelpEdge(ta);

        announceEditorReady(ta, inst);

        return true;
      }

      if (isQuickEditTextarea(ta)) {
        log('[AE] quick-edit instance contract failed', { id: ta.id || '', name: ta.name || '' });
      }
    } catch (e) {
      ta.__afAeLifecycle = 'uninitialized';
      ta.__afAeInitError = e;
      log('[AE] init error', e);
    }

    ta.__afAeLifecycle = 'uninitialized';
    return false;
  }

  function announceEditorReady(ta, inst) {
    if (!ta || ta.__afAeReadyAnnounced) return;
    ta.__afAeReadyAnnounced = true;

    var quickEdit = isQuickEditTextarea(ta);
    var content = quickEdit && ta.closest ? ta.closest('.atf-post__content') : null;
    var form = ta.form || (ta.closest ? ta.closest('form') : null);
    if (content && form) {
      form.classList.add('atf-editor');
      form.classList.add('atf-editor--quick-edit');
      form.classList.add('atf-quick-edit');
      setQuickEditPresentation(ta);
    }

    try {
      document.dispatchEvent(new CustomEvent('af:editor-ready', {
        detail: { textarea: ta, instance: inst || null, quickEdit: quickEdit }
      }));
    } catch (e) {}
  }

  function getEditorSelector() {
    var sel = (CFG && typeof CFG.editorSelector === 'string') ? CFG.editorSelector : '';
    sel = asText(sel).trim();
    return sel;
  }

  function collectTargets(root) {
    var sel = getEditorSelector();
    if (sel) {
      try {
        var normal = Array.prototype.slice.call(root.querySelectorAll(sel));
        var quick = root.querySelectorAll('textarea[id^="quickedit_"][name="value"]');
        for (var i = 0; i < quick.length; i++) {
          if (isQuickEditTextarea(quick[i]) && normal.indexOf(quick[i]) === -1) normal.push(quick[i]);
        }
        return normal;
      } catch (e) {}
    }
    return root.querySelectorAll('textarea');
  }

  function scanAndInit(root) {
    root = root || document;
    if (!root.querySelectorAll) return;

    // querySelectorAll() never includes root itself.  ATF can add or replace
    // its marked textarea dynamically, so initialize that node before
    // scanning its descendants.
    if (root.nodeType === 1 && root.tagName === 'TEXTAREA') {
      var rootSelector = getEditorSelector();
      if (isQuickEditTextarea(root) || !rootSelector || (root.matches && root.matches(rootSelector))) {
        initOneTextarea(root);
      }
    }

    var list = collectTargets(root);
    for (var i = 0; i < list.length; i++) {
      initOneTextarea(list[i]);
    }
  }

  function scanAndDestroyRemoved(root, reason) {
    if (!root || !root.querySelectorAll) return;

    if (root.nodeType === 1 && root.tagName === 'TEXTAREA') {
      destroyTextareaInstance(root, reason);
      return;
    }

    var list = root.querySelectorAll('textarea');
    for (var i = 0; i < list.length; i++) {
      destroyTextareaInstance(list[i], reason);
    }
  }

  function bindDynamicTextareaObserver() {
    if (window.__afAeDynamicObserverBound) return;
    window.__afAeDynamicObserverBound = true;

    if (!window.MutationObserver || !document.body) return;

    var observer = new MutationObserver(function (records) {
      for (var i = 0; i < records.length; i++) {
        var rec = records[i];
        if (!rec) continue;

        // MyBB's jEditable Quick Edit can insert its textarea before assigning
        // quickedit_PID. The lightweight shell watches this id transition too;
        // mirror that contract here so the full editor runtime doesn't miss
        // the field when its id is assigned after the child-list notification.
        if (rec.type === 'attributes') {
          var changed = rec.target;
          if (changed && changed.tagName === 'TEXTAREA'
            && /^quickedit_\d+$/.test(String(changed.id || ''))
            && changed.name === 'value') {
            scanAndInit(changed);
          }
          continue;
        }

        if (rec.addedNodes && rec.addedNodes.length) {
          for (var j = 0; j < rec.addedNodes.length; j++) {
            var added = rec.addedNodes[j];
            if (!added || added.nodeType !== 1) continue;

            if (added.tagName === 'TEXTAREA' || (added.querySelector && added.querySelector('textarea'))) {
              // Inspect only the newly inserted editor surface. SCEditor is
              // already available when this observer is installed, so retry
              // scans (especially scans rooted at document) add no value.
              scanAndInit(added);
            }
          }
        }

        if (rec.removedNodes && rec.removedNodes.length) {
          for (var k = 0; k < rec.removedNodes.length; k++) {
            var removed = rec.removedNodes[k];
            if (!removed || removed.nodeType !== 1) continue;
            scanAndDestroyRemoved(removed, 'dom_removed');
          }
        }
      }
    });

    observer.observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['id']
    });
  }

  // Preserve the source spelling until WYSIWYG actually changes it. Native
  // serializers otherwise normalize untouched tags/newlines during Submit.
  function preserveInitialSource(ta, inst, source) {
    if (!inst || inst.__afAeInitialSourceWrapped || typeof inst.val !== 'function') return;
    var nativeVal = inst.val;
    var baseline = String(nativeVal.call(inst) || '');
    var pristine = true;
    inst.__afAeInitialSourceWrapped = true;
    inst.val = function () {
      if (arguments.length) { pristine = false; return nativeVal.apply(this, arguments); }
      var value = nativeVal.call(this);
      if (pristine && String(value || '') === baseline) return source;
      pristine = false;
      return value;
    };
    ta.value = source;
  }

  // The source shell owns discovery and lifecycle. This runtime is capability-only.
  window.afAdvancedEditorWysiwyg = {
    init: function (ta) {
      initGlobalEditorEnvironment();
      var existing = safeGetInstance(window.jQuery(ta));
      if (existing) return true;
      if (ta.__afAeLifecycle === 'initializing') return false;
      var source = String(ta.value || '');
      var ready = initOneTextarea(ta);
      if (ready) preserveInitialSource(ta, safeGetInstance(window.jQuery(ta)), source);
      return ready;
    },
    destroy: destroyTextareaInstance
  };
})();
