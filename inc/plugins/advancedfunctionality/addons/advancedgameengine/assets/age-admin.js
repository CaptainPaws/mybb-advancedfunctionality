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
