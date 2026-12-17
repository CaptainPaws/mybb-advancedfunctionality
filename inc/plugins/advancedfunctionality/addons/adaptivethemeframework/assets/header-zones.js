(() => {
    const root = document.querySelector('[data-atf-header-composition]');
    if (!root) return;

    const layouts = JSON.parse(root.dataset.atfHeaderComposition);
    const frame = root.querySelector('.atf-header-zones__frame');
    const hero = root.querySelector('.atf-header-zones__hero');
    const hasHeroBrand = !!hero.querySelector(':scope > [data-afn-hero-brand]');
    const grids = [
        hero.querySelector(':scope > [data-afn-zone="hero"]'),
        frame.querySelector(':scope > [data-afn-zone="panel"]'),
        root.querySelector(':scope > [data-afn-zone="below"]'),
    ];
    const parked = root.querySelector('[data-afn-parked]');
    const blocks = new Map();
    for (const container of [...grids, parked]) {
        for (const child of container.children) {
            if (child.id.startsWith('atf-header-')) blocks.set(child.id.slice('atf-header-'.length), child);
        }
    }

    const mobile = window.matchMedia(`(max-width: ${root.dataset.mobile}px)`);
    const tablet = window.matchMedia(`(max-width: ${root.dataset.tablet}px)`);
    let currentLayout = (layouts[root.dataset.accent] ?? layouts['']).desktop;

    function update() {
        const accent = document.documentElement.dataset.atfStyleAccent;
        const family = Object.hasOwn(layouts, accent) ? layouts[accent] : layouts[''];
        const mode = mobile.matches ? 'mobile' : (tablet.matches ? 'tablet' : 'desktop');
        const layout = family[mode];
        if (layout === currentLayout) return;
        currentLayout = layout;

        const focused = document.activeElement;
        const used = new Set();
        for (const grid of grids) {
            const content = document.createDocumentFragment();
            for (const [id, display] of Object.entries(layout[grid.dataset.afnZone])) {
                if (display.position === 'row') {
                    const row = document.createElement('div');
                    row.className = 'atf-hero-panel__break';
                    row.setAttribute('aria-hidden', 'true');
                    content.append(row);
                }
                const block = blocks.get(id);
                block.style.setProperty('--atf-hero-span', display.width);
                block.style.setProperty('--afn-layer', display.layer);
                block.dataset.afnStyle = display.style;
                content.append(block);
                used.add(id);
            }
            grid.hidden = !content.childElementCount;
            grid.replaceChildren(content);
        }
        for (const [id, block] of blocks) {
            if (!used.has(id)) parked.append(block);
        }
        hero.hidden = grids[0].hidden && !hasHeroBrand;
        frame.hidden = hero.hidden && grids[1].hidden;
        if (root.contains(focused) && !focused.closest('[hidden]')) focused.focus({ preventScroll: true });
    }

    mobile.addEventListener('change', update);
    tablet.addEventListener('change', update);
    new MutationObserver(update).observe(document.documentElement, { attributeFilter: ['data-atf-style-accent'] });
    update();
})();
