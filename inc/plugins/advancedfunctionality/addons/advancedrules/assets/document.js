(() => {
    const enhance = () => {
        const root = document.querySelector('[data-ar-document]');
        if (!root) return;
        const toc = root.querySelector('.ar-toc');
        const summary = toc?.querySelector('summary');
        const entries = [...root.querySelectorAll('[data-ar-entry]')];
        const links = new Map([...root.querySelectorAll('[data-ar-jump]')].map(link => [link.hash.slice(1), link]));
        const search = root.querySelector('[data-ar-search]');
        const input = search?.querySelector('input');
        const reset = search?.querySelector('button');
        const output = search?.querySelector('output');
        const empty = root.querySelector('[data-ar-empty]');
        const normalize = text => text.normalize('NFKC').toLocaleLowerCase().replace(/\s+/g, ' ').trim();
        const index = new Map(entries.map(entry => [entry, normalize(
            [...entry.querySelectorAll(':scope > [data-ar-text], :scope > header > [data-ar-text], :scope > details > [data-ar-text]')]
                .map(node => node.textContent).join(' ')
        )]));
        const opened = new Map();
        const originalEmptyText = empty.textContent;
        let current;
        let scheduled = false;
        let compact;

        const setCurrent = id => {
            if (id === current) return;
            links.get(current)?.removeAttribute('aria-current');
            current = id;
            links.get(id)?.setAttribute('aria-current', 'location');
        };

        const onScroll = () => {
            if (scheduled) return;
            scheduled = true;
            requestAnimationFrame(() => {
                scheduled = false;
                const offset = entries[0] ? parseFloat(getComputedStyle(entries[0]).scrollMarginBlockStart) + 8 : 8;
                let active;
                for (const entry of entries) {
                    if (entry.hidden) continue;
                    if (active && entry.getBoundingClientRect().top > offset) break;
                    active = entry;
                }
                setCurrent(active?.id);
            });
        };

        const syncToc = () => {
            if (!toc) return;
            const small = root.clientWidth < 43 * parseFloat(getComputedStyle(document.documentElement).fontSize);
            if (small === compact) return;
            compact = small;
            toc.open = !small;
            summary.tabIndex = small ? 0 : -1;
        };
        syncToc();
        if ('ResizeObserver' in window) new ResizeObserver(syncToc).observe(root);
        else window.addEventListener('resize', syncToc, { passive: true });
        summary?.addEventListener('click', event => { if (!compact) event.preventDefault(); });

        const filter = () => {
            const query = normalize(input.value);
            const matches = new Set();
            const visible = new Set();
            const included = new Set();
            const description = root.querySelector('[data-ar-document-description]');
            const descriptionMatches = query && description && normalize(description.textContent).includes(query);
            for (const entry of entries) {
                const parent = entry.parentElement.closest('[data-ar-entry]');
                if (query && index.get(entry).includes(query)) {
                    matches.add(entry);
                    included.add(entry);
                    for (let ancestor = entry; ancestor; ancestor = ancestor.parentElement.closest('[data-ar-entry]')) {
                        visible.add(ancestor);
                    }
                }
                if (descriptionMatches || included.has(parent)) {
                    visible.add(entry);
                    included.add(entry);
                }
            }
            for (const entry of entries) {
                entry.hidden = Boolean(query && !visible.has(entry));
                const link = links.get(entry.id);
                if (link) link.parentElement.hidden = entry.hidden;
                const details = entry.querySelector(':scope > details[data-ar-answer]');
                if (!details) continue;
                if (query) {
                    if (!opened.has(details)) opened.set(details, details.open);
                    if (matches.has(entry)) details.open = true;
                } else if (opened.has(details)) {
                    details.open = opened.get(details);
                }
            }
            if (!query) opened.clear();
            const count = matches.size + Number(Boolean(descriptionMatches));
            empty.hidden = query ? count > 0 : empty.dataset.arOriginalEmpty !== '1';
            empty.textContent = query ? empty.dataset.arNoResults : originalEmptyText;
            reset.hidden = !input.value;
            output.textContent = query ? root.dataset.arCount.replace('{count}', count) : '';
            onScroll();
        };

        const go = (id, focus) => {
            const target = document.getElementById(id);
            const entry = target?.dataset.arLegacy ? document.getElementById(target.dataset.arLegacy) : target;
            if (!entry || !root.contains(entry) || !entry.matches('[data-ar-entry]')) return;
            if (entry.hidden && input) {
                input.value = '';
                filter();
            }
            const details = entry.querySelector(':scope > details[data-ar-answer]');
            if (details) details.open = true;
            setCurrent(entry.id);
            if (focus) entry.focus({ preventScroll: true });
            entry.scrollIntoView({ block: 'start', behavior: focus && !matchMedia('(prefers-reduced-motion: reduce)').matches ? 'smooth' : 'instant' });
        };

        if (search) {
            search.hidden = false;
            input.addEventListener('input', filter);
            reset.addEventListener('click', () => {
                input.value = '';
                filter();
                input.focus();
            });
        }

        root.addEventListener('click', event => {
            const link = event.target.closest('[data-ar-jump], [data-ar-permalink]');
            if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            if (link.hasAttribute('data-ar-jump')) {
                event.preventDefault();
                if (compact) toc.open = false;
                if (location.hash !== link.hash) history.pushState(null, '', link.hash);
                go(link.hash.slice(1), true);
            } else if (navigator.clipboard?.writeText) {
                event.preventDefault();
                navigator.clipboard.writeText(link.href).then(() => {
                    link.title = root.dataset.arCopied;
                    link.setAttribute('aria-label', root.dataset.arCopied);
                }, () => {
                    if (location.hash !== link.hash) history.pushState(null, '', link.hash);
                    go(link.hash.slice(1), true);
                });
            }
        });
        if (navigator.clipboard?.writeText) {
            for (const link of root.querySelectorAll('[data-ar-permalink]')) {
                link.title = root.dataset.arCopy;
                link.setAttribute('aria-label', root.dataset.arCopy);
            }
        }
        window.addEventListener('hashchange', () => go(location.hash.slice(1), false));
        window.addEventListener('scroll', onScroll, { passive: true });
        if (location.hash) go(location.hash.slice(1), false);
        else onScroll();
        if (input?.value) filter();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhance, { once: true });
    else enhance();
})();
