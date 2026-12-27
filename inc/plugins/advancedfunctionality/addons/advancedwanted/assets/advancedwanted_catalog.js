(function () {
    'use strict';

    if (!window.fetch || !window.history || !window.URL || !window.FormData) return;

    var request = null;
    var sequence = 0;

    function catalog() {
        return document.querySelector('[data-af-character-catalog="wanted"]');
    }

    function cleanUrl(input) {
        var url = new URL(input || window.location.href, window.location.href);
        url.hash = '';
        url.searchParams.delete('ajax');
        return url;
    }

    function urlFromForm(form) {
        var url = cleanUrl(form.action || window.location.href);
        url.search = '';
        new FormData(form).forEach(function (value, name) {
            value = String(value).trim();
            if (value) url.searchParams.append(name, value);
        });
        url.searchParams.delete('page');
        return url;
    }

    function load(input, push) {
        var root = catalog();
        if (!root) return false;

        var target = cleanUrl(input);
        var ajaxUrl = new URL(target.href);
        ajaxUrl.searchParams.set('ajax', '1');
        if (request && window.AbortController) request.abort();
        request = window.AbortController ? new AbortController() : null;
        var current = ++sequence;
        root.classList.add('is-loading');
        root.setAttribute('aria-busy', 'true');

        fetch(ajaxUrl.href, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: request ? request.signal : undefined
        }).then(function (response) {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.text();
        }).then(function (html) {
            if (current !== sequence) return;
            var shell = document.createElement('div');
            shell.innerHTML = html;
            var replacement = shell.querySelector('[data-af-character-catalog="wanted"]');
            if (!replacement) throw new Error('Invalid catalog response');
            var oldToggle = root.querySelector('.af-character-catalog__toggle');
            var newToggle = replacement.querySelector('.af-character-catalog__toggle');
            var focused = root.contains(document.activeElement) ? document.activeElement : null;
            if (oldToggle && newToggle && push) newToggle.checked = oldToggle.checked;
            root.replaceWith(replacement);
            if (focused && focused.name) {
                var form = replacement.querySelector('.af-character-catalog__form');
                var control = form && form.elements.namedItem(focused.name);
                if (control && !control.disabled && typeof control.focus === 'function') control.focus({ preventScroll: true });
            } else if (focused) {
                var selector = '.af-character-catalog__tabs [aria-current="page"]';
                if (focused.matches('[data-af-catalog-reset]')) selector = '[data-af-catalog-reset]';
                if (focused.closest('.af-character-catalog__pagination')) selector = '[data-af-catalog-count]';
                if (focused.matches('button[type="submit"]')) selector = 'button[type="submit"]';
                var focusTarget = replacement.querySelector(selector);
                if (focusTarget) focusTarget.focus({ preventScroll: true });
            }
            if (push) window.history.pushState({ afWanted: true }, '', target.href);
        }).catch(function (error) {
            if (error && error.name === 'AbortError') return;
            if (current !== sequence) return;
            window.location.assign(target.href);
        }).then(function () {
            var active = catalog();
            if (current === sequence && active) {
                active.classList.remove('is-loading');
                active.removeAttribute('aria-busy');
            }
        });
        return true;
    }

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('[data-af-character-catalog="wanted"] .af-character-catalog__form');
        if (!form) return;
        var target = urlFromForm(form);
        if (load(target, true)) event.preventDefault();
    });

    document.addEventListener('change', function (event) {
        var form = event.target.closest('[data-af-character-catalog="wanted"] .af-character-catalog__form');
        if (!form || !event.target.matches('select')) return;
        form.querySelectorAll('[data-depends-on]').forEach(function (child) {
            if (child.getAttribute('data-depends-on') === event.target.name) child.value = '';
        });
        var target = urlFromForm(form);
        if (load(target, true)) event.preventDefault();
    });

    document.addEventListener('click', function (event) {
        var link = event.target.closest('[data-af-character-catalog="wanted"] .af-character-catalog__tabs a, [data-af-character-catalog="wanted"] .af-character-catalog__pagination a, [data-af-character-catalog="wanted"] [data-af-catalog-reset]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (load(link.href, true)) event.preventDefault();
    });

    window.addEventListener('popstate', function () {
        load(window.location.href, false);
    });
}());
