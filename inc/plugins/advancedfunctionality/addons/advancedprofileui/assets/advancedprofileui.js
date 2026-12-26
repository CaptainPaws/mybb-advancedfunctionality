(function () {
  'use strict';

  var APUI_CLASS_RE = /(^|\s)af-apui-/;
  var TAB_ROOT_SELECTOR = '[data-af-apui-tabs]';
  var POSTBIT_SELECTOR = '.af-apui-postbit';
  var POSTBIT_AUTHOR_SELECTOR = '.af-apui-postbit-author';
  var POSTBIT_USERDETAILS_SELECTOR = '.af-apui-postbit-userdetails';
  var STAT_ITEM_SELECTOR = '.af-apui-postbit-userdetails .af-apui-stat-item';
  var APUI_MODAL_OPENER_SELECTOR = [
    '.af-apui-profile-page [data-af-apui-modal-url]',
    '.af-apui-profile [data-af-apui-modal-url]',
    '.af-apui-member-profile [data-af-apui-modal-url]',
    '.af-apui-postbit [data-af-apui-modal-url]',
    TAB_ROOT_SELECTOR + ' [data-af-apui-modal-url]',
    '[data-af-apui-modal-owner="1"][data-af-apui-modal-url]',
    '[data-af-apui-owned-modal="1"][data-af-apui-modal-url]',
    '[data-af-apui-owned="1"][data-af-apui-modal-url]'
  ].join(', ');

  var modalState = {
    token: 0
  };

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function textOf(node) {
    return String(node && node.textContent ? node.textContent : '').replace(/\s+/g, ' ').trim();
  }

  function toArray(list) {
    return Array.prototype.slice.call(list || []);
  }

  function hasMeaningfulContent(node) {
    if (!node) {
      return false;
    }

    var clone = node.cloneNode(true);

    Array.prototype.forEach.call(
      clone.querySelectorAll('script, style, .af-apui-empty'),
      function (el) {
        if (el && el.parentNode) {
          el.parentNode.removeChild(el);
        }
      }
    );

    var html = clone.innerHTML
      .replace(/<!--[\s\S]*?-->/g, '')
      .replace(/<br\s*\/?>/gi, '')
      .replace(/&nbsp;/gi, '')
      .replace(/\s+/g, '');

    return html.length > 0;
  }

  function detectStatType(stat) {
    var labelEl = stat.querySelector('.af-apf-stat-label');
    var source = textOf(labelEl || stat).toLowerCase();

    if (!source) {
      return 'extra';
    }

    if (source.indexOf('зарегистр') !== -1 || source.indexOf('registered') !== -1) {
      return 'hidden';
    }

    if (source.indexOf('предупрежд') !== -1 || source.indexOf('warning') !== -1) {
      return 'hidden';
    }

    if (source.indexOf('сообщен') !== -1 || source.indexOf('posts') !== -1) {
      return 'posts';
    }

    if (source.indexOf('тем') !== -1 || source.indexOf('threads') !== -1) {
      return 'threads';
    }

    if (source.indexOf('репутац') !== -1 || source.indexOf('reputation') !== -1) {
      return 'reputation';
    }

    return 'extra';
  }

  function extractStatValue(stat) {
    var valueEl = stat.querySelector('.af-apf-stat-value');
    var raw = textOf(valueEl || stat);
    var match = raw.match(/[+\-]?\d[\d\s.,%]*/);
    return match ? match[0].trim() : raw;
  }

  function normalizePostbitUserDetails() {
    var wraps = document.querySelectorAll(POSTBIT_USERDETAILS_SELECTOR);
    if (!wraps.length) {
      return;
    }

    Array.prototype.forEach.call(wraps, function (wrap) {
      var stats = wrap.querySelectorAll('.af-apf-stat');
      if (!stats.length) {
        return;
      }

      Array.prototype.forEach.call(stats, function (stat) {
        stat.classList.remove(
          'af-apui-stat-posts',
          'af-apui-stat-threads',
          'af-apui-stat-reputation',
          'af-apui-stat-extra',
          'af-apui-stat-hidden'
        );

        stat.hidden = false;
        stat.style.display = '';

        var type = detectStatType(stat);

        if (type === 'hidden') {
          stat.classList.add('af-apui-stat-hidden');
          stat.hidden = true;
          stat.style.display = 'none';
          return;
        }

        if (type === 'posts' || type === 'threads' || type === 'reputation') {
          var number = extractStatValue(stat);
          var title = 'Сообщений';

          if (type === 'threads') {
            title = 'Тем';
          } else if (type === 'reputation') {
            title = 'Репутация';
          }

          stat.classList.add('af-apui-stat-' + type);
          stat.setAttribute('title', title);
          stat.innerHTML = '<span class="af-apui-stat-number">' + escapeHtml(number || '0') + '</span>';
          return;
        }

        stat.classList.add('af-apui-stat-extra');
      });
    });
  }

  function cleanupExtraPanel(root) {
    if (!root) {
      return;
    }

    var panel = root.querySelector('.af-apui-panel--extra');
    if (!panel) {
      return;
    }

    var adminCard = panel.querySelector('.af-apui-extra-admin-card');
    if (adminCard) {
      var adminBody = adminCard.querySelector('.af-apui-extra-admin-body');
      var adminHasContent = hasMeaningfulContent(adminBody);

      adminCard.hidden = !adminHasContent;
      adminCard.style.display = adminHasContent ? '' : 'none';
    }

    var actions = panel.querySelectorAll('.af-apui-extra-action');
    var visibleActions = 0;

    Array.prototype.forEach.call(actions, function (action) {
      var body = action.querySelector('.af-apui-extra-action__body');
      var hasContent = hasMeaningfulContent(body);

      action.hidden = !hasContent;
      action.style.display = hasContent ? '' : 'none';

      if (hasContent) {
        visibleActions++;
      }
    });

    var actionsCard = panel.querySelector('.af-apui-extra-actions-card');
    if (actionsCard) {
      var showActionsCard = visibleActions > 0;
      actionsCard.hidden = !showActionsCard;
      actionsCard.style.display = showActionsCard ? '' : 'none';
    }
  }

  function toggleEmptyState(panel) {
    var empty = panel.querySelector('.af-apui-empty');
    if (!empty) {
      return;
    }

    var clone = panel.cloneNode(true);
    var cloneEmpty = clone.querySelector('.af-apui-empty');
    if (cloneEmpty && cloneEmpty.parentNode) {
      cloneEmpty.parentNode.removeChild(cloneEmpty);
    }

    Array.prototype.forEach.call(
      clone.querySelectorAll('[hidden], [style*="display: none"]'),
      function (el) {
        if (el && el.parentNode) {
          el.parentNode.removeChild(el);
        }
      }
    );

    var hasContent = clone.innerHTML.replace(/\s+/g, '').length > 0;
    empty.style.display = hasContent ? 'none' : '';
  }

  function initTabs(root) {
    if (!root || root.__afApuiTabsInit) {
      return;
    }
    root.__afApuiTabsInit = true;

    var tabs = toArray(root.querySelectorAll('[data-tab]'));
    var panels = toArray(root.querySelectorAll('[data-panel]'));

    if (!tabs.length || !panels.length) {
      return;
    }

    function activate(name, updateHash) {
      tabs.forEach(function (tab) {
        var active = tab.getAttribute('data-tab') === name;
        tab.classList.toggle('is-active', active);
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
        tab.setAttribute('tabindex', active ? '0' : '-1');
      });

      panels.forEach(function (panel) {
        var active = panel.getAttribute('data-panel') === name;
        panel.classList.toggle('is-active', active);
        panel.hidden = !active;
        panel.style.display = active ? '' : 'none';

        if (active) {
          loadLazyPanel(panel);
          toggleEmptyState(panel);
        }
      });

      if (updateHash && window.history && typeof window.history.replaceState === 'function') {
        window.history.replaceState(null, '', '#af-tab-' + name);
      }
    }

    // Combat forms and keyset links stay inside the existing lazy panel.
    function navigateCombat(event, targetUrl) {
      var panel = root.querySelector('[data-panel="combat"]');
      if (!panel) return;
      var url = new URL(targetUrl, window.location.href);
      if (url.origin !== window.location.origin || url.searchParams.get('af_profile_tab') !== 'combat') return;
      event.preventDefault();
      if (panel.getAttribute('data-lazy-state') === 'loading') return;
      panel.setAttribute('data-lazy-url', url.href);
      panel.removeAttribute('data-lazy-state');
      loadLazyPanel(panel);
    }
    root.addEventListener('submit', function (event) {
      var form = event.target.closest('[data-af-acs-profile-filter]');
      if (!form || !form.closest('[data-panel="combat"]')) return;
      var url = new URL(form.action, window.location.href);
      url.search = new URLSearchParams(new FormData(form)).toString();
      navigateCombat(event, url.href);
    });
    root.addEventListener('click', function (event) {
      var link = event.target.closest('a[data-af-acs-profile-page]');
      if (!link || !link.closest('[data-panel="combat"]') || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      navigateCombat(event, link.href);
    });

    async function loadLazyPanel(panel) {
      var url = panel.getAttribute('data-lazy-url');
      if (!url || panel.getAttribute('data-lazy-state') === 'loaded' || panel.getAttribute('data-lazy-state') === 'loading') return;
      panel.setAttribute('data-lazy-state', 'loading');
      panel.setAttribute('aria-busy', 'true');
      panel.innerHTML = '<div class="af-apui-lazy-placeholder">Загрузка…</div>';
      try {
        var response = await fetch(url + (url.indexOf('?') === -1 ? '?' : '&') + 'af_profile_assets=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok) throw new Error('HTTP ' + response.status);
        var payload = (response.headers.get('Content-Type') || '').indexOf('application/json') !== -1 ? await response.json() : {html:await response.text(),assets:[]};
        var html = payload.html || '';
        if (!html.trim() || /<!doctype|<html[\s>]/i.test(html)) throw new Error('Invalid profile tab fragment');
        panel.innerHTML = html;
        for (var asset of payload.assets || []) await loadProfileAsset(asset);
        panel.setAttribute('data-lazy-state', 'loaded');
        if (panel.getAttribute('data-panel') === 'combat') {
          var heading = panel.querySelector('h2');
          if (heading) { heading.setAttribute('tabindex', '-1'); heading.focus({ preventScroll: true }); }
        }
        if (typeof window.AFAdvancedInventoryInit === 'function') window.AFAdvancedInventoryInit(panel);
        document.dispatchEvent(new CustomEvent('af:profile-tab-loaded', { detail: { panel: panel, tab: panel.getAttribute('data-panel') } }));
        activateRequestedSheetSection(panel);
      } catch (error) {
        panel.setAttribute('data-lazy-state', 'error');
        panel.innerHTML = '<div class="af-apui-empty" role="alert">Не удалось загрузить содержимое вкладки.</div>';
        if (panel.getAttribute('data-panel') === 'combat') {
          var retry = document.createElement('a'); retry.href = url; retry.textContent = 'Повторить загрузку';
          retry.setAttribute('data-af-acs-profile-page', ''); panel.appendChild(retry);
        }
        if (window.console && typeof window.console.error === 'function') console.error('[AdvancedProfileUI] lazy tab failed', error);
      } finally {
        panel.removeAttribute('aria-busy');
      }
    }

    function activateRequestedSheetSection(panel) {
      if (!panel || panel.getAttribute('data-panel') !== 'sheet') return;
      var section = '';
      try {
        section = (new URLSearchParams(window.location.search)).get('af_profile_section') || '';
      } catch (error) {}
      if (!section) return;

      var wanted = section === 'arsenal' ? ['arsenal', 'arpg-arsenal']
        : (section === 'talents' ? ['talents', 'arpg-talents'] : []);
      if (!wanted.length) return;

      var buttons = toArray(panel.querySelectorAll('[data-afcs-tab]'));
      var button = buttons.find(function (candidate) {
        return wanted.indexOf(candidate.getAttribute('data-afcs-tab')) !== -1;
      });
      if (button) button.click();
    }

    root.addEventListener('click', function (event) {
      var tab = event.target && event.target.closest ? event.target.closest('[data-tab]') : null;
      if (!tab || !root.contains(tab)) {
        return;
      }

      event.preventDefault();
      activate(tab.getAttribute('data-tab'), true);
    });

    root.addEventListener('keydown', function (event) {
      var current = event.target && event.target.closest ? event.target.closest('[data-tab]') : null;
      if (!current || !root.contains(current)) {
        return;
      }

      var index = tabs.indexOf(current);
      if (index === -1) {
        return;
      }

      var nextIndex = index;

      if (event.key === 'ArrowRight') {
        nextIndex = (index + 1) % tabs.length;
      } else if (event.key === 'ArrowLeft') {
        nextIndex = (index - 1 + tabs.length) % tabs.length;
      } else {
        return;
      }

      event.preventDefault();
      tabs[nextIndex].focus();
      activate(tabs[nextIndex].getAttribute('data-tab'), true);
    });

    var fromHash = (window.location.hash || '').replace('#af-tab-', '');
    var initial = tabs.some(function (tab) {
      return tab.getAttribute('data-tab') === fromHash;
    }) ? fromHash : 'info';

    activate(initial, false);
  }

  function ensureSharedModal() {
    var modal = document.querySelector('[data-af-apui-modal]');
    if (modal) {
      return {
        modal: modal,
        frame: modal.querySelector('[data-af-apui-modal-frame]'),
        title: modal.querySelector('[data-af-apui-modal-title]'),
        content: modal.querySelector('[data-af-apui-modal-content]')
      };
    }

    var wrap = document.createElement('div');
    wrap.className = 'af-cs-modal';
    wrap.setAttribute('data-af-apui-modal', '1');
    wrap.setAttribute('aria-hidden', 'true');
    wrap.innerHTML =
      '<div class="af-cs-modal__backdrop" data-af-apui-modal-close="1"></div>' +
      '<div class="af-cs-modal__dialog" role="dialog" aria-modal="true">' +
        '<div class="af-cs-modal__header">' +
          '<div class="af-cs-modal__title" data-af-apui-modal-title="1"></div>' +
          '<button type="button" class="af-cs-modal__close" data-af-apui-modal-close="1" aria-label="Закрыть">×</button>' +
        '</div>' +
        '<div class="af-cs-modal__body">' +
          '<div class="af-cs-modal__content" data-af-apui-modal-content="1" style="display:none;"></div>' +
        '</div>' +
      '</div>';

    (window.AFModalHost ? window.AFModalHost.mount(wrap) : document.body.appendChild(wrap));

    return {
      modal: wrap,
      frame: wrap.querySelector('[data-af-apui-modal-frame]'),
      title: wrap.querySelector('[data-af-apui-modal-title]'),
      content: wrap.querySelector('[data-af-apui-modal-content]')
    };
  }

  function normalizeModalUrl(url) {
    var raw = String(url || '').trim();
    if (!raw) {
      return '';
    }

    if (/action=af_charactersheet_api|action=cs_.*_ajax/i.test(raw)) {
      return '';
    }

    var hash = '';
    var hashIndex = raw.indexOf('#');

    if (hashIndex !== -1) {
      hash = raw.substring(hashIndex);
      raw = raw.substring(0, hashIndex);
    }

    var basePath = raw.split('?')[0].toLowerCase();

    if (/(^|\/)showthread\.php$/i.test(basePath)) {
      return raw + hash;
    }

    if (raw.indexOf('embed=1') === -1 && raw.indexOf('ajax=1') === -1) {
      raw += (raw.indexOf('?') === -1 ? '?' : '&') + 'ajax=1';
    }

    return raw + hash;
  }

  function normalizeFetchUrl(url) {
    var raw = String(url || '').trim();
    if (!raw) {
      return '';
    }

    var hashIndex = raw.indexOf('#');
    if (hashIndex !== -1) {
      raw = raw.substring(0, hashIndex);
    }

    return raw;
  }

  function setUniversalModalKind(modalParts, kind) {
    modalParts = modalParts || ensureSharedModal();

    var modal = modalParts && modalParts.modal ? modalParts.modal : null;
    if (!modal) {
      return;
    }

    var knownKinds = ['application', 'inventory', 'sheet', 'achievements', 'iframe'];
    var i;

    modal.removeAttribute('data-af-apui-modal-kind');
    modal.removeAttribute('data-af-modal-kind');

    for (i = 0; i < knownKinds.length; i++) {
      modal.classList.remove('af-cs-modal--' + knownKinds[i]);
    }

    kind = String(kind || '').trim().toLowerCase();
    if (!kind) {
      return;
    }

    modal.setAttribute('data-af-apui-modal-kind', kind);
    modal.setAttribute('data-af-modal-kind', kind);
    modal.classList.add('af-cs-modal--' + kind);
  }

  function isAjaxLikeUrl(url) {
    var raw = normalizeFetchUrl(url);
    if (!raw) {
      return false;
    }

    return /(?:^|[?&])(ajax=1|action=(?:af_charactersheet_api|cs_[^&]*_ajax))(?:&|$)/i.test(raw);
  }

  var sharedLoadingState = null;
  function startSharedLoading(modalParts, url) {
    if (window.AFCharacterSheetsTrigger) {
      sharedLoadingState = window.AFCharacterSheetsTrigger.beginLoading(
        modalParts.modal.querySelector('.af-cs-modal__body'), url
      );
    }
  }
  function finishSharedLoading() {
    if (sharedLoadingState) sharedLoadingState.finish();
  }
  function clearUniversalModalState(modalParts) {
    if (sharedLoadingState) sharedLoadingState.dispose();
    sharedLoadingState = null;
    modalParts = modalParts || ensureSharedModal();

    if (modalState.controller && typeof modalState.controller.abort === 'function') {
      modalState.controller.abort();
    }
    modalState.controller = null;

    setUniversalModalKind(modalParts, '');

    if (modalParts.frame) {
      modalParts.frame.onload = null;
      modalParts.frame.onerror = null;
      modalParts.frame.classList.remove('is-loaded');
      modalParts.frame.style.visibility = 'hidden';
      modalParts.frame.style.display = 'none';
      setFrameSrc(modalParts.frame, 'about:blank');
    }

    if (modalParts.content) {
      modalParts.content.innerHTML = '';
      modalParts.content.style.display = 'none';
    }
  }

  function absolutizeFragmentLinks(root, baseUrl) {
    if (!root || !root.querySelectorAll || !baseUrl) {
      return;
    }

    Array.prototype.forEach.call(root.querySelectorAll('[href], [src], [poster]'), function (el) {
      ['href', 'src', 'poster'].forEach(function (attr) {
        var value = el.getAttribute(attr);
        if (!value || /^(?:[a-z]+:|#|\/\/|data:|mailto:|tel:|javascript:)/i.test(value)) {
          return;
        }

        try {
          el.setAttribute(attr, new URL(value, baseUrl).toString());
        } catch (error) {
          return;
        }
      });

      if (el.tagName === 'IMG') {
        el.setAttribute('loading', 'lazy');
        el.setAttribute('decoding', 'async');
      }
    });
  }

  function extractApplicationFragment(htmlText, baseUrl, pid, selector) {
    var parser = new window.DOMParser();
    var doc = parser.parseFromString(String(htmlText || ''), 'text/html');
    var node = null;

    function querySafe(root, sel) {
      if (!root || !sel) {
        return null;
      }

      try {
        return root.querySelector(sel);
      } catch (error) {
        return null;
      }
    }

    function firstExisting(root, selectors) {
      var i;
      var found = null;

      for (i = 0; i < selectors.length; i++) {
        found = querySafe(root, selectors[i]);
        if (found) {
          return found;
        }
      }

      return null;
    }

    function resolveContentNode(root) {
      if (!root) {
        return null;
      }

      if (root.matches && root.matches(
        '.af-apui-postbit-message, .af-apui-postbit-content, .af-apui-message, .post_body, .post_content, .post_message, .postbit_message, .scaleimages'
      )) {
        return root;
      }

      return firstExisting(root, [
        '.af-apui-postbit-message',
        '.af-apui-postbit-content',
        '.af-apui-message',
        '.post_body',
        '.post_content',
        '.post_message',
        '.postbit_message',
        '.scaleimages'
      ]) || root;
    }

    if (selector) {
      node = querySafe(doc, selector);
    }

    if (!node && pid > 0) {
      node = firstExisting(doc, [
        '#post_' + pid,
        '[data-pid="' + pid + '"]',
        '#pid' + pid,
        'a[name="pid' + pid + '"]'
      ]);

      if (node && node.matches && node.matches('a[name], [id^="pid"]') && node.closest) {
        node = node.closest(
          '.af-apui-postbit, .post, .postbit, article, [id^="post_"], table, .tborder'
        ) || node;
      }
    }

    if (!node) {
      node = firstExisting(doc, [
        '.af-apui-postbit',
        '.post',
        '.postbit',
        'article[id^="post_"]',
        '[id^="post_"]',
        '.af-apui-postbit-message',
        '.af-apui-postbit-content',
        '.af-apui-message',
        '.post_body',
        '.post_content',
        '.post_message',
        '.postbit_message',
        '.scaleimages',
        '#content',
        'body'
      ]);
    }

    if (!node) {
      return '';
    }

    node = resolveContentNode(node);

    if (!node) {
      return '';
    }

    var clone = node.cloneNode(true);

    Array.prototype.forEach.call(
      clone.querySelectorAll('script, style, link[rel="stylesheet"], noscript, iframe'),
      function (el) {
        if (el && el.parentNode) {
          el.parentNode.removeChild(el);
        }
      }
    );

    absolutizeFragmentLinks(clone, baseUrl);

    var html = clone.innerHTML ? clone.innerHTML : '';
    if (!html && clone.outerHTML) {
      html = clone.outerHTML;
    }

    if (!html) {
      return '';
    }

    var ownerUid = parseInt(clone.getAttribute('data-af-apui-owner-uid') || clone.getAttribute('data-owner') || '0', 10) || 0;

    return '<div class="af-apui-application-fragment af-aa-context af-aa-context--application" data-af-apui-surface="application"' + (ownerUid > 0 ? ' data-af-apui-owner-uid="' + ownerUid + '"' : '') + '>' + html + '</div>';
  }

  function openApplicationModal(opener) {
    var rawFetchUrl = normalizeFetchUrl(
      opener.getAttribute('data-af-apui-fetch-url')
      || opener.getAttribute('data-af-apui-modal-url')
      || opener.getAttribute('href')
    );

    var fallbackUrl = normalizeFetchUrl(
      opener.getAttribute('href')
      || opener.getAttribute('data-af-apui-source-url')
      || rawFetchUrl
    );

    var fetchUrl = rawFetchUrl;

    if ((!fetchUrl || isAjaxLikeUrl(fetchUrl)) && fallbackUrl) {
      fetchUrl = fallbackUrl;
    }

    var selector = normalizeFetchUrl(opener.getAttribute('data-af-apui-fragment-selector'));
    var pid = parseInt(opener.getAttribute('data-af-apui-application-pid'), 10) || 0;
    var title = String(
      opener.getAttribute('data-af-apui-modal-title')
      || opener.getAttribute('title')
      || ''
    ).trim();

    if (!fetchUrl) {
      return;
    }

    var modalParts = ensureSharedModal();
    var token = ++modalState.token;

    modalParts.modal.classList.add('is-open');
    modalParts.modal.setAttribute('aria-hidden', 'false');
    setUniversalModalKind(modalParts, 'application');

    if (modalParts.title) {
      modalParts.title.textContent = title;
      modalParts.title.style.display = title ? '' : 'none';
    }

    clearUniversalModalState(modalParts);
    setUniversalModalKind(modalParts, 'application');

    if (!modalParts.content) {
      return;
    }

    modalParts.content.style.display = 'block';
    modalParts.content.innerHTML = '<div class="af-apui-modal-loading" role="status">Загрузка…</div>';
    startSharedLoading(modalParts, fallbackUrl);

    modalState.controller = typeof window.AbortController === 'function'
      ? new window.AbortController()
      : null;

    var fetchOptions = {
      credentials: 'same-origin'
    };

    if (modalState.controller) {
      fetchOptions.signal = modalState.controller.signal;
    }

    window.fetch(fetchUrl, fetchOptions)
      .then(function (response) {
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }

        return response.text();
      })
      .then(function (htmlText) {
        if (token !== modalState.token) {
          return;
        }

        var fragmentHtml = extractApplicationFragment(htmlText, fetchUrl, pid, selector);
        if (!fragmentHtml) {
          throw new Error('fragment_not_found');
        }

        modalParts.content.innerHTML = fragmentHtml;
        normalizeApplicationModalFragmentLayout(modalParts);
        finishSharedLoading();
      })
      .catch(function (error) {
        if (token !== modalState.token) {
          return;
        }

        if (error && error.name === 'AbortError') {
          return;
        }

        finishSharedLoading();
        modalParts.content.innerHTML =
          '<div class="af-apui-modal-error">' +
            '<p>Не удалось загрузить анкету в модалку.</p>' +
            (fallbackUrl
              ? '<p><a href="' + escapeHtml(fallbackUrl) + '">Открыть тему целиком</a></p>'
              : '') +
          '</div>';
      });
  }

  function normalizeApplicationModalFragmentLayout(modalParts) {
    if (!modalParts || !modalParts.modal || !modalParts.content) {
      return;
    }

    var kind = String(
      modalParts.modal.getAttribute('data-af-modal-kind')
      || modalParts.modal.getAttribute('data-af-apui-modal-kind')
      || ''
    ).trim().toLowerCase();

    if (kind !== 'application') {
      return;
    }

    var fragments = modalParts.content.querySelectorAll('.af-apui-application-fragment');
    if (!fragments.length) {
      return;
    }

    Array.prototype.forEach.call(fragments, function (fragment) {
      if (!fragment || !fragment.style) {
        return;
      }

      if (String(fragment.style.position || '').trim().toLowerCase() !== 'absolute') {
        return;
      }

      fragment.style.removeProperty('position');

      if (!String(fragment.getAttribute('style') || '').trim()) {
        fragment.removeAttribute('style');
      }
    });
  }

  function setFrameSrc(frame, value) {
    if (!frame) {
      return;
    }

    frame.setAttribute('src', value || 'about:blank');
  }

  function closeUniversalModal() {
    var modalParts = ensureSharedModal();
    modalState.token++;

    modalParts.modal.classList.remove('is-open');
    modalParts.modal.setAttribute('aria-hidden', 'true');

    if (modalParts.title) {
      modalParts.title.textContent = '';
      modalParts.title.style.display = 'none';
    }

    clearUniversalModalState(modalParts);
    document.dispatchEvent(new CustomEvent('af-element-effects-refresh'));
    if (modalState.opener && modalState.opener.isConnected) modalState.opener.focus();
  }

  function defer(fn) {
    if (typeof window.requestAnimationFrame === 'function') {
      window.requestAnimationFrame(fn);
      return;
    }

    window.setTimeout(fn, 0);
  }

  var lazyAssets = new Map();
  function loadProfileAsset(asset) {
    var url = new URL(asset.url, location.href);
    if (url.origin !== location.origin || !/\.(?:css|js)$/.test(url.pathname)) return Promise.reject(new Error('Недопустимый ресурс раздела.'));
    var key = url.origin + url.pathname;
    if (lazyAssets.has(key)) return lazyAssets.get(key);
    var existing = Array.from(document.querySelectorAll('script[src],link[rel="stylesheet"][href]')).some(function (node) {
      var old = new URL(node.src || node.href, location.href); return old.origin + old.pathname === key;
    });
    if (existing) return Promise.resolve();
    var promise = new Promise(function (resolve, reject) {
      var node = document.createElement(asset.type === 'css' ? 'link' : 'script');
      if (asset.type === 'css') { node.rel = 'stylesheet'; node.href = url.href; } else { node.src = url.href; node.async = false; }
      node.onload = resolve; node.onerror = function () { node.remove();lazyAssets.delete(key);reject(new Error('Не удалось загрузить оформление раздела.')); };
      document.head.appendChild(node);
    });
    lazyAssets.set(key, promise); return promise;
  }
  async function openProfileFragment(opener) {
    var parts = ensureSharedModal(), token = ++modalState.token;
    clearUniversalModalState(parts);
    parts.modal.classList.add('is-open'); parts.modal.setAttribute('aria-hidden', 'false');
    setUniversalModalKind(parts, opener.getAttribute('data-af-apui-quick-link') === 'application' ? 'application' : 'inventory');
    parts.title.textContent = opener.getAttribute('data-af-apui-modal-title') || '';
    parts.title.style.display = '';
    var dialog = parts.modal.querySelector('[role="dialog"]');
    if (dialog) dialog.setAttribute('aria-label', parts.title.textContent);
    parts.content.style.display = 'block'; parts.content.innerHTML = '<p role="status">Загрузка…</p>';
    parts.modal.querySelector('button[data-af-apui-modal-close]').focus();
    modalState.controller = new AbortController();
    try {
      var url = new URL(opener.getAttribute('data-af-apui-modal-url'), document.baseURI);
      if (url.origin !== location.origin) throw new Error('Содержимое недоступно.');
      var response = await fetch(url, {credentials:'same-origin', cache:'no-store', signal:modalState.controller.signal});
      if (!/application\/json/i.test(response.headers.get('Content-Type') || '')) throw new Error('Содержимое недоступно.');
      var payload = await response.json();
      if (!response.ok || typeof payload?.html !== 'string' || !payload.html.trim()) throw new Error(payload?.error || 'Содержимое недоступно.');
      if (token !== modalState.token) return;
      parts.content.innerHTML = payload.html;
      for (var asset of payload.assets || []) await loadProfileAsset(asset);
      if (token !== modalState.token) return;
      if (opener.getAttribute('data-af-apui-quick-link') === 'application') normalizeApplicationModalFragmentLayout(parts);
      if (window.AFAdvancedInventoryInit) window.AFAdvancedInventoryInit(parts.content);
      document.dispatchEvent(new CustomEvent('af-element-effects-refresh'));
    } catch (error) {
      if (token === modalState.token && error.name !== 'AbortError') { parts.content.innerHTML = '<p role="alert"></p>';parts.content.firstChild.textContent = error.message || 'Не удалось загрузить содержимое.'; }
    }
  }

  function openUniversalModal(url, title, kind) {
    var loadUrl = normalizeModalUrl(url);
    if (!loadUrl) {
      return;
    }

    var modalParts = ensureSharedModal();
    var token = ++modalState.token;
    var modalKind = String(kind || 'iframe').trim().toLowerCase();

    modalParts.modal.classList.add('is-open');
    modalParts.modal.setAttribute('aria-hidden', 'false');

    if (modalParts.title) {
      var safeTitle = String(title || '').trim();
      modalParts.title.textContent = safeTitle;
      modalParts.title.style.display = safeTitle ? '' : 'none';
    }

    clearUniversalModalState(modalParts);
    setUniversalModalKind(modalParts, modalKind);
    var dialog = modalParts.modal.querySelector('[role="dialog"]');
    if (dialog) dialog.setAttribute('aria-label', title || 'Содержимое');

    if (!modalParts.frame) {
      modalParts.frame = document.createElement('iframe');
      modalParts.frame.className = 'af-cs-modal__frame';
      modalParts.frame.setAttribute('data-af-apui-modal-frame', '1');
      modalParts.frame.setAttribute('title', title || 'Содержимое');
      modalParts.frame.setAttribute('src', 'about:blank');
      modalParts.modal.querySelector('.af-cs-modal__body').appendChild(modalParts.frame);
    }

    modalParts.modal.querySelector('button[data-af-apui-modal-close]').focus();
    modalParts.frame.style.display = 'block';
    modalParts.frame.style.visibility = 'hidden';
    if (modalParts.content) { modalParts.content.style.display = 'block'; modalParts.content.innerHTML = '<p role="status">Загрузка…</p>'; }
    startSharedLoading(modalParts, loadUrl);
    modalParts.frame.onerror = function () {
      if (token === modalState.token && sharedLoadingState) sharedLoadingState.fail();
    };
    modalParts.frame.onload = function () {
      if (token !== modalState.token) {
        return;
      }

      if (modalParts.frame.getAttribute('src') === 'about:blank') {
        return;
      }

      try { modalParts.frame.contentDocument.addEventListener('keydown', function(event) { if (event.key === 'Escape') { event.preventDefault(); closeUniversalModal(); }
        else if (event.key === 'Tab') {
          var nodes = Array.from(event.currentTarget.querySelectorAll('a[href],button,input,select,textarea')).filter(function(node) { return !node.disabled && node.getClientRects().length; });
          if (nodes.length && ((event.shiftKey && event.target === nodes[0]) || (!event.shiftKey && event.target === nodes[nodes.length-1]))) { event.preventDefault(); modalParts.modal.querySelector('button[data-af-apui-modal-close]').focus(); }
        } }); } catch (_) {}
      modalParts.frame.style.visibility = '';
      modalParts.frame.classList.add('is-loaded');
      if (modalParts.content) { modalParts.content.innerHTML = ''; modalParts.content.style.display = 'none'; }
      finishSharedLoading();
    };

    setFrameSrc(modalParts.frame, 'about:blank');

    defer(function () {
      if (token !== modalState.token) {
        return;
      }

      setFrameSrc(modalParts.frame, loadUrl);
    });
  }

  function isApuiOwnedNode(node) {
    while (node && node !== document && node !== document.documentElement) {
      if (node.nodeType !== 1) {
        node = node.parentNode;
        continue;
      }

      if (node.matches && (
        node.matches(TAB_ROOT_SELECTOR) ||
        node.matches(POSTBIT_SELECTOR) ||
        node.matches('.af-apui-profile-page') ||
        node.matches('.af-apui-profile') ||
        node.matches('.af-apui-member-profile') ||
        node.matches('[data-af-apui-modal-owner="1"], [data-af-apui-owned-modal="1"], [data-af-apui-owned="1"]')
      )) {
        return true;
      }

      if (node.className && APUI_CLASS_RE.test(String(node.className))) {
        return true;
      }

      node = node.parentNode;
    }

    return false;
  }

  function isApuiModalOpener(node) {
    if (!node || !node.matches || !node.matches('[data-af-apui-modal-url]')) {
      return false;
    }

    if (node.hasAttribute('data-af-apui-modal-owner') || node.hasAttribute('data-af-apui-owned-modal') || node.hasAttribute('data-af-apui-owned')) {
      return true;
    }

    return isApuiOwnedNode(node);
  }

  function initPostbitStatInteractions() {
    if (window.__afApuiPostbitStatInteractionsInit) {
      return;
    }

    var initialStats = document.querySelectorAll(STAT_ITEM_SELECTOR);
    if (!initialStats.length) {
      return;
    }

    window.__afApuiPostbitStatInteractionsInit = true;

    function ensureStatAccessibility(item) {
      if (!item) {
        return;
      }

      if (!item.hasAttribute('tabindex')) {
        item.setAttribute('tabindex', '0');
      }

      if (!item.hasAttribute('role')) {
        item.setAttribute('role', 'button');
      }

      if (!item.hasAttribute('aria-expanded')) {
        item.setAttribute('aria-expanded', 'false');
      }
    }

    function prepareStatsAccessibility(root) {
      var base = root && root.querySelectorAll ? root : document;
      Array.prototype.forEach.call(base.querySelectorAll(STAT_ITEM_SELECTOR), ensureStatAccessibility);
    }

    function closeAllStats(exceptNode) {
      Array.prototype.forEach.call(document.querySelectorAll(STAT_ITEM_SELECTOR + '.is-open'), function (item) {
        if (exceptNode && item === exceptNode) {
          return;
        }

        item.classList.remove('is-open');
        item.setAttribute('aria-expanded', 'false');
      });
    }

    prepareStatsAccessibility(document);

    document.addEventListener('click', function (event) {
      var target = event.target;
      var interactiveInsideValue = target && target.closest ? target.closest(
        '.af-apui-stat-item__value a, .af-apui-stat-item__value button, .af-apui-stat-item__value input, .af-apui-stat-item__value select, .af-apui-stat-item__value textarea, .af-apui-stat-item__value label'
      ) : null;

      if (interactiveInsideValue) {
        return;
      }

      var stat = target && target.closest ? target.closest(STAT_ITEM_SELECTOR) : null;

      if (!stat) {
        closeAllStats(null);
        return;
      }

      ensureStatAccessibility(stat);

      var opened = stat.classList.contains('is-open');
      closeAllStats(stat);

      if (opened) {
        stat.classList.remove('is-open');
        stat.setAttribute('aria-expanded', 'false');
        return;
      }

      stat.classList.add('is-open');
      stat.setAttribute('aria-expanded', 'true');
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') {
        closeAllStats(null);
        return;
      }

      var target = event.target;
      var stat = target && target.closest ? target.closest(STAT_ITEM_SELECTOR) : null;
      if (!stat) {
        return;
      }

      ensureStatAccessibility(stat);

      if (event.key !== 'Enter' && event.key !== ' ') {
        return;
      }

      event.preventDefault();

      var opened = stat.classList.contains('is-open');
      closeAllStats(stat);

      if (opened) {
        stat.classList.remove('is-open');
        stat.setAttribute('aria-expanded', 'false');
        return;
      }

      stat.classList.add('is-open');
      stat.setAttribute('aria-expanded', 'true');
    });

    document.addEventListener('focusin', function (event) {
      var target = event.target;
      var stat = target && target.closest ? target.closest(STAT_ITEM_SELECTOR) : null;
      if (stat) {
        ensureStatAccessibility(stat);
      }
    });
  }

  function initPostbitModalActions() {
    if (window.__afApuiPostbitModalInit) {
      return;
    }

    var hasApuiOpener = document.querySelector(APUI_MODAL_OPENER_SELECTOR);

    if (!hasApuiOpener) {
      return;
    }

    window.__afApuiPostbitModalInit = true;

    document.addEventListener('click', function (event) {
      var target = event.target;

      if (target && target.closest && target.closest('[data-af-apui-modal-close]')) {
        closeUniversalModal();
        return;
      }

      var opener = target && target.closest ? target.closest('[data-af-apui-modal-url]') : null;
      if (!isApuiModalOpener(opener)) {
        return;
      }

      if (opener.hasAttribute('data-afcs-open') || opener.hasAttribute('data-afcs-sheet')) {
        return;
      }

      event.preventDefault();
      modalState.opener = opener;

      var modalKind = String(opener.getAttribute('data-af-apui-modal-kind') || 'iframe').toLowerCase();

      if (modalKind === 'fragment') { openProfileFragment(opener); return; }
      if (modalKind === 'application') {
        openApplicationModal(opener);
        return;
      }

      openUniversalModal(
        opener.getAttribute('data-af-apui-modal-url'),
        opener.getAttribute('data-af-apui-modal-title'),
        modalKind
      );
    });

    document.addEventListener('keydown', function (event) {
      var openModal = document.querySelector('[data-af-apui-modal].is-open');
      if (event.key === 'Tab' && openModal && openModal.contains(event.target)) {
        var controls = Array.from(openModal.querySelectorAll('a[href],button,input,select,textarea,iframe')).filter(function (node) { return !node.disabled && node.getClientRects().length && getComputedStyle(node).visibility !== 'hidden'; });
        var first = controls[0], last = controls[controls.length-1];
        if (first && ((event.shiftKey && document.activeElement === first) || (!event.shiftKey && document.activeElement === last))) { event.preventDefault(); (event.shiftKey ? last : first).focus(); }
      }
      if (event.key === 'Escape') {
        var foreignDialog = event.target.closest && event.target.closest('[role="dialog"]');
        if (openModal && foreignDialog && !openModal.contains(foreignDialog)) return;
        var modal = document.querySelector('[data-af-apui-modal].is-open');
        if (modal) {
          closeUniversalModal();
        }
      }
    });
  }

  function clamp(value, min, max) {
    return Math.min(Math.max(value, min), max);
  }

  function initStickyPostbits() {
    if (window.__afApuiStickyPostbitsInit) {
      return;
    }

    var rows = toArray(document.querySelectorAll(POSTBIT_SELECTOR));
    if (!rows.length) {
      return;
    }

    var items = [];
    var stickyTop = 12;
    var rafId = 0;
    var refreshTimer = 0;

    function setAuthorTranslate(item, translateY) {
      if (translateY === item.lastTranslate) {
        return;
      }

      item.lastTranslate = translateY;

      if (!translateY) {
        item.author.style.removeProperty('transform');
        item.author.style.removeProperty('will-change');
        return;
      }

      item.author.style.willChange = 'transform';
      item.author.style.transform = 'translate3d(0, ' + translateY + 'px, 0)';
    }

    function collectRows() {
      items = toArray(document.querySelectorAll(POSTBIT_SELECTOR)).map(function (row) {
        var author = row.querySelector(POSTBIT_AUTHOR_SELECTOR);
        if (!author) {
          return null;
        }

        return {
          row: row,
          author: author,
          lastTranslate: null
        };
      }).filter(function (item) {
        return !!item;
      });
    }

    function updateOne(item) {
      if (!item || !item.row || !item.author) {
        return;
      }

      if (window.innerWidth <= 1024) {
        setAuthorTranslate(item, 0);
        return;
      }

      var rowHeight = item.row.offsetHeight;
      var authorHeight = item.author.offsetHeight;

      if (!rowHeight || !authorHeight) {
        setAuthorTranslate(item, 0);
        return;
      }

      if (rowHeight <= authorHeight + stickyTop + 12) {
        setAuthorTranslate(item, 0);
        return;
      }

      var scrollTop = window.pageYOffset || document.documentElement.scrollTop || 0;
      var rowRect = item.row.getBoundingClientRect();
      var rowTop = scrollTop + rowRect.top;
      var maxTranslate = Math.max(0, rowHeight - authorHeight);
      var wantedTranslate = scrollTop + stickyTop - rowTop;
      var translateY = clamp(wantedTranslate, 0, maxTranslate);

      setAuthorTranslate(item, translateY);
    }

    function updateAll() {
      rafId = 0;

      if (!items.length) {
        return;
      }

      items.forEach(updateOne);
    }

    function scheduleUpdate() {
      if (rafId) {
        return;
      }

      if (typeof window.requestAnimationFrame === 'function') {
        rafId = window.requestAnimationFrame(updateAll);
        return;
      }

      rafId = window.setTimeout(updateAll, 16);
    }

    function scheduleRefresh() {
      if (refreshTimer) {
        window.clearTimeout(refreshTimer);
      }

      refreshTimer = window.setTimeout(function () {
        refreshTimer = 0;
        collectRows();
        scheduleUpdate();
      }, 80);
    }

    collectRows();
    if (!items.length) {
      return;
    }

    window.__afApuiStickyPostbitsInit = true;

    window.addEventListener('scroll', scheduleUpdate, { passive: true });
    window.addEventListener('resize', scheduleRefresh);
    window.addEventListener('load', scheduleRefresh);
    window.addEventListener('orientationchange', scheduleRefresh);

    scheduleUpdate();
    window.setTimeout(scheduleRefresh, 180);
  }

  function boot() {
    var hasTabs = !!document.querySelector(TAB_ROOT_SELECTOR);
    var hasPostbitUserDetails = !!document.querySelector(POSTBIT_USERDETAILS_SELECTOR);
    var hasPostbits = !!document.querySelector(POSTBIT_SELECTOR);
    var hasApuiModalOpeners = !!document.querySelector(APUI_MODAL_OPENER_SELECTOR);

    if (hasPostbitUserDetails) {
      normalizePostbitUserDetails();
      initPostbitStatInteractions();
    }

    if (hasApuiModalOpeners) {
      initPostbitModalActions();
    }

    if (hasPostbits) {
      initStickyPostbits();
    }

    if (!hasTabs) {
      return;
    }

    Array.prototype.forEach.call(document.querySelectorAll(TAB_ROOT_SELECTOR), function (root) {
      cleanupExtraPanel(root);
      initTabs(root);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
  } else {
    boot();
  }
})();
