(function () {
  'use strict';

  if (window.__afCharactersheetsInit) return;
  window.__afCharactersheetsInit = true;

  function onReady(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn, { once: true });
    } else {
      fn();
    }
  }


  function normalizeActionUrl(url) {
    var raw = String(url || '');
    if (!raw) return 'charactersheets.php';

    var parts = raw.split('?');
    var path = parts[0] || '';
    var query = parts[1] || '';
    var params = new URLSearchParams(query);
    var action = params.get('action') || '';

    if (/misc\.php$/i.test(path) || path === '') {
      if (action === 'af_charactersheet') {
        params.delete('action');
        path = 'charactersheets.php';
      } else if (action === 'af_charactersheets') {
        params.set('action', 'list');
        path = 'charactersheets.php';
      } else if (action === 'af_charactersheet_api') {
        params.set('action', 'api');
        path = 'charactersheets.php';
      } else if (action === 'cs_modal_profile') {
        params.set('action', 'profile');
        path = 'charactersheets.php';
      } else if (action === 'cs_modal_application') {
        params.set('action', 'application');
        path = 'charactersheets.php';
      }
    }

    if (/charactersheets\.php$/i.test(path)) {
      return path + (params.toString() ? ('?' + params.toString()) : '');
    }

    return raw;
  }

  function pinSheetFrameLayout(modalRoot, frame) {
    if (!modalRoot || !frame) return;
    var dialog = modalRoot.querySelector('.af-cs-modal__dialog');
    var body = modalRoot.querySelector('.af-cs-modal__body');
    if (!dialog || !body) return;

    modalRoot.classList.add('af-cs-modal--sheet-frame');
    dialog.style.position = 'relative';
    dialog.style.overflow = 'visible';

    var close = dialog.querySelector('.af-cs-modal__close');
    if (close) {
      close.style.position = 'absolute';
      close.style.top = '0';
      close.style.right = '0';
      close.style.margin = '0';
      close.style.transform = 'translate(50%, -50%)';
      close.style.zIndex = '5';
    }

    body.style.position = 'absolute';
    body.style.inset = '0';
    body.style.width = 'auto';
    body.style.height = 'auto';
    body.style.minHeight = '0';
    body.style.overflow = 'hidden';

    frame.style.position = 'absolute';
    frame.style.inset = '0';
    frame.style.display = 'block';
    frame.style.width = '100%';
    frame.style.height = '100%';
    frame.style.minHeight = '100%';
    frame.style.maxHeight = 'none';
    frame.style.border = '0';
  }

  function getModalParts(modal, frame, loader) {
    if (!frame.__afcsLoaderBound) {
      frame.addEventListener('load', function () {
        loader.hidden = true;
      });
      frame.__afcsLoaderBound = true;
    }

    return { modal: modal, frame: frame, loader: loader };
  }

  function ensureModal() {
    var modal = document.querySelector('[data-afcs-modal]');
    if (modal) {
      var frame = modal.querySelector('[data-afcs-frame]');
      var loader = modal.querySelector('[data-afcs-loader]');
      var body = modal.querySelector('.af-cs-modal__body');

      if (frame && !loader && body) {
        loader = document.createElement('div');
        loader.className = 'af-cs-modal__loader';
        loader.setAttribute('data-afcs-loader', '1');
        loader.setAttribute('role', 'status');
        loader.setAttribute('aria-live', 'polite');
        loader.innerHTML =
          '<span class="af-cs-modal__spinner" aria-hidden="true"></span>' +
          '<span>Загрузка листа персонажа…</span>';
        body.appendChild(loader);
      }

      if (frame && loader) {
        pinSheetFrameLayout(modal, frame);
        return getModalParts(modal, frame, loader);
      }
    }

    var wrap = document.createElement('div');
    wrap.setAttribute('data-afcs-modal', '1');
    wrap.setAttribute('data-af-modal-kind', 'sheet');
    wrap.setAttribute('data-af-apui-modal-kind', 'sheet');
    wrap.className = 'af-cs-modal';

    wrap.innerHTML =
      '<div class="af-cs-modal__backdrop" data-afcs-close="1"></div>' +
      '<div class="af-cs-modal__dialog" role="dialog" aria-modal="true">' +
        '<button type="button" class="af-cs-modal__close" data-afcs-close="1" aria-label="Закрыть">×</button>' +
        '<div class="af-cs-modal__body">' +
          '<iframe class="af-cs-modal__frame" data-afcs-frame="1" src="" loading="lazy"></iframe>' +
          '<div class="af-cs-modal__loader" data-afcs-loader="1" role="status" aria-live="polite">' +
            '<span class="af-cs-modal__spinner" aria-hidden="true"></span>' +
            '<span>Загрузка листа персонажа…</span>' +
          '</div>' +
        '</div>' +
      '</div>';

    (window.AFModalHost ? window.AFModalHost.mount(wrap) : document.body.appendChild(wrap));

    var frame = wrap.querySelector('[data-afcs-frame]');
    var loader = wrap.querySelector('[data-afcs-loader]');
    pinSheetFrameLayout(wrap, frame);
    return getModalParts(wrap, frame, loader);
  }

  function closeModal() {
    var m = document.querySelector('[data-afcs-modal]');
    if (!m) return;

    m.classList.remove('is-open');

    var f = m.querySelector('[data-afcs-frame]');
    if (f) f.removeAttribute('src');
  }

  function openModal(url) {
    if (!url) return;

    var loadUrl = normalizeActionUrl(url);
    if (/action=af_charactersheet_api|action=cs_.*_ajax/i.test(loadUrl)) {
      return;
    }

    var mf = ensureModal();

    loadUrl = loadUrl.replace(/([?&])ajax=1(?:&|$)/i, '$1');
    loadUrl = loadUrl.replace(/[?&]$/, '');

    if (!/(?:[?&])embed=1(?:[&#]|$)/i.test(loadUrl)) {
      loadUrl += (loadUrl.indexOf('?') === -1 ? '?' : '&') + 'embed=1';
    }

    mf.loader.hidden = false;
    mf.frame.setAttribute('src', loadUrl);
    mf.modal.classList.add('is-open');
  }

  document.addEventListener('click', function (event) {
    if (event.target.closest('[data-afcs-close]')) {
      event.preventDefault();
      closeModal();
      return;
    }

    var opener = event.target.closest('[data-afcs-open="1"]');
    if (opener) {
      event.preventDefault();
      event.stopPropagation();
      if (typeof event.stopImmediatePropagation === 'function') event.stopImmediatePropagation();

      var url =
        opener.getAttribute('data-afcs-sheet') ||
        opener.getAttribute('href') ||
        '';

      if (!url) {
        var slug = opener.getAttribute('data-slug') || '';
        if (slug) {
          url = normalizeActionUrl('charactersheets.php?slug=' + encodeURIComponent(slug));
        }
      }

      if (url) openModal(url);
      return;
    }

    var trigger = event.target.closest('[data-afcs-sheet]');
    if (trigger) {
      var tUrl = trigger.getAttribute('data-afcs-sheet');
      if (tUrl && String(tUrl).trim() !== '') {
        event.preventDefault();
        event.stopPropagation();
        if (typeof event.stopImmediatePropagation === 'function') event.stopImmediatePropagation();
        openModal(tUrl);
      }
    }
  }, true);

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    closeModal();
    document.querySelectorAll('[data-afcs-attr-confirm-modal].is-open').forEach(function (node) {
      node.classList.remove('is-open');
    });
  });

  onReady(function () {
    function findTabsRoot(btn) {
      var root = btn.closest('[data-afcs-tabs]');
      if (root) return root;

      root = btn.closest('.af-cs-tabs');
      if (root) return root;

      root = btn.closest('[data-afcs-sheet]');
      if (root) return root;

      return document;
    }

    function activateTabInRoot(root, name) {
      if (!name) return;

      var buttons = root.querySelectorAll('[data-afcs-tab]');
      var panels = root.querySelectorAll('[data-afcs-tab-content]');

      if (!panels.length) {
        var wider = root.closest('.af-cs-tabs') || root;
        panels = wider.querySelectorAll('[data-afcs-tab-content]');
        buttons = wider.querySelectorAll('[data-afcs-tab]');
        root = wider;
      }

      buttons.forEach(function (b) {
        b.classList.toggle('is-active', b.getAttribute('data-afcs-tab') === name);
      });
      panels.forEach(function (p) {
        p.classList.toggle('is-active', p.getAttribute('data-afcs-tab-content') === name);
      });
      var panel = root.querySelector('[data-afcs-tab-content="' + name + '"]');
      if (panel && panel.hasAttribute('data-afcs-lazy')) loadLazyTab(panel, root, name);
    }

    function loadLazyTab(panel, tabsRoot, name) {
      if (panel.dataset.afcsLoaded === '1' || panel.dataset.afcsLoading === '1') return;
      var sheet = panel.closest('[data-afcs-sheet]');
      var base = sheet ? sheet.getAttribute('data-afcs-tab-url') : '';
      if (!base) return;
      panel.dataset.afcsLoading = '1';
      panel.innerHTML = '<div class="af-cs-muted" role="status">Загрузка…</div>';
      var normalizedName = String(name || '').replace(/^arpg-/, '');
      var arsenalUrl = sheet && sheet.getAttribute('data-afcs-arsenal-url');
      var url = new URL(normalizedName === 'arsenal' && arsenalUrl ? arsenalUrl : base, document.baseURI);
      if (normalizedName !== 'arsenal' || !arsenalUrl) {
        url.searchParams.set('tab', name);
        url.searchParams.set('ajax', '1');
      }
      panel.setAttribute('aria-busy', 'true');
      fetch(url.toString(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (response) {
          if (!response.ok) throw new Error('HTTP ' + response.status);
          return response.text();
        })
        .then(function (html) {
          if (!html.trim()) throw new Error('Empty fragment');
          panel.innerHTML = html;
          panel.dataset.afcsLoaded = '1';
          if (window.AFAdvancedInventoryInit) window.AFAdvancedInventoryInit(panel);
        })
        .catch(function () {
          panel.innerHTML = '<div class="af-cs-muted">Не удалось загрузить раздел. <button type="button" data-afcs-retry="1">Повторить</button></div>';
        })
        .finally(function () {
          delete panel.dataset.afcsLoading;
          panel.removeAttribute('aria-busy');
        });
    }

    document.addEventListener('click', function (event) {
      var tabBtn = event.target.closest('[data-afcs-tab]');
      var tabLink = event.target.closest('[data-afcs-tab-link]');
      if (tabLink) {
        event.preventDefault();
        var desired = tabLink.getAttribute('data-afcs-tab-link') || 'arsenal';
        var sheetRoot = tabLink.closest('[data-afcs-sheet]');
        var button = sheetRoot && (sheetRoot.querySelector('[data-afcs-tab="' + desired + '"]') || sheetRoot.querySelector('[data-afcs-tab="arpg-' + desired + '"]'));
        if (button) {
          var tabRoot = findTabsRoot(button);
          activateTabInRoot(tabRoot, button.getAttribute('data-afcs-tab'));
        }
        return;
      }
      if (!tabBtn) {
        var retry = event.target.closest('[data-afcs-retry]');
        if (retry) {
          var lazyPanel = retry.closest('[data-afcs-tab-content]');
          if (lazyPanel) loadLazyTab(lazyPanel, findTabsRoot(lazyPanel), lazyPanel.getAttribute('data-afcs-tab-content'));
        }
        return;
      }

      event.preventDefault();

      var name = tabBtn.getAttribute('data-afcs-tab');
      var root = findTabsRoot(tabBtn);
      activateTabInRoot(root, name);
    });

    document.addEventListener('afcs:equipment-changed', function (event) {
      var sheet = event.target && event.target.closest ? event.target.closest('[data-afcs-sheet]') : null;
      if (!sheet) return;
      var base = sheet.getAttribute('data-afcs-tab-url') || '';
      if (!base) return;
      var loadedEquipment = sheet.querySelector('[data-afcs-tab-content="equipment"][data-afcs-loaded="1"], [data-afcs-tab-content="arpg-equipment"][data-afcs-loaded="1"]');
      var mainTarget = sheet.getAttribute('data-afcs-render-profile') === 'arpg' ? sheet.querySelector('[data-afcs-main-refresh]') : null;
      [loadedEquipment, mainTarget].filter(Boolean).forEach(function (target) {
        var url = new URL(base, document.baseURI);
        url.searchParams.set('tab', target.getAttribute('data-afcs-tab-content'));
        url.searchParams.set('ajax', '1');
        fetch(url.toString(), { credentials: 'same-origin' }).then(function (response) {
          if (!response.ok) throw new Error('refresh failed');
          return response.text();
        }).then(function (html) {
          target.innerHTML = html;
          if (window.AFAdvancedInventoryInit) window.AFAdvancedInventoryInit(target);
        }).catch(function () {});
      });
    });

    (function initCatalog() {
      var catalog = document.querySelector('[data-afcs-catalog]');
      if (!catalog) return;

      var searchInput = document.querySelector('[data-afcs-search]');
      var filterRace = document.querySelector('[data-afcs-filter="race"]');
      var filterClass = document.querySelector('[data-afcs-filter="class"]');
      var filterTheme = document.querySelector('[data-afcs-filter="theme"]');
      var cards = Array.prototype.slice.call(catalog.querySelectorAll('[data-afcs-card]'));

      function normalize(value) { return (value || '').toLowerCase(); }

      function collectOptions(select, key) {
        var values = {};
        cards.forEach(function (card) {
          var val = (card.getAttribute('data-' + key) || '').trim();
          if (val) values[val] = true;
        });
        Object.keys(values).sort().forEach(function (val) {
          var option = document.createElement('option');
          option.value = val;
          option.textContent = val;
          select.appendChild(option);
        });
      }

      if (filterRace) collectOptions(filterRace, 'race');
      if (filterClass) collectOptions(filterClass, 'class');
      if (filterTheme) collectOptions(filterTheme, 'theme');

      function applyFilters() {
        var query = normalize(searchInput ? searchInput.value : '');
        var race = normalize(filterRace ? filterRace.value : '');
        var klass = normalize(filterClass ? filterClass.value : '');
        var theme = normalize(filterTheme ? filterTheme.value : '');

        cards.forEach(function (card) {
          var name = normalize(card.getAttribute('data-name'));
          var cardRace = normalize(card.getAttribute('data-race'));
          var cardClass = normalize(card.getAttribute('data-class'));
          var cardTheme = normalize(card.getAttribute('data-theme'));

          var matches = true;
          if (query && name.indexOf(query) === -1) matches = false;
          if (race && cardRace !== race) matches = false;
          if (klass && cardClass !== klass) matches = false;
          if (theme && cardTheme !== theme) matches = false;

          card.style.display = matches ? '' : 'none';
        });
      }

      if (searchInput) searchInput.addEventListener('input', applyFilters);
      [filterRace, filterClass, filterTheme].forEach(function (select) {
        if (select) select.addEventListener('change', applyFilters);
      });
    })();

    (function initStatHelp() {
      var active = null;
      var pinned = false;
      var nextId = 0;

      function close() {
        if (!active) return;
        active.setAttribute('aria-expanded', 'false');
        active.removeAttribute('aria-describedby');
        active.nextElementSibling.hidden = true;
        active = null;
        pinned = false;
      }

      function show(button, keepOpen) {
        if (active !== button) close();
        active = button;
        pinned = keepOpen;
        var popup = button.nextElementSibling;
        if (!popup.id) popup.id = 'af-cs-stat-source-' + (++nextId);
        button.setAttribute('aria-controls', popup.id);
        button.setAttribute('aria-describedby', popup.id);
        button.setAttribute('aria-expanded', 'true');
        popup.hidden = false;
      }

      document.addEventListener('pointerover', function (event) {
        if (active && !active.isConnected) close();
        if (event.pointerType !== 'mouse' || pinned) return;
        var button = event.target.closest('[data-afcs-stat-help]');
        if (button && button !== active && !button.contains(event.relatedTarget)) show(button, false);
      });

      document.addEventListener('pointerout', function (event) {
        if (event.pointerType !== 'mouse' || !active || pinned) return;
        var row = active.closest('.af-cs-arpg-stat-row');
        if (row.contains(event.target) && !row.contains(event.relatedTarget)) close();
      });

      document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-afcs-stat-help]');
        if (button) {
          if (active === button && pinned) close();
          else show(button, true);
        } else if (active && !active.parentElement.contains(event.target)) {
          close();
        }
      });

      document.addEventListener('focusout', function (event) {
        if (active && event.target === active) close();
      });

      document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !active || !active.isConnected) return;
        close();
        event.preventDefault();
        event.stopPropagation();
      }, true);
    })();

    (function initSheet() {
      var sheet = document.querySelector('[data-afcs-sheet]');
      if (!sheet) return;

      var sheetId = sheet.getAttribute('data-afcs-sheet-id');
      var postKey = sheet.getAttribute('data-afcs-post-key');

      function ensureInlineErrorNode() {
        var node = sheet.querySelector('[data-afcs-error]') || sheet.querySelector('[data-afcs-inline-error]');
        if (node) return node;
        node = document.createElement('div');
        node.className = 'af-cs-inline-error';
        node.setAttribute('data-afcs-error', '1');
        sheet.insertBefore(node, sheet.firstChild);
        return node;
      }

      function showInlineError(message) {
        var node = ensureInlineErrorNode();
        node.textContent = String(message || 'Ошибка запроса');
        node.hidden = false;
      }

      function clearInlineError() {
        var node = sheet.querySelector('[data-afcs-error]') || sheet.querySelector('[data-afcs-inline-error]');
        if (!node) return;
        node.textContent = '';
        node.hidden = true;
      }

      function showToast(message) {
        var node = sheet.querySelector('[data-afcs-toast]');
        if (!node) return;
        node.textContent = String(message || 'Готово');
        node.hidden = false;
        if (node.__afHideTimer) {
          clearTimeout(node.__afHideTimer);
        }
        node.__afHideTimer = setTimeout(function () {
          node.hidden = true;
          node.textContent = '';
        }, 1800);
      }

      function responseError(payload, fallback) {
        if (!payload || typeof payload !== 'object') return fallback || 'Ошибка запроса';
        var raw = payload.errors || payload.error || payload.message || fallback || 'Ошибка запроса';
        if (raw && typeof raw === 'object') {
          raw = raw.message || raw.code || fallback || 'Ошибка запроса';
        }
        if (Array.isArray(raw)) return raw.join(', ');
        return String(raw);
      }

      function isErrorPayload(payload) {
        if (!payload || typeof payload !== 'object') return true;
        if (payload.success === false) return true;
        if (Object.prototype.hasOwnProperty.call(payload, 'ok') && payload.ok === false) return true;
        return false;
      }

      function getInt(val, def) {
        var n = parseInt(String(val || ''), 10);
        return isNaN(n) ? (def || 0) : n;
      }

      function afCsAjax(action, payload) {
        if (!sheetId || !postKey) {
          showInlineError('sheet_id/my_post_key missing in DOM');
          return Promise.reject(new Error('sheet_id/my_post_key missing in DOM'));
        }

        payload = payload || {};
        payload.do = action;
        payload.sheet_id = sheetId;
        payload.my_post_key = postKey;
        payload.ajax = 1;

        var data = new FormData();
        Object.keys(payload).forEach(function (key) {
          var value = payload[key];
          if (typeof value === 'object' && value !== null) {
            Object.keys(value).forEach(function (sub) {
              data.append(key + '[' + sub + ']', value[sub]);
            });
            return;
          }
          data.append(key, value);
        });

        return fetch(normalizeActionUrl('charactersheets.php?action=api&ajax=1'), {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: data
        }).then(function (resp) {
          return resp.text().then(function (rawText) {
            var payloadObj = null;
            var normalizedText = String(rawText || '').replace(/^\uFEFF/, '').trim();
            try {
              payloadObj = JSON.parse(normalizedText);
            } catch (parseError) {
              var sample = String(rawText || '').slice(0, 600);
              console.error('[AF CS] JSON parse failed for action:', action, 'status:', resp.status, 'content-type:', resp.headers.get('content-type'), 'raw:', sample);
              throw new Error('Некорректный ответ сервера');
            }

            var normalizedPayload = handleAjaxResponse(resp, payloadObj);
            if (normalizedPayload && typeof normalizedPayload.payload === 'object' && normalizedPayload.payload !== null) {
              return Object.assign({}, normalizedPayload, normalizedPayload.payload);
            }
            return normalizedPayload;
          });
        }).catch(function (error) {
          showInlineError(error && error.message ? error.message : 'Ошибка запроса');
          console.error('[AF CS] Request failed:', error);
          throw error;
        });
      }

      function handleAjaxResponse(resp, payloadObj) {
        if (!payloadObj || typeof payloadObj !== 'object') {
          throw new Error('Некорректный ответ сервера');
        }

        if (!resp.ok || isErrorPayload(payloadObj)) {
          throw new Error(responseError(payloadObj, 'HTTP ' + resp.status));
        }

        return payloadObj;
      }

      function escapeHtml(s) {
        return String(s || '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#039;');
      }

      function buildCompactAttributes(attrsRoot) {
        var compact = attrsRoot.querySelector('[data-afcs-attr-compact]');
        if (!compact) return;

        var cards = attrsRoot.querySelectorAll('.af-cs-attr-card');
        var html = '';

        cards.forEach(function (card) {
          var labelEl = card.querySelector('.af-cs-attr-label');
          var valueEl = card.querySelector('.af-cs-attr-final');

          var label = labelEl ? labelEl.textContent.trim() : '';
          var value = valueEl ? valueEl.textContent.trim() : '0';

          if (!label) return;

          html +=
            '<div class="af-cs-attr-compact__cell">' +
              '<div class="af-cs-attr-compact__label">' + escapeHtml(label) + '</div>' +
              '<div class="af-cs-attr-compact__value">' + escapeHtml(value) + '</div>' +
            '</div>';
        });

        compact.innerHTML = html;
      }

      // ====== NEW: инъекция степперов +/- для атрибутов ======
      function ensureAttrSteppers(attrsRoot) {
        if (!attrsRoot) return;

        var canEdit = String(attrsRoot.getAttribute('data-afcs-can-edit') || '0') === '1';
        var isEditing = attrsRoot.classList.contains('is-editing');

        // Плюсы/минусы показываем только когда можно редактировать и включен режим редактирования
        var shouldShow = canEdit && isEditing;

        var inputs = attrsRoot.querySelectorAll('input[data-afcs-attr-input]');
        inputs.forEach(function (input) {
          var key = input.getAttribute('data-afcs-attr-input');
          if (!key) return;

          // уже создано
          if (input.__afStepperMade) {
            // только переключаем видимость в зависимости от режима
            if (input.__afStepperEl) {
              input.__afStepperEl.hidden = !shouldShow;
            }
            // сам input всегда прячем, чтобы не было "стрелочек" как на скрине 2
            input.style.display = 'none';
            return;
          }

          // создаем UI
          var stepper = document.createElement('div');
          stepper.className = 'af-cs-attr-stepper';
          stepper.setAttribute('data-afcs-attr-stepper', key);
          stepper.hidden = !shouldShow;

          stepper.innerHTML =
            '<button type="button" class="af-cs-attr-stepper__btn is-minus" data-afcs-attr-change="1" data-key="' + escapeHtml(key) + '" data-delta="-1" aria-label="Уменьшить">−</button>' +
            '<div class="af-cs-attr-stepper__value" data-afcs-attr-alloc="' + escapeHtml(key) + '">0</div>' +
            '<button type="button" class="af-cs-attr-stepper__btn is-plus" data-afcs-attr-change="1" data-key="' + escapeHtml(key) + '" data-delta="1" aria-label="Увеличить">+</button>';

          // прячем инпут (чтобы не было стандартных стрелок)
          input.style.display = 'none';

          // вставляем сразу после input (в той же карточке)
          if (input.parentNode) {
            input.parentNode.insertBefore(stepper, input.nextSibling);
          }

          input.__afStepperMade = true;
          input.__afStepperEl = stepper;

          // первичная синхронизация
          var v = getInt(input.value, 0);
          var valEl = stepper.querySelector('[data-afcs-attr-alloc="' + key + '"]');
          if (valEl) valEl.textContent = String(v);
        });
      }

      function syncAttrRowUI(key) {
        var input = sheet.querySelector('[data-afcs-attr-input="' + key + '"]');
        if (!input) return;

        var v = getInt(input.value, 0);
        if (v < 0) v = 0;
        input.value = String(v);

        var alloc = sheet.querySelector('[data-afcs-attr-alloc="' + key + '"]');
        if (alloc) alloc.textContent = String(v);
      }

      function updatePool() {
        var poolContainer = sheet.querySelector('[data-afcs-pool-max]');
        if (!poolContainer) return;

        var poolMax = getInt(poolContainer.getAttribute('data-afcs-pool-max'), 0);

        var inputs = sheet.querySelectorAll('[data-afcs-attr-input]');
        var spent = 0;
        inputs.forEach(function (input) {
          spent += getInt(input.value, 0);
        });

        var remaining = poolMax - spent;

        var spentEl = sheet.querySelector('[data-afcs-pool-spent]');
        var remainingEl = sheet.querySelector('[data-afcs-pool-remaining]');
        if (spentEl) spentEl.textContent = String(spent);
        if (remainingEl) remainingEl.textContent = String(remaining);

        var warning = sheet.querySelector('[data-afcs-pool-warning]');
        if (warning) warning.hidden = remaining >= 0;

        var saveButton = sheet.querySelector('[data-afcs-save-attributes]');
        if (saveButton) saveButton.disabled = remaining < 0;

        // Блокируем/разблокируем +/− у атрибутов
        var plusBtns = sheet.querySelectorAll('[data-afcs-attr-change][data-delta="1"]');
        plusBtns.forEach(function (btn) {
          btn.disabled = remaining <= 0;
        });

        var minusBtns = sheet.querySelectorAll('[data-afcs-attr-change][data-delta="-1"]');
        minusBtns.forEach(function (btn) {
          var key = btn.getAttribute('data-key') || '';
          if (!key) return;
          var input = sheet.querySelector('[data-afcs-attr-input="' + key + '"]');
          var v = input ? getInt(input.value, 0) : 0;
          btn.disabled = v <= 0;
        });
      }

      function initAttributesUI() {
        var attrsRoot = sheet.querySelector('[data-afcs-attrs]');
        if (!attrsRoot) return;

        var canEdit = String(attrsRoot.getAttribute('data-afcs-can-edit') || '0') === '1';

        var gear = attrsRoot.querySelector('[data-afcs-attrs-toggle]');
        if (!gear) {
          buildCompactAttributes(attrsRoot);
          return;
        }

        buildCompactAttributes(attrsRoot);

        if (!canEdit) {
          attrsRoot.classList.remove('is-editing');
          gear.classList.remove('is-active');
          // даже в read-only режиме прячем стандартные инпуты (если они вдруг попали)
          ensureAttrSteppers(attrsRoot);
          updatePool();
          return;
        }

        var key = 'afcs_attr_edit_' + String(sheetId || '');
        var saved = null;
        try { saved = localStorage.getItem(key); } catch (e) {}

        var isEditing = saved === '1';
        attrsRoot.classList.toggle('is-editing', isEditing);
        gear.classList.toggle('is-active', isEditing);

        // NEW: в режиме редактирования инжектим +/- и прячем number input
        ensureAttrSteppers(attrsRoot);

        // Синк визуальных alloc из скрытых input
        var allInputs = sheet.querySelectorAll('[data-afcs-attr-input]');
        allInputs.forEach(function (inp) {
          var k = inp.getAttribute('data-afcs-attr-input');
          if (k) syncAttrRowUI(k);
        });

        if (!gear.__afBound) {
          gear.__afBound = true;
          gear.addEventListener('click', function (e) {
            e.preventDefault();
            var now = !attrsRoot.classList.contains('is-editing');
            attrsRoot.classList.toggle('is-editing', now);
            gear.classList.toggle('is-active', now);

            try { localStorage.setItem(key, now ? '1' : '0'); } catch (e2) {}

            // NEW: показать/скрыть степперы
            ensureAttrSteppers(attrsRoot);

            if (now) updatePool();
          });
        }
      }

      function applyViewUpdate(payload) {
        var previousEquipmentFilter = 'all';
        var previousEquipmentRoot = sheet.querySelector('[data-afcs-equipment-root]');
        if (previousEquipmentRoot) {
          previousEquipmentFilter = String(previousEquipmentRoot.getAttribute('data-afcs-equipment-active-filter') || 'all');
        } else if (sheet.getAttribute('data-afcs-equipment-active-filter')) {
          previousEquipmentFilter = String(sheet.getAttribute('data-afcs-equipment-active-filter') || 'all');
        }

        var skillCatalogWasOpen = false;
        var currentCatalogPanel = sheet.querySelector('[data-afcs-skill-catalog-panel]');
        if (currentCatalogPanel && !currentCatalogPanel.hidden) {
          skillCatalogWasOpen = true;
        }

        if (payload.attributes_html) {
          var block = sheet.querySelector('[data-afcs-block="attributes"]');
          if (block) block.innerHTML = payload.attributes_html;
        }
        if (payload.skills_html) {
          var skillsBlock = sheet.querySelector('[data-afcs-block="skills"]');
          if (skillsBlock) {
            skillsBlock.innerHTML = payload.skills_html;
            if (skillCatalogWasOpen) {
              var nextCatalogPanel = sheet.querySelector('[data-afcs-skill-catalog-panel]');
              if (nextCatalogPanel) {
                nextCatalogPanel.hidden = false;
              }
            }
          }
        }
        if (payload.knowledge_html) {
          var knowledgeBlock = sheet.querySelector('[data-afcs-block="knowledge"]');
          if (knowledgeBlock) knowledgeBlock.innerHTML = payload.knowledge_html;
        }
        if (payload.progress_html) {
          var blockProgress = sheet.querySelector('[data-afcs-block="progress"]');
          if (blockProgress) blockProgress.innerHTML = payload.progress_html;
        }
        if (payload.abilities_html) {
          var abilitiesBlock = sheet.querySelector('[data-afcs-block="abilities"]');
          if (abilitiesBlock) abilitiesBlock.innerHTML = payload.abilities_html;
        }
        if (payload.augmentations_html) {
          var augmentsBlock = sheet.querySelector('[data-afcs-block="augmentations"]');
          if (augmentsBlock) augmentsBlock.innerHTML = payload.augmentations_html;
        }
        if (payload.equipment_html) {
          var equipmentBlock = sheet.querySelector('[data-afcs-block="equipment"]');
          if (equipmentBlock) {
            equipmentBlock.innerHTML = payload.equipment_html;
            var nextEquipmentRoot = equipmentBlock.querySelector('[data-afcs-equipment-root]');
            if (nextEquipmentRoot) {
              nextEquipmentRoot.setAttribute('data-afcs-equipment-active-filter', previousEquipmentFilter);
            }
          }
        }
        if (payload.mechanics_html) {
          var mechanicsBlock = sheet.querySelector('[data-afcs-block="mechanics"]');
          if (mechanicsBlock) mechanicsBlock.innerHTML = payload.mechanics_html;
        }
        if (payload.view) {
          var levelValue = sheet.querySelector('[data-afcs-level-value]');
          var levelExp = sheet.querySelector('[data-afcs-level-exp]');
          var levelBar = sheet.querySelector('[data-afcs-level-bar]');
          if (levelValue) levelValue.textContent = payload.view.level;
          if (levelExp) levelExp.textContent = payload.view.level_exp_label;
          if (levelBar) levelBar.style.width = payload.view.level_percent + '%';
        }

        updatePool();
        initAttributesUI();
        initAbilitiesUI();
        initAugmentationUI();
        initEquipmentPreviewUI();
        initArpgUI();
      }

      function initAbilitiesUI() {
        var abilitiesBlock = sheet.querySelector('[data-afcs-block="abilities"]');
        if (!abilitiesBlock) return;
        var root = abilitiesBlock.querySelector('[data-afcs-abilities-root]');
        if (!root) return;
        var listItems = root.querySelectorAll('[data-item-select]');
        var previews = root.querySelectorAll('[data-preview-item]');
        if (!listItems.length || !previews.length) return;

        function setActive(itemId) {
          var normalizedId = String(itemId || '');
          listItems.forEach(function (item) {
            var isCurrent = String(item.getAttribute('data-item-id') || '') === normalizedId;
            item.classList.toggle('is-selected', isCurrent);
            item.setAttribute('aria-pressed', isCurrent ? 'true' : 'false');
          });
          previews.forEach(function (preview) {
            var isCurrent = String(preview.getAttribute('data-preview-item') || '') === normalizedId;
            preview.classList.toggle('is-active', isCurrent);
            preview.hidden = !isCurrent;
          });
        }

        var firstActive = root.querySelector('[data-item-select].is-selected') || listItems[0];
        if (firstActive) {
          setActive(firstActive.getAttribute('data-item-id') || '');
        }

        listItems.forEach(function (item) {
          if (item.__afCsAbilitiesBound) return;
          item.__afCsAbilitiesBound = true;
          item.addEventListener('click', function () {
            setActive(item.getAttribute('data-item-id') || '');
          });
        });
      }

      function initEquipmentPreviewUI() {
        var equipmentBlock = sheet.querySelector('[data-afcs-block="equipment"]');
        if (!equipmentBlock) return;
        var root = equipmentBlock.querySelector('[data-afcs-equipment-root]');
        if (!root) return;
        var canEdit = root.getAttribute('data-afcs-equipment-can-edit') === '1';
        var editToggle = equipmentBlock.querySelector('[data-afcs-equipment-edit-toggle]');
        var editSection = equipmentBlock.querySelector('[data-afcs-equipment-edit-section]');
        var saveBtn = equipmentBlock.querySelector('[data-afcs-equipment-edit-save]');
        var cancelBtn = equipmentBlock.querySelector('[data-afcs-equipment-edit-cancel]');
        var filters = equipmentBlock.querySelectorAll('[data-afcs-equipment-filter]');
        var infoPreview = equipmentBlock.querySelector('[data-afcs-equipment-info-preview]');

        var editModeStorageKey = 'afcs_equipment_edit_' + String(sheetId || '');
        var isEditMode = false;
        var selected = { type: 'slot', slot: '' };

        function normalizeEquipmentFilter(value) {
          var raw = String(value || '').toLowerCase().trim();
          var allowedCodes = ['all', 'armor', 'weapon', 'ammo', 'consumable', 'gear'];
          return allowedCodes.indexOf(raw) !== -1 ? raw : 'all';
        }

        function readItems() {
          var map = {};
          equipmentBlock.querySelectorAll('[data-afcs-equipment-card]').forEach(function (card) {
            var meta = card.querySelector('[data-afcs-equipment-card-meta]') || card;
            var itemId = String(card.getAttribute('data-afcs-equipment-item-id') || '');
            if (!itemId) return;
            map[itemId] = {
              id: itemId,
              title: meta.getAttribute('data-afcs-equipment-popover-title') || 'Предмет',
              desc: meta.getAttribute('data-afcs-equipment-popover-desc') || '',
              stats: meta.getAttribute('data-afcs-equipment-popover-stats') || '',
              icon: meta.getAttribute('data-afcs-equipment-popover-icon') || '',
              kind: card.getAttribute('data-afcs-equipment-filter-kind') || 'gear',
              defaultSlot: card.getAttribute('data-afcs-equipment-default-slot') || meta.getAttribute('data-afcs-equipment-default-slot') || '',
              candidateSlots: String(card.getAttribute('data-afcs-equipment-candidate-slots') || '').split(',').map(function (v) { return v.trim(); }).filter(Boolean)
            };
          });
          return map;
        }

        function enrichItemsFromSlots(map) {
          equipmentBlock.querySelectorAll('[data-afcs-equipment-slot-dot]').forEach(function (slotNode) {
            var slotCode = String(slotNode.getAttribute('data-afcs-equipment-slot') || '');
            var itemId = String(slotNode.getAttribute('data-afcs-equipment-preview-item-id') || '');
            if (!slotCode || !itemId || itemId === '0') return;

            var existing = map[itemId] || {};
            var candidateSlots = Array.isArray(existing.candidateSlots) ? existing.candidateSlots.slice() : [];
            if (candidateSlots.indexOf(slotCode) === -1) candidateSlots.push(slotCode);

            map[itemId] = {
              id: itemId,
              title: existing.title || slotNode.getAttribute('data-afcs-equipment-popover-title') || 'Предмет',
              desc: existing.desc || slotNode.getAttribute('data-afcs-equipment-popover-desc') || '',
              stats: existing.stats || slotNode.getAttribute('data-afcs-equipment-popover-stats') || '',
              icon: existing.icon || slotNode.getAttribute('data-afcs-equipment-popover-icon') || '',
              kind: existing.kind || (/^weapon_/.test(slotCode) ? 'weapon' : 'gear'),
              defaultSlot: existing.defaultSlot || slotCode,
              candidateSlots: candidateSlots
            };
          });
          return map;
        }

        function readInitialState(itemsMap) {
          var slots = {};
          equipmentBlock.querySelectorAll('[data-afcs-equipment-slot-dot]').forEach(function (slotNode) {
            var slotCode = String(slotNode.getAttribute('data-afcs-equipment-slot') || '');
            if (!slotCode) return;
            var itemId = String(slotNode.getAttribute('data-afcs-equipment-preview-item-id') || '');
            slots[slotCode] = itemId;
          });
          var activeWeaponSlot = '';
          equipmentBlock.querySelectorAll('[data-afcs-equipment-slot-dot]').forEach(function (slotNode) {
            if (slotNode.getAttribute('data-afcs-equipment-popover-is-active-weapon') === '1') {
              activeWeaponSlot = String(slotNode.getAttribute('data-afcs-equipment-slot') || '');
            }
          });
          if (!activeWeaponSlot) {
            Object.keys(slots).some(function (slotCode) {
              if (slots[slotCode] && /^weapon_/.test(slotCode)) {
                activeWeaponSlot = slotCode;
                return true;
              }
              return false;
            });
          }
          return { slots: slots, activeWeaponSlot: activeWeaponSlot, items: itemsMap };
        }

        var itemsMap = enrichItemsFromSlots(readItems());
        var initialState = readInitialState(itemsMap);
        var draftState = JSON.parse(JSON.stringify(initialState));

        function getSlotLabel(slotNode) {
          return String(slotNode.getAttribute('data-afcs-equipment-slot-label') || slotNode.getAttribute('data-afcs-equipment-popover-slot') || slotNode.getAttribute('data-afcs-equipment-slot') || '');
        }

        function refreshUiFromState() {
          equipmentBlock.querySelectorAll('[data-afcs-equipment-slot-dot]').forEach(function (slotNode) {
            var slotCode = String(slotNode.getAttribute('data-afcs-equipment-slot') || '');
            var slotLabel = getSlotLabel(slotNode);
            var itemId = String((draftState.slots || {})[slotCode] || '');
            var item = itemId ? draftState.items[itemId] : null;
            var iconWrap = slotNode.querySelector('.af-cs-slot__icon');
            var itemWrap = slotNode.querySelector('.af-cs-slot__item');
            var oldBadge = slotNode.querySelector('.af-cs-slot__state-badge');
            if (oldBadge) oldBadge.remove();
            slotNode.classList.toggle('is-filled', !!itemId);
            slotNode.classList.toggle('is-active-weapon', !!(itemId && slotCode === draftState.activeWeaponSlot && /^weapon_/.test(slotCode)));
            slotNode.setAttribute('data-afcs-equipment-preview-item-id', itemId || '0');
            if (itemId) {
              slotNode.setAttribute('data-afcs-equipment-preview-trigger', itemId);
            } else {
              slotNode.removeAttribute('data-afcs-equipment-preview-trigger');
            }
            slotNode.setAttribute('data-afcs-equipment-popover-title', item ? item.title : 'Пусто');
            slotNode.setAttribute('data-afcs-equipment-popover-desc', item ? item.desc : '');
            slotNode.setAttribute('data-afcs-equipment-popover-stats', item ? item.stats : '');
            slotNode.setAttribute('data-afcs-equipment-popover-icon', item ? item.icon : '');
            slotNode.setAttribute('data-afcs-equipment-popover-slot', slotLabel);
            if (/^weapon_/.test(slotCode)) {
              slotNode.setAttribute('data-afcs-equipment-popover-can-set-active', '1');
            }
            if (itemId && slotCode === draftState.activeWeaponSlot && /^weapon_/.test(slotCode)) {
              slotNode.setAttribute('data-afcs-equipment-popover-is-active-weapon', '1');
            } else {
              slotNode.removeAttribute('data-afcs-equipment-popover-is-active-weapon');
            }
            if (iconWrap) {
              iconWrap.innerHTML = item && item.icon
                ? '<img src="' + item.icon + '" alt="' + (item.title || '') + '" loading="lazy">'
                : '<span class="af-cs-slot-icon af-cs-slot-icon--empty"></span>';
            }
            if (itemWrap) {
              itemWrap.textContent = item ? item.title : 'Пусто';
            }
            if (itemId && slotCode === draftState.activeWeaponSlot && /^weapon_/.test(slotCode)) {
              slotNode.insertAdjacentHTML('beforeend', '<span class="af-cs-slot__state-badge">Активное оружие</span>');
            }
          });

          var equippedSlotByItem = {};
          Object.keys(draftState.slots || {}).forEach(function (slotCode) {
            var itemId = String(draftState.slots[slotCode] || '');
            if (itemId) equippedSlotByItem[itemId] = slotCode;
          });
          equipmentBlock.querySelectorAll('[data-afcs-equipment-card]').forEach(function (card) {
            var itemId = String(card.getAttribute('data-afcs-equipment-item-id') || '');
            var equippedSlot = equippedSlotByItem[itemId] || '';
            card.classList.toggle('is-equipped', !!equippedSlot);
            var meta = card.querySelector('[data-afcs-equipment-card-meta]');
            if (meta) {
              if (equippedSlot) {
                meta.setAttribute('data-afcs-equipment-popover-equipped-slot', equippedSlot);
              } else {
                meta.removeAttribute('data-afcs-equipment-popover-equipped-slot');
              }
            }
          });
        }

        function escapeHtml(value) {
          return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
        }

        function slotOptionsHtml(item) {
          if (!item || !item.candidateSlots || !item.candidateSlots.length) return '';
          var preferred = item.candidateSlots.indexOf(selected.slot) !== -1 ? selected.slot
            : item.candidateSlots.find(function (slotCode) { return !draftState.slots[slotCode]; });
          var options = item.candidateSlots.map(function (slotCode) {
            var slotNode = equipmentBlock.querySelector('[data-afcs-equipment-slot-dot][data-afcs-equipment-slot="' + slotCode + '"]');
            var slotLabel = slotNode ? getSlotLabel(slotNode) : slotCode;
            var selectedAttr = preferred === slotCode ? ' selected' : '';
            return '<option value="' + escapeHtml(slotCode) + '"' + selectedAttr + '>' + escapeHtml(slotLabel) + '</option>';
          }).join('');
          return '<select data-afcs-equipment-preview-slot-select="1">' + options + '</select>';
        }

        function showInfoPreview(payload) {
          if (!infoPreview || !payload) return;
          var isEmpty = payload.title === 'Пусто';
          var iconHtml = payload.icon
            ? '<img src="' + escapeHtml(payload.icon) + '" alt="">'
            : '<span class="af-cs-slot-icon af-cs-slot-icon--empty"></span>';

          var actionsHtml = '';
          if (isEditMode) {
            if (payload.kind === 'slot' && payload.slotCode) {
              if (!isEmpty) {
                actionsHtml += '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-equipment-unequip="1" data-afcs-equipment-slot="' + escapeHtml(payload.slotCode) + '">Снять</button>';
                if (payload.isWeapon) {
                  if (payload.isActiveWeapon) {
                    actionsHtml += '<span class="af-cs-equip-popover__active-mark">Активное оружие</span>';
                  } else {
                    actionsHtml += '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-equipment-set-active-weapon="1" data-afcs-equipment-slot="' + escapeHtml(payload.slotCode) + '">Активное оружие</button>';
                  }
                }
              }
            } else if (payload.kind === 'item' && payload.itemId) {
              if (payload.equippedSlot) {
                actionsHtml += '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-equipment-unequip="1" data-afcs-equipment-slot="' + escapeHtml(payload.equippedSlot) + '">Снять</button>';
                if (payload.isWeapon) {
                  if (payload.isActiveWeapon) {
                    actionsHtml += '<span class="af-cs-equip-popover__active-mark">Активное оружие</span>';
                  } else {
                    actionsHtml += '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-equipment-set-active-weapon="1" data-afcs-equipment-slot="' + escapeHtml(payload.equippedSlot) + '">Активное оружие</button>';
                  }
                }
              } else {
                actionsHtml += slotOptionsHtml(payload.item);
                actionsHtml += '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-equipment-equip="1" data-afcs-equipment-item-id="' + escapeHtml(payload.itemId) + '">Надеть</button>';
              }
            }
          }

          infoPreview.innerHTML = ''
            + '<div class="af-cs-equip-preview__head"><span class="af-cs-slot-icon">' + iconHtml + '</span><strong class="af-cs-augment-preview__title">' + escapeHtml(payload.title || 'Пусто') + '</strong></div>'
            + (payload.slot ? '<div class="af-cs-augment-preview__desc">Слот: ' + escapeHtml(payload.slot) + '</div>' : '')
            + (isEmpty
                ? '<div class="af-cs-augment-preview__desc">В этом слоте пока ничего не надето.</div>'
                : ((payload.desc ? '<div class="af-cs-augment-preview__desc">' + escapeHtml(payload.desc) + '</div>' : '')
                   + (payload.stats ? '<div class="af-cs-augment-preview__desc"><em>' + escapeHtml(payload.stats) + '</em></div>' : '')))
            + (actionsHtml ? '<div class="af-cs-equip-popover__actions">' + actionsHtml + '</div>' : '');
        }

        function payloadFromSelection() {
          if (selected.type === 'item' && selected.itemId) {
            var item = draftState.items[selected.itemId];
            if (!item) return null;
            var equippedSlot = '';
            Object.keys(draftState.slots || {}).forEach(function (slotCode) {
              if (String(draftState.slots[slotCode] || '') === String(selected.itemId)) equippedSlot = slotCode;
            });
            var slotNode = equippedSlot ? equipmentBlock.querySelector('[data-afcs-equipment-slot-dot][data-afcs-equipment-slot="' + equippedSlot + '"]') : null;
            return {
              kind: 'item',
              itemId: String(selected.itemId),
              item: item,
              title: item.title,
              desc: item.desc,
              stats: item.stats,
              icon: item.icon,
              slot: equippedSlot ? getSlotLabel(slotNode) : (item.candidateSlots || []).map(function (slotCode) {
                var node = equipmentBlock.querySelector('[data-afcs-equipment-slot-dot][data-afcs-equipment-slot="' + slotCode + '"]');
                return node ? getSlotLabel(node) : slotCode;
              }).join(', '),
              equippedSlot: equippedSlot,
              isWeapon: item.kind === 'weapon',
              isActiveWeapon: !!(equippedSlot && equippedSlot === draftState.activeWeaponSlot)
            };
          }

          var slotNode = equipmentBlock.querySelector('[data-afcs-equipment-slot-dot][data-afcs-equipment-slot="' + selected.slot + '"]');
          if (!slotNode) return null;
          var itemId = String((draftState.slots || {})[selected.slot] || '');
          var item = itemId ? draftState.items[itemId] : null;
          return {
            kind: 'slot',
            slotCode: selected.slot,
            title: item ? item.title : 'Пусто',
            desc: item ? item.desc : '',
            stats: item ? item.stats : '',
            icon: item ? item.icon : '',
            slot: getSlotLabel(slotNode),
            isWeapon: /^weapon_/.test(selected.slot),
            isActiveWeapon: !!(itemId && selected.slot === draftState.activeWeaponSlot)
          };
        }

        function activateSlot(slotCode) {
          selected = { type: 'slot', slot: String(slotCode || '') };
          equipmentBlock.querySelectorAll('[data-afcs-equipment-slot-dot]').forEach(function (slot) {
            slot.classList.toggle('is-active', String(slot.getAttribute('data-afcs-equipment-slot') || '') === selected.slot);
          });
          equipmentBlock.querySelectorAll('[data-afcs-equipment-card]').forEach(function (card) {
            var itemId = String(card.getAttribute('data-afcs-equipment-item-id') || '');
            card.classList.toggle('is-active', itemId && itemId === String((draftState.slots || {})[selected.slot] || ''));
          });
          showInfoPreview(payloadFromSelection());
        }

        function activateItem(itemId) {
          selected = { type: 'item', itemId: String(itemId || ''), slot: '' };
          equipmentBlock.querySelectorAll('[data-afcs-equipment-card]').forEach(function (card) {
            card.classList.toggle('is-active', String(card.getAttribute('data-afcs-equipment-item-id') || '') === selected.itemId);
          });
          equipmentBlock.querySelectorAll('[data-afcs-equipment-slot-dot]').forEach(function (slot) {
            slot.classList.toggle('is-active', String((draftState.slots || {})[String(slot.getAttribute('data-afcs-equipment-slot') || '')] || '') === selected.itemId);
          });
          showInfoPreview(payloadFromSelection());
        }

        function ensureActiveWeapon() {
          var slot = String(draftState.activeWeaponSlot || '');
          if (slot && String((draftState.slots || {})[slot] || '')) return;
          draftState.activeWeaponSlot = '';
          Object.keys(draftState.slots || {}).some(function (slotCode) {
            if (/^weapon_/.test(slotCode) && String(draftState.slots[slotCode] || '')) {
              draftState.activeWeaponSlot = slotCode;
              return true;
            }
            return false;
          });
        }

        function equipItem(itemId, slotCode) {
          var item = draftState.items[String(itemId || '')];
          if (!item) return;
          if (!slotCode) {
            slotCode = item.candidateSlots.find(function (candidate) { return !draftState.slots[candidate]; }) || item.defaultSlot;
          }
          slotCode = String(slotCode || '');
          if (!slotCode || item.candidateSlots.indexOf(slotCode) === -1) return;
          if (draftState.slots[slotCode] && String(draftState.slots[slotCode]) !== String(itemId)
            && !window.confirm('Заменить предмет в выбранном слоте?')) return;
          Object.keys(draftState.slots || {}).forEach(function (slot) {
            if (String(draftState.slots[slot] || '') === String(itemId)) draftState.slots[slot] = '';
          });
          draftState.slots[slotCode] = String(itemId);
          if (item.kind === 'weapon' && !draftState.activeWeaponSlot) {
            draftState.activeWeaponSlot = slotCode;
          }
          ensureActiveWeapon();
          refreshUiFromState();
          activateSlot(slotCode);
        }

        function unequipSlot(slotCode) {
          slotCode = String(slotCode || '');
          if (!slotCode) return;
          draftState.slots[slotCode] = '';
          if (String(draftState.activeWeaponSlot || '') === slotCode) {
            draftState.activeWeaponSlot = '';
          }
          ensureActiveWeapon();
          refreshUiFromState();
          activateSlot(slotCode);
        }

        function setActiveWeapon(slotCode) {
          slotCode = String(slotCode || '');
          if (!/^weapon_/.test(slotCode)) return;
          if (!String((draftState.slots || {})[slotCode] || '')) return;
          draftState.activeWeaponSlot = slotCode;
          refreshUiFromState();
          activateSlot(slotCode);
        }

        function applyFilter() {
          var savedFilter = sheet.getAttribute('data-afcs-equipment-active-filter') || root.getAttribute('data-afcs-equipment-active-filter') || 'all';
          var activeFilter = normalizeEquipmentFilter(savedFilter);
          root.setAttribute('data-afcs-equipment-active-filter', activeFilter);
          sheet.setAttribute('data-afcs-equipment-active-filter', activeFilter);
          equipmentBlock.querySelectorAll('[data-afcs-equipment-card]').forEach(function (card) {
            var kind = normalizeEquipmentFilter(card.getAttribute('data-afcs-equipment-filter-kind') || '');
            var show = activeFilter === 'all' || kind === activeFilter;
            card.style.display = show ? '' : 'none';
          });
          filters.forEach(function (node) {
            var code = normalizeEquipmentFilter(node.getAttribute('data-afcs-equipment-filter') || 'all');
            node.classList.toggle('is-active', code === activeFilter);
          });
        }

        function enterEditMode() {
          if (!canEdit || !editSection) return;
          isEditMode = true;
          root.classList.add('is-editing');
          root.setAttribute('data-afcs-equipment-mode', 'edit');
          editSection.hidden = false;
          if (window.localStorage) {
            try { window.localStorage.setItem(editModeStorageKey, '1'); } catch (err) {}
          }
          applyFilter();
          showInfoPreview(payloadFromSelection());
        }

        function exitEditMode(restore) {
          if (!canEdit || !editSection) return;
          if (restore) {
            draftState = JSON.parse(JSON.stringify(initialState));
            refreshUiFromState();
          }
          isEditMode = false;
          root.classList.remove('is-editing');
          root.setAttribute('data-afcs-equipment-mode', 'public');
          editSection.hidden = true;
          if (window.localStorage) {
            try { window.localStorage.removeItem(editModeStorageKey); } catch (err) {}
          }
          showInfoPreview(payloadFromSelection());
        }

        function persistDraft() {
          var requests = [];
          var initialSlots = initialState.slots || {};
          var currentSlots = draftState.slots || {};
          Object.keys(initialSlots).forEach(function (slotCode) {
            var oldItem = String(initialSlots[slotCode] || '');
            var newItem = String(currentSlots[slotCode] || '');
            if (oldItem && !newItem) {
              requests.push({ do: 'unequip_equipment', params: { slot: slotCode, item_id: oldItem } });
            }
          });
          Object.keys(currentSlots).forEach(function (slotCode) {
            var oldItem = String(initialSlots[slotCode] || '');
            var newItem = String(currentSlots[slotCode] || '');
            if (newItem && oldItem !== newItem) {
              requests.push({ do: 'equip_equipment', params: { slot: slotCode, item_id: newItem, replace_item_id: oldItem } });
            }
          });
          if (String(draftState.activeWeaponSlot || '') && String(draftState.activeWeaponSlot || '') !== String(initialState.activeWeaponSlot || '')) {
            requests.push({ do: 'set_active_weapon', params: { slot: String(draftState.activeWeaponSlot || '') } });
          }
          if (!requests.length) {
            exitEditMode(false);
            return Promise.resolve();
          }
          var chain = Promise.resolve(null);
          requests.forEach(function (request) {
            chain = chain.then(function () {
              return afCsAjax(request.do, request.params).then(function (payload) {
                if (isErrorPayload(payload)) {
                  throw new Error(responseError(payload, 'Ошибка сохранения'));
                }
                return payload;
              });
            });
          });
          return chain.then(function (payload) {
            clearInlineError();
            applyViewUpdate(payload);
          }).catch(function (err) {
            showInlineError(err && err.message ? err.message : 'Ошибка сохранения');
          });
        }

        sheet.__afEquipmentDraftApi = {
          isEditMode: function () { return isEditMode; },
          handleAction: function (action, payload) {
            if (!isEditMode) return false;
            if (action === 'equip') {
              var previewSelect = infoPreview ? infoPreview.querySelector('[data-afcs-equipment-preview-slot-select]') : null;
              var slotCode = previewSelect ? String(previewSelect.value || '') : String((payload && payload.slot) || '');
              equipItem(String(payload && payload.itemId || ''), slotCode);
              return true;
            }
            if (action === 'unequip') {
              unequipSlot(String(payload && payload.slot || ''));
              return true;
            }
            if (action === 'setActiveWeapon') {
              setActiveWeapon(String(payload && payload.slot || ''));
              return true;
            }
            return false;
          }
        };

        equipmentBlock.querySelectorAll('[data-afcs-equipment-slot-dot]').forEach(function (slotNode) {
          slotNode.addEventListener('click', function () {
            activateSlot(slotNode.getAttribute('data-afcs-equipment-slot') || '');
          });
        });
        equipmentBlock.querySelectorAll('[data-afcs-equipment-card]').forEach(function (card) {
          card.addEventListener('click', function (event) {
            if (event.target.closest('button,select,option,input,textarea,a,label')) return;
            activateItem(card.getAttribute('data-afcs-equipment-item-id') || '');
          });
        });

        filters.forEach(function (filterBtn) {
          filterBtn.addEventListener('click', function () {
            var activeFilter = normalizeEquipmentFilter(filterBtn.getAttribute('data-afcs-equipment-filter') || 'all');
            root.setAttribute('data-afcs-equipment-active-filter', activeFilter);
            sheet.setAttribute('data-afcs-equipment-active-filter', activeFilter);
            applyFilter();
          });
        });

        if (editToggle) {
          editToggle.addEventListener('click', function () {
            if (isEditMode) {
              exitEditMode(true);
            } else {
              enterEditMode();
            }
          });
        }
        if (cancelBtn) {
          cancelBtn.addEventListener('click', function () {
            exitEditMode(true);
          });
        }
        if (saveBtn) {
          saveBtn.addEventListener('click', function () {
            persistDraft();
          });
        }

        refreshUiFromState();
        var firstSlot = equipmentBlock.querySelector('[data-afcs-equipment-slot-dot]');
        if (firstSlot) {
          activateSlot(firstSlot.getAttribute('data-afcs-equipment-slot') || '');
        }
        applyFilter();

        if (canEdit && window.localStorage) {
          try {
            if (window.localStorage.getItem(editModeStorageKey) === '1') {
              enterEditMode();
            }
          } catch (err) {}
        }
      }

      function initArpgUI() {
        var arpgEquipmentRoot = sheet.querySelector('[data-afcs-arpg-equipment-root]');
        if (arpgEquipmentRoot && !arpgEquipmentRoot.__afArpgBound) {
          arpgEquipmentRoot.__afArpgBound = true;
          var canEdit = arpgEquipmentRoot.getAttribute('data-afcs-equipment-can-edit') === '1';
          var managePanel = arpgEquipmentRoot.querySelector('[data-afcs-arpg-equip-manage]');
          var toggle = arpgEquipmentRoot.querySelector('[data-afcs-arpg-edit-toggle]');
          var setEditMode = function (isOn) {
            arpgEquipmentRoot.classList.toggle('is-editing', !!isOn);
            arpgEquipmentRoot.setAttribute('data-afcs-arpg-edit', isOn ? '1' : '0');
            if (managePanel) managePanel.hidden = !isOn;
          };
          setEditMode(false);
          if (toggle && canEdit) {
            toggle.addEventListener('click', function () {
              var next = arpgEquipmentRoot.getAttribute('data-afcs-arpg-edit') !== '1';
              setEditMode(next);
            });
          }
        }

        sheet.querySelectorAll('[data-afcs-arpg-flip]').forEach(function (btn) {
          if (btn.__afArpgFlipBound) return;
          btn.__afArpgFlipBound = true;
          btn.addEventListener('click', function (event) {
            event.preventDefault();
            var card = btn.closest('.af-cs-arpg-equip-card');
            if (!card) return;
            card.classList.toggle('is-flipped');
          });
        });

        sheet.querySelectorAll('[data-afcs-arpg-talent-tree]').forEach(function (tree) {
          if (tree.__afArpgTalentBound) return;
          tree.__afArpgTalentBound = true;
          var canEditTalents = tree.getAttribute('data-afcs-arpg-can-edit') === '1';
          var talentBoard = tree.closest('.af-cs-arpg-talent-board') || tree;
          var resetTalents = talentBoard.querySelector('[data-afcs-talent-reset]');
          if (canEditTalents && resetTalents) {
            resetTalents.addEventListener('click', function () {
              if (!window.confirm(resetTalents.getAttribute('data-afcs-talent-confirm'))) return;
              afCsAjax('reset_talent_slots', {
                slot_revision: resetTalents.getAttribute('data-afcs-talent-reset')
              }).then(function () { window.location.reload(); });
            });
          }
          var talentDetails = talentBoard.querySelector('[data-afcs-talent-details]');
          var selectedTalent = null;
          var talentCommit = talentDetails && talentDetails.querySelector('[data-afcs-talent-change]');
          function changeTalent(node) {
            var active = node.getAttribute('data-afcs-arpg-talent-active') === '1';
            var prompt = node.getAttribute('data-afcs-arpg-talent-confirm') || '';
            if (!window.confirm(prompt)) return;
            afCsAjax(active ? 'unequip_talent' : 'equip_talent', {
              key: node.getAttribute('data-afcs-arpg-talent-id') || '',
              slot: node.getAttribute('data-afcs-arpg-talent-slot') || '',
              replace_talent_key: node.getAttribute('data-afcs-arpg-talent-replaces') || ''
            }).then(function () { window.location.reload(); });
          }
          if (talentCommit) talentCommit.addEventListener('click', function () {
            if (selectedTalent && canEditTalents) changeTalent(selectedTalent);
          });
          tree.querySelectorAll('[data-afcs-arpg-talent-node]').forEach(function (node) {
            node.addEventListener('click', function () {
              var editable = canEditTalents && node.classList.contains('is-owned');
              if (!talentDetails) {
                if (editable) changeTalent(node);
                return;
              }
              selectedTalent = node;
              var detailsLink = talentDetails.querySelector('[data-afcs-talent-kb]');
              var shopLink = talentDetails.querySelector('[data-afcs-talent-shop]');
              var reason = talentDetails.querySelector('[data-afcs-talent-reason]');
              detailsLink.setAttribute('href', node.getAttribute('data-afcs-talent-kb-url') || '');
              detailsLink.setAttribute('data-kb-key', node.getAttribute('data-afcs-arpg-talent-id') || '');
              shopLink.setAttribute('href', node.getAttribute('data-afcs-talent-shop-url') || '');
              shopLink.textContent = node.getAttribute('data-afcs-talent-shop-price') || '';
              shopLink.hidden = !shopLink.textContent;
              reason.textContent = node.getAttribute('data-afcs-talent-reason-text') || '';
              reason.hidden = !reason.textContent;
              talentCommit.textContent = node.getAttribute('data-afcs-talent-change-label') || '';
              talentCommit.hidden = !editable;
              talentDetails.hidden = false;
              detailsLink.focus();
            });
          });
        });
      }

      function initAugmentationUI() {
        var augBlock = sheet.querySelector('[data-afcs-block="augmentations"]');
        if (!augBlock) return;
        var root = augBlock.querySelector('[data-afcs-augmentation-root]');
        if (!root) return;
        var canEdit = root.getAttribute('data-afcs-augmentation-can-edit') === '1';
        var cards = augBlock.querySelectorAll('[data-afcs-augmentation-card]');
        var slots = augBlock.querySelectorAll('[data-afcs-augmentation-slot-dot]');
        var popover = augBlock.querySelector('[data-afcs-augmentation-popover]');
        var preview = augBlock.querySelector('[data-afcs-augmentation-preview]');
        var toggleBtn = augBlock.querySelector('[data-afcs-augments-edit-toggle]');
        var editSection = augBlock.querySelector('[data-afcs-augmentation-edit-section]');
        var saveBtn = augBlock.querySelector('[data-afcs-augmentation-edit-save]');
        var cancelBtn = augBlock.querySelector('[data-afcs-augmentation-edit-cancel]');
        if (!cards.length && !slots.length) return;

        var editModeStorageKey = 'afcs_augment_edit_' + String(sheetId || '');
        var isEditMode = false;

        function payloadFromNode(node) {
          if (!node) return null;
          var title = node.getAttribute('data-afcs-augmentation-popover-title') || '';
          if (!title) return null;
          return {
            title: title,
            desc: node.getAttribute('data-afcs-augmentation-popover-desc') || '',
            slot: node.getAttribute('data-afcs-augmentation-popover-slot') || '',
            stats: node.getAttribute('data-afcs-augmentation-popover-stats') || '',
            humanity: node.getAttribute('data-afcs-augmentation-popover-humanity') || '',
            items: node.getAttribute('data-afcs-augmentation-popover-items') || '',
            type: node.getAttribute('data-afcs-augmentation-type') || '',
            key: node.getAttribute('data-afcs-augmentation-key') || node.getAttribute('data-afcs-augmentation-popover-key') || '',
            slotCode: node.getAttribute('data-afcs-augmentation-slot') || '',
            defaultSlot: node.getAttribute('data-afcs-augmentation-slot-default') || ''
          };
        }

        function buildDetailsHtml(payload) {
          if (!payload) return '';
          var actionBtn = '';
          if (canEdit && isEditMode && payload.type && payload.key) {
            actionBtn = '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-augmentation-equip="1" data-afcs-augmentation-type="' + payload.type + '" data-afcs-augmentation-key="' + payload.key + '" data-afcs-augmentation-slot-default="' + payload.defaultSlot + '">Надеть</button>';
          } else if (canEdit && isEditMode && payload.slotCode && payload.key) {
            actionBtn = '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-augmentation-unequip="1" data-afcs-augmentation-slot="' + payload.slotCode + '" data-afcs-augmentation-key="' + payload.key + '">Снять</button>';
          }

          return ''
            + '<div class="af-cs-equip-popover__head"><strong>' + payload.title + '</strong></div>'
            + (payload.desc ? '<div class="af-cs-equip-popover__line">' + payload.desc + '</div>' : '')
            + (payload.slot ? '<div class="af-cs-equip-popover__line">Слот: ' + payload.slot + '</div>' : '')
            + (payload.humanity ? '<div class="af-cs-equip-popover__line">Человечность: ' + payload.humanity + '</div>' : '')
            + (payload.stats ? '<div class="af-cs-equip-popover__line"><em>' + payload.stats + '</em></div>' : '')
            + (payload.items ? '<div class="af-cs-equip-popover__line">' + payload.items + '</div>' : '')
            + (actionBtn ? '<div class="af-cs-equip-popover__actions">' + actionBtn + '</div>' : '');
        }

        function showPopover(anchor, payload) {
          if (!popover || !payload) return;
          popover.innerHTML = buildDetailsHtml(payload);

          var rect = anchor.getBoundingClientRect();
          popover.hidden = false;
          var top = rect.top + window.scrollY + rect.height + 8;
          var left = rect.left + window.scrollX;
          var maxLeft = window.scrollX + Math.max(8, window.innerWidth - popover.offsetWidth - 8);
          if (left > maxLeft) left = maxLeft;
          if (left < window.scrollX + 8) left = window.scrollX + 8;
          var maxTop = window.scrollY + Math.max(8, window.innerHeight - popover.offsetHeight - 8);
          if (top > maxTop) {
            top = rect.top + window.scrollY - popover.offsetHeight - 8;
          }
          if (top < window.scrollY + 8) top = window.scrollY + 8;
          popover.style.top = top + 'px';
          popover.style.left = left + 'px';
        }

        function showPreview(node) {
          if (!preview) return;
          var payload = payloadFromNode(node);
          if (!payload) return;
          preview.innerHTML = buildDetailsHtml(payload);
        }

        function hidePopover() {
          if (!popover) return;
          popover.hidden = true;
        }

        function applyEditModeUI() {
          root.classList.toggle('is-editing', !!isEditMode);
          if (toggleBtn) {
            toggleBtn.classList.toggle('is-active', !!isEditMode);
            toggleBtn.setAttribute('aria-pressed', isEditMode ? 'true' : 'false');
          }
          if (editSection) {
            editSection.hidden = !isEditMode;
          }

          var activeSlot = augBlock.querySelector('[data-afcs-augmentation-slot-dot].is-active');
          var activeCard = augBlock.querySelector('[data-afcs-augmentation-card].is-active');
          if (preview) {
            if (activeCard) {
              showPreview(activeCard);
            } else if (activeSlot) {
              showPreview(activeSlot);
            }
          }
        }

        function setActiveSelection(node) {
          if (!node) return;
          var isCard = !!node.closest('[data-afcs-augmentation-card]');
          cards.forEach(function (item) {
            var active = item === node;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-pressed', active ? 'true' : 'false');
          });
          slots.forEach(function (item) {
            var active = !isCard && item === node;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-pressed', active ? 'true' : 'false');
          });
        }

        function selectAugmentationNode(node) {
          if (!node) return;
          setActiveSelection(node);
          if (preview) {
            showPreview(node);
          } else {
            showPopover(node, payloadFromNode(node));
          }
        }

        if (canEdit) {
          try {
            isEditMode = localStorage.getItem(editModeStorageKey) === '1';
          } catch (e) {
            isEditMode = false;
          }
        }

        cards.forEach(function (card) {
          card.setAttribute('tabindex', '0');
          card.setAttribute('role', 'button');
          card.setAttribute('aria-pressed', 'false');
          card.addEventListener('click', function () {
            selectAugmentationNode(card);
          });
          card.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            selectAugmentationNode(card);
          });
        });
        slots.forEach(function (slot) {
          slot.setAttribute('aria-pressed', slot.classList.contains('is-active') ? 'true' : 'false');
          slot.addEventListener('click', function () {
            selectAugmentationNode(slot);
          });
        });

        if (preview && slots.length) {
          var firstFilledSlot = null;
          slots.forEach(function (slotNode) {
            if (!firstFilledSlot && String(slotNode.getAttribute('data-afcs-augmentation-popover-key') || '') !== '') {
              firstFilledSlot = slotNode;
            }
          });
          selectAugmentationNode(firstFilledSlot || slots[0]);
        }

        if (canEdit && toggleBtn && !toggleBtn.__afAugToggleBound) {
          toggleBtn.__afAugToggleBound = true;
          toggleBtn.addEventListener('click', function (event) {
            event.preventDefault();
            isEditMode = !isEditMode;
            try {
              localStorage.setItem(editModeStorageKey, isEditMode ? '1' : '0');
            } catch (e) {}
            applyEditModeUI();
          });
        }

        if (canEdit && saveBtn && !saveBtn.__afAugSaveBound) {
          saveBtn.__afAugSaveBound = true;
          saveBtn.addEventListener('click', function (event) {
            event.preventDefault();
            isEditMode = false;
            try {
              localStorage.setItem(editModeStorageKey, '0');
            } catch (e) {}
            applyEditModeUI();
            showToast('Изменения сохранены');
          });
        }

        if (canEdit && cancelBtn && !cancelBtn.__afAugCancelBound) {
          cancelBtn.__afAugCancelBound = true;
          cancelBtn.addEventListener('click', function (event) {
            event.preventDefault();
            isEditMode = false;
            try {
              localStorage.setItem(editModeStorageKey, '0');
            } catch (e) {}
            applyEditModeUI();
            showToast('Редактирование отменено');
          });
        }

        applyEditModeUI();

        if (!root.__afAugDocBound) {
          root.__afAugDocBound = true;
          document.addEventListener('click', function (event) {
            if (!popover || popover.hidden) return;
            if (!event.target.closest('[data-afcs-augmentation-slot-dot]') && !event.target.closest('[data-afcs-augmentation-card]') && !event.target.closest('[data-afcs-augmentation-popover]')) {
              hidePopover();
            }
          }, { passive: true });
        }
      }
      function closeAttributeConfirmModal() {
        var modal = sheet.querySelector('[data-afcs-attr-confirm-modal]');
        if (!modal) return;
        modal.classList.remove('is-open');
        var errorNode = modal.querySelector('[data-afcs-attr-confirm-error]');
        if (errorNode) {
          errorNode.textContent = '';
          errorNode.hidden = true;
        }
      }

      function ensureAttributeConfirmModal() {
        var modal = sheet.querySelector('[data-afcs-attr-confirm-modal]');
        if (modal) return modal;

        modal = document.createElement('div');
        modal.className = 'af-cs-confirm-modal';
        modal.setAttribute('data-afcs-attr-confirm-modal', '1');
        modal.innerHTML =
          '<div class="af-cs-confirm-modal__overlay" data-afcs-attr-confirm-close="1"></div>' +
          '<div class="af-cs-confirm-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="af-cs-confirm-title">' +
            '<h3 class="af-cs-confirm-modal__title" id="af-cs-confirm-title">Подтверждение</h3>' +
            '<div class="af-cs-confirm-modal__body">Убедитесь, что вы распределили всё правильно. После сохранения перераспределение будет доступно только на платной основе.</div>' +
            '<div class="af-cs-confirm-modal__error" data-afcs-attr-confirm-error="1" hidden></div>' +
            '<div class="af-cs-confirm-modal__actions">' +
              '<button type="button" class="af-cs-btn" data-afcs-attr-confirm-save="1">Сохранить</button>' +
              '<button type="button" class="af-cs-btn af-cs-btn--ghost" data-afcs-attr-confirm-close="1">Продолжить редактировать</button>' +
            '</div>' +
          '</div>';

        sheet.appendChild(modal);
        return modal;
      }

      function closeAttributesEditorAfterSave() {
        var attrsRoot = sheet.querySelector('[data-afcs-attrs]');
        if (!attrsRoot) return;

        attrsRoot.classList.remove('is-editing');
        var gear = attrsRoot.querySelector('[data-afcs-attrs-toggle]');
        if (gear) gear.classList.remove('is-active');

        var key = 'afcs_attr_edit_' + String(sheetId || '');
        try { localStorage.setItem(key, '0'); } catch (e) {}

        ensureAttrSteppers(attrsRoot);
      }

      function submitAttributesSave() {
        var modal = ensureAttributeConfirmModal();
        var errorNode = modal.querySelector('[data-afcs-attr-confirm-error]');
        if (errorNode) {
          errorNode.textContent = '';
          errorNode.hidden = true;
        }

        var inputs2 = sheet.querySelectorAll('[data-afcs-attr-input]');
        var allocations = {};
        inputs2.forEach(function (input2) {
          allocations[input2.getAttribute('data-afcs-attr-input')] = input2.value || 0;
        });

        afCsAjax('save_attributes', { allocations: allocations }).then(function (payload) {
          if (isErrorPayload(payload)) {
            if (errorNode) {
              errorNode.textContent = responseError(payload, 'Ошибка сохранения');
              errorNode.hidden = false;
            }
            return;
          }
          closeAttributeConfirmModal();
            clearInlineError();
            applyViewUpdate(payload);
          closeAttributesEditorAfterSave();
        });
      }

      sheet.addEventListener('change', function (event) {
        var rankSelect = event.target.closest('[data-afcs-skill-rank]');
        if (!rankSelect) return;

        var skillKey = rankSelect.getAttribute('data-skill-key');
        var skill_rank = parseInt(rankSelect.value || '0', 10);
        if (!skillKey || Number.isNaN(skill_rank)) return;

        afCsAjax('cs_skill_set_rank', { skill_key: skillKey, skill_rank: skill_rank }).then(function (payload) {
          if (isErrorPayload(payload)) {
            showInlineError(responseError(payload, 'Ошибка сохранения'));
            return;
          }
            clearInlineError();
            applyViewUpdate(payload);
        });
      });

      sheet.addEventListener('click', function (event) {
        // +/− атрибутов (как у навыков)
        var attrChange = event.target.closest('[data-afcs-attr-change]');
        if (attrChange) {
          event.preventDefault();

          var key = attrChange.getAttribute('data-key') || '';
          var delta = getInt(attrChange.getAttribute('data-delta'), 0);
          if (!key || (delta !== 1 && delta !== -1)) return;

          var input = sheet.querySelector('[data-afcs-attr-input="' + key + '"]');
          if (!input) return;

          var poolContainer = sheet.querySelector('[data-afcs-pool-max]');
          var poolMax = poolContainer ? getInt(poolContainer.getAttribute('data-afcs-pool-max'), 0) : 0;

          var inputs = sheet.querySelectorAll('[data-afcs-attr-input]');
          var spent = 0;
          inputs.forEach(function (i) { spent += getInt(i.value, 0); });

          var remaining = poolMax - spent;

          var cur = getInt(input.value, 0);
          if (cur < 0) cur = 0;

          if (delta === 1) {
            if (remaining <= 0) return;
            cur += 1;
          } else {
            if (cur <= 0) return;
            cur -= 1;
          }

          input.value = String(cur);
          syncAttrRowUI(key);
          updatePool();
          return;
        }

        var deleteButton = event.target.closest('[data-afcs-delete-sheet]');
        if (deleteButton) {
          event.preventDefault();
          if (!confirm('Удалить лист персонажа?')) return;

          var reason = prompt('Причина удаления (необязательно):', '') || '';
          var redirect = deleteButton.getAttribute('data-afcs-delete-redirect') || '';

          afCsAjax('delete_sheet', { reason: reason, redirect: redirect }).then(function (payload) {
            if (isErrorPayload(payload)) {
              showInlineError(responseError(payload, 'Ошибка удаления'));
              return;
            }
            if (payload.redirect) window.location.href = payload.redirect;
            else window.location.reload();
          });
          return;
        }

        var saveAttrs = event.target.closest('[data-afcs-save-attributes]');
        if (saveAttrs) {
          event.preventDefault();
          var modal = ensureAttributeConfirmModal();
          modal.classList.add('is-open');
          return;
        }

        var attrConfirmClose = event.target.closest('[data-afcs-attr-confirm-close]');
        if (attrConfirmClose) {
          event.preventDefault();
          closeAttributeConfirmModal();
          return;
        }

        var attrConfirmSave = event.target.closest('[data-afcs-attr-confirm-save]');
        if (attrConfirmSave) {
          event.preventDefault();
          submitAttributesSave();
          return;
        }

        var resetAttrs = event.target.closest('[data-afcs-reset-attributes]');
        if (resetAttrs) {
          event.preventDefault();
          afCsAjax('reset_attributes', {}).then(function (payload) {
            if (isErrorPayload(payload)) {
              showInlineError(responseError(payload, 'Ошибка сброса'));
              return;
            }
            clearInlineError();
            applyViewUpdate(payload);
            showToast('Сброс выполнен');
          });
          return;
        }

        var resetSkills = event.target.closest('[data-afcs-reset-skills]');
        if (resetSkills) {
          event.preventDefault();
          afCsAjax('reset_skills', {}).then(function (payload) {
            if (isErrorPayload(payload)) {
              showInlineError(responseError(payload, 'Ошибка сброса'));
              return;
            }
            clearInlineError();
            applyViewUpdate(payload);
            showToast('Сброс выполнен');
          });
          return;
        }

        var choiceSave = event.target.closest('[data-afcs-choice-save]');
        if (choiceSave) {
          event.preventDefault();
          var choiceKey = choiceSave.getAttribute('data-afcs-choice-save');
          var selects = sheet.querySelectorAll('[data-afcs-choice-key="' + choiceKey + '"]');
          var values = [];
          if (selects && selects.length) {
            selects.forEach(function (node) {
              if (node && node.value) values.push(node.value);
            });
          }
          var choiceValue = values.length > 1 ? values.join(',') : (values[0] || '');

          afCsAjax('save_choice', { choice_key: choiceKey, choice_value: choiceValue }).then(function (payload) {
            if (isErrorPayload(payload)) {
              showInlineError(responseError(payload, 'Ошибка сохранения'));
              return;
            }
            clearInlineError();
            applyViewUpdate(payload);
          });
          return;
        }

        var skillCatalogOpen = event.target.closest('[data-afcs-skill-catalog-open]');
        if (skillCatalogOpen) {
          event.preventDefault();
          var skillCatalogPanel = sheet.querySelector('[data-afcs-skill-catalog-panel]');
          if (skillCatalogPanel) {
            skillCatalogPanel.hidden = false;
          }
          var firstBuy = sheet.querySelector('[data-afcs-skill-catalog-panel] [data-afcs-skill-buy]') || sheet.querySelector('[data-afcs-skill-buy]');
          if (firstBuy && typeof firstBuy.focus === 'function') firstBuy.focus();
          return;
        }

        var skillCatalogClose = event.target.closest('[data-afcs-skill-catalog-close]');
        if (skillCatalogClose) {
          event.preventDefault();
          var openedCatalog = sheet.querySelector('[data-afcs-skill-catalog-panel]');
          if (openedCatalog) {
            openedCatalog.hidden = true;
          }
          return;
        }

        var skillBuy = event.target.closest('[data-afcs-skill-buy]');
        if (skillBuy) {
          event.preventDefault();
          var buyKey = skillBuy.getAttribute('data-skill-key');
          if (buyKey) {
            afCsAjax('buy_skill', { skill_key: buyKey }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
              showToast('Навык обновлён');
            });
          }
          return;
        }

        var skillUnbuy = event.target.closest('[data-afcs-skill-unbuy]');
        if (skillUnbuy) {
          event.preventDefault();
          var unbuyKey = skillUnbuy.getAttribute('data-skill-key');
          if (unbuyKey) {
            afCsAjax('cs_skill_unbuy', { skill_key: unbuyKey }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
              showToast('Навык обновлён');
            });
          }
          return;
        }

        var knowledgeAdd = event.target.closest('[data-afcs-knowledge-add]');
        if (knowledgeAdd) {
          event.preventDefault();
          var type = knowledgeAdd.getAttribute('data-afcs-knowledge-type');
          var selectK = sheet.querySelector('[data-afcs-knowledge-select="' + type + '"]');
          var keyK = selectK ? selectK.value : '';
          if (type && keyK) {
            afCsAjax('add_knowledge', { type: type, key: keyK }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
            });
          }
          return;
        }

        var knowledgeRemove = event.target.closest('[data-afcs-knowledge-remove]');
        if (knowledgeRemove) {
          event.preventDefault();
          var typeRemove = knowledgeRemove.getAttribute('data-afcs-knowledge-type');
          var keyRemove = knowledgeRemove.getAttribute('data-afcs-knowledge-key');
          if (typeRemove && keyRemove) {
            afCsAjax('remove_knowledge', { type: typeRemove, key: keyRemove }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
            });
          }
          return;
        }

        var abilityToggle = event.target.closest('[data-afcs-ability-toggle]');
        if (abilityToggle) {
          event.preventDefault();
          var abilityType = abilityToggle.getAttribute('data-afcs-ability-type');
          var abilityKey = abilityToggle.getAttribute('data-afcs-ability-key');
          var abilityEquipped = abilityToggle.getAttribute('data-afcs-ability-equipped');
          if (abilityType && abilityKey) {
            afCsAjax('toggle_ability', {
              type: abilityType,
              key: abilityKey,
              equipped: abilityEquipped === '1' ? 1 : 0
            }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
            });
          }
          return;
        }

        var inventoryToggle = event.target.closest('[data-afcs-inventory-toggle]');
        if (inventoryToggle) {
          event.preventDefault();
          var itemType = inventoryToggle.getAttribute('data-afcs-item-type');
          var itemKey = inventoryToggle.getAttribute('data-afcs-item-key');
          var itemEquipped = inventoryToggle.getAttribute('data-afcs-item-equipped');
          if (itemType && itemKey) {
            afCsAjax('inventory_toggle_item', {
              type: itemType,
              key: itemKey,
              equipped: itemEquipped === '1' ? 1 : 0
            }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
            });
          }
          return;
        }

        var augEquip = event.target.closest('[data-afcs-augmentation-equip]');
        if (augEquip) {
          event.preventDefault();
          var augType = augEquip.getAttribute('data-afcs-augmentation-type');
          var augKey = augEquip.getAttribute('data-afcs-augmentation-key');
          var augDefaultSlot = augEquip.getAttribute('data-afcs-augmentation-slot-default') || '';
          var augSelect = augEquip.closest('.af-cs-augment-card') || augEquip.parentElement;
          var augSlotSelect = augSelect ? augSelect.querySelector('[data-afcs-augmentation-slot-select]') : null;
          if (augSlotSelect && !augSlotSelect.value && augSlotSelect.options && augSlotSelect.options.length === 2) {
            augSlotSelect.value = augSlotSelect.options[1].value;
          }
          var augSlot = augSlotSelect ? augSlotSelect.value : augDefaultSlot;
          if (augType && augKey && augSlot) {
            afCsAjax('equip_augmentation', {
              slot: augSlot,
              type: augType,
              key: augKey
            }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
            });
          }
          return;
        }

        var augUnequip = event.target.closest('[data-afcs-augmentation-unequip]');
        if (augUnequip) {
          event.preventDefault();
          var augSlotKey = augUnequip.getAttribute('data-afcs-augmentation-slot');
          var augKey = augUnequip.getAttribute('data-afcs-augmentation-key');
          if (augSlotKey) {
            afCsAjax('unequip_augmentation', { slot: augSlotKey, key: augKey || '' }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
            });
          }
          return;
        }

        var equipEquip = event.target.closest('[data-afcs-equipment-equip]');
        if (equipEquip) {
          event.preventDefault();
          var eqItemId = equipEquip.getAttribute('data-afcs-equipment-item-id');
          if (sheet.__afEquipmentDraftApi && sheet.__afEquipmentDraftApi.handleAction('equip', { itemId: eqItemId })) {
            return;
          }
          var eqSelectWrap = equipEquip.closest('.af-cs-augment-card') || equipEquip.parentElement;
          var eqSlotSelect = eqSelectWrap ? eqSelectWrap.querySelector('[data-afcs-equipment-slot-select]') : null;
          if (eqSlotSelect && !eqSlotSelect.value && eqSlotSelect.options && eqSlotSelect.options.length === 2) {
            eqSlotSelect.value = eqSlotSelect.options[1].value;
          }
          var eqSlot = eqSlotSelect ? eqSlotSelect.value : '';
          if (eqItemId) {
            afCsAjax('equip_equipment', { slot: eqSlot, item_id: eqItemId }).then(function (payload) {
              var occupied = payload && payload.replacement;
              if (!occupied) return payload;
              if (!window.confirm('Заменить экипированный предмет в слоте «' + occupied.label + '»?')) return null;
              return afCsAjax('equip_equipment', {
                slot: occupied.slot, item_id: eqItemId, replace_item_id: occupied.item_id
              });
            }).then(function (payload) {
              if (!payload) return;
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
            });
          }
          return;
        }

        var equipmentPreview = event.target.closest('[data-afcs-equipment-preview-trigger], [data-afcs-equipment-card]');
        if (equipmentPreview && !event.target.closest('button,select,option,input,textarea,a,label')) {
          event.preventDefault();
          var previewItemId = equipmentPreview.getAttribute('data-afcs-equipment-preview-trigger') || equipmentPreview.getAttribute('data-afcs-equipment-item-id') || '';
          var equipmentBlock = sheet.querySelector('[data-afcs-block="equipment"]');
          if (equipmentBlock && previewItemId) {
            equipmentBlock.querySelectorAll('[data-afcs-equipment-card]').forEach(function (card) {
              card.classList.toggle('is-active', (card.getAttribute('data-afcs-equipment-item-id') || '') === previewItemId);
            });
            equipmentBlock.querySelectorAll('[data-afcs-equipment-preview-item-id]').forEach(function (slot) {
              slot.classList.toggle('is-active', (slot.getAttribute('data-afcs-equipment-preview-item-id') || '') === previewItemId);
            });
          }
          return;
        }

        var equipUnequip = event.target.closest('[data-afcs-equipment-unequip]');
        if (equipUnequip) {
          event.preventDefault();
          var eqSlotKey = equipUnequip.getAttribute('data-afcs-equipment-slot');
          if (sheet.__afEquipmentDraftApi && sheet.__afEquipmentDraftApi.handleAction('unequip', { slot: eqSlotKey })) {
            return;
          }
          if (eqSlotKey) {
            afCsAjax('unequip_equipment', { slot: eqSlotKey }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
            });
          }
          return;
        }

        var equipSetActiveWeapon = event.target.closest('[data-afcs-equipment-set-active-weapon]');
        if (equipSetActiveWeapon) {
          event.preventDefault();
          var activeSlotKey = equipSetActiveWeapon.getAttribute('data-afcs-equipment-slot');
          if (sheet.__afEquipmentDraftApi && sheet.__afEquipmentDraftApi.handleAction('setActiveWeapon', { slot: activeSlotKey })) {
            return;
          }
          if (activeSlotKey) {
            afCsAjax('set_active_weapon', { slot: activeSlotKey }).then(function (payload) {
              if (isErrorPayload(payload)) {
                showInlineError(responseError(payload, 'Ошибка сохранения'));
                return;
              }
              clearInlineError();
              applyViewUpdate(payload);
            });
          }
          return;
        }
      });

      sheet.addEventListener('input', function (event) {
        // на всякий случай: если где-то остались видимые инпуты
        if (event.target && event.target.closest('[data-afcs-attr-input]')) {
          updatePool();
        }
      });

      sheet.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        var modal = sheet.querySelector('[data-afcs-attr-confirm-modal]');
        if (!modal || !modal.classList.contains('is-open')) return;
        event.preventDefault();
        closeAttributeConfirmModal();
      });

      updatePool();
      initAttributesUI();
      initAbilitiesUI();
      if (typeof initInventoryUI === 'function') initInventoryUI(sheet);
      initAugmentationUI();
      initEquipmentPreviewUI();
      initArpgUI();
    })();
  });
})();
