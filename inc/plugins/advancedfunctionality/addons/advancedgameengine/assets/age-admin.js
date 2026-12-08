'use strict';

document.querySelectorAll('.af-age-root').forEach((root) => {
    const openHelp = () => {
        if (!/^#age-env-[a-z]+$/.test(window.location.hash)) return;
        const section = root.querySelector(window.location.hash);
        if (section) section.open = true;
    };
    window.addEventListener('hashchange', openHelp);
    openHelp();
    root.addEventListener('submit', (event) => event.target.setAttribute('aria-busy', 'true'));
    window.addEventListener('pageshow', () => root.querySelectorAll('form[aria-busy]').forEach((form) => form.removeAttribute('aria-busy')));
    root.addEventListener('click', async (event) => {
        const link = event.target.closest('a[href="#afe-confirm-server"], a[href="#afe-hosting-help"]');
        if (link) {
            const section = root.querySelector(link.hash);
            if (section) section.open = true;
        }
        const button = event.target.closest('button[data-af-age-copy]');
        if (!button) return;

        try {
            await navigator.clipboard.writeText(button.dataset.afAgeCopy);
            root.querySelector('.af-age-copy-feedback').textContent = root.dataset.copied;
        } catch {
            const code = button.closest('.af-age-code').querySelector('code');
            const selection = window.getSelection();
            const range = document.createRange();
            range.selectNodeContents(code);
            selection.removeAllRanges();
            selection.addRange(range);
            root.querySelector('.af-age-copy-feedback').textContent = root.dataset.copyManually;
        }
    });
});

document.querySelectorAll('.af-age-root').forEach((root) => {
    let busy = false;
    const wizard = () => root.querySelector('[data-af-age-installer]');

    root.addEventListener('change', (event) => {
        const input = event.target.closest('[data-installer-file]');
        if (!input) return;
        const output = input.form.querySelector('[data-installer-file-info]');
        const file = input.files[0];
        output.textContent = file ? file.name + ' · ' + new Intl.NumberFormat(undefined, {
            style: 'unit', unit: 'byte', unitDisplay: 'short',
        }).format(file.size) : '';
    });

    function lock(panel, locked) {
        panel.toggleAttribute('aria-busy', locked);
        panel.querySelectorAll('form').forEach((form) => {
            if (!locked) form.removeAttribute('aria-busy');
        });
        (panel.closest('[data-installer-management]') || panel).querySelectorAll('button, input[type=file]').forEach((element) => {
            element.disabled = locked;
        });
    }

    async function request(data) {
        const panel = wizard();
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), 90000);
        try {
            const response = await fetch(panel.dataset.url, {
                method: data ? 'POST' : 'GET',
                body: data,
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!response.ok) throw new Error('installer response');
            const document = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = document.querySelector('.af-age-root [data-af-age-installer]');
            const nextFirstRun = document.querySelector('.af-age-root #age-first-run');
            const management = panel.closest('[data-installer-management]');
            if (management) {
                const nextManagement = document.querySelector('.af-age-root [data-installer-management]');
                if (!next || !nextManagement) throw new Error('updater fragment');
                management.replaceWith(nextManagement);
            } else {
                if (!next || !nextFirstRun) throw new Error('installer fragment');
                panel.replaceWith(next);
                root.querySelector('#age-first-run').replaceWith(nextFirstRun);
            }
            lock(next, true);
            root.querySelector('[data-installer-announcement]').textContent = next.querySelector('[data-installer-feedback]').textContent;
            return next;
        } finally {
            window.clearTimeout(timer);
        }
    }

    function formData(form, action) {
        const data = new FormData();
        for (const element of form.elements) {
            if (!element.name) continue;
            if (element.type === 'hidden' || (element.type === 'checkbox' && element.checked)) data.append(element.name, element.value);
            if (element.type === 'file' && element.files[0]) data.append(element.name, element.files[0]);
        }
        data.set('installer_action', action);
        return data;
    }

    root.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-installer-form]');
        if (!form || !event.submitter || typeof fetch !== 'function') return;
        event.preventDefault();
        if (busy) return;
        const action = event.submitter.value;
        const autoList = event.submitter.hasAttribute('data-installer-auto-list');
        const initialStage = wizard().dataset.stage;
        const initialData = formData(form, action);
        busy = true;
        lock(wizard(), true);
        wizard().querySelector('[data-installer-feedback]').textContent = wizard().dataset.busy;
        try {
            let panel = await request(initialData);
            let advance = action === 'begin' || action === 'advance';
            if (autoList && panel.dataset.code === 'INSTALL_READY') {
                const selected = panel.querySelector('[data-installer-primary][value=begin]');
                if (selected) {
                    panel = await request(formData(selected.form, 'begin'));
                    advance = true;
                }
            }
            const operation = initialData.get('installer_operation') || panel.dataset.resultOperation;
            const seen = new Set();
            for (let step = 0; advance && operation && step < 12; ++step) {
                const {stage, code, received} = panel.dataset;
                if (panel.dataset.operation !== operation || panel.dataset.resultOperation !== operation
                    || code !== 'INSTALL_' + stage) break;
                const next = panel.querySelector('button[value=advance]');
                if (!next || next.form.querySelector('[data-installer-file]')) break;
                const checkpoint = stage + ':' + received;
                if (seen.has(checkpoint)) {
                    panel.querySelector('[data-installer-feedback]').textContent = panel.dataset.paused;
                    break;
                }
                seen.add(checkpoint);
                panel = await request(formData(next.form, 'advance'));
                if (step === 11 && panel.querySelector('button[value=advance]')) {
                    panel.querySelector('[data-installer-feedback]').textContent = panel.dataset.paused;
                }
            }
        } catch {
            // No mutation is retried automatically when its outcome is unknown.
            try {
                await request(null);
            } catch {
                // The current page still provides its native form and reload action.
            }
            wizard().querySelector('[data-installer-feedback]').textContent = wizard().dataset.lost;
        } finally {
            root.querySelector('[data-installer-announcement]').textContent = wizard().querySelector('[data-installer-feedback]').textContent;
            busy = false;
            lock(wizard(), false);
            if (initialStage !== 'INSTALLED' && wizard().dataset.stage === 'INSTALLED') {
                (root.querySelector('#age-first-run') || wizard()).focus();
            } else {
                wizard().focus();
            }
        }
    });
});
