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
        for (const block of container.querySelectorAll(':scope > .atf-hero-panel__block, :scope > [data-afn-band] > .atf-hero-panel__block')) {
            blocks.set(block.id.slice('atf-header-'.length), block);
        }
    }

    function place(entries, target, used) {
        for (const [id, display] of Object.entries(entries)) {
            if (display.break) {
                const row = document.createElement('div');
                row.className = 'atf-hero-panel__break';
                row.setAttribute('aria-hidden', 'true');
                target.append(row);
            }
            const block = blocks.get(id);
            block.style.cssText = display.css;
            block.dataset.afnStyle = display.style;
            block.toggleAttribute('data-afn-auto', display.auto);
            block.toggleAttribute('data-afn-hide-title', display.hide_title);
            target.append(block);
            used.add(id);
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
        root.dataset.afnMode = mode;

        const focused = document.activeElement;
        const used = new Set();
        for (const grid of grids) {
            const content = document.createDocumentFragment();
            const zone = grid.dataset.afnZone;
            if (zone === 'hero') {
                for (const [band, entries] of Object.entries(layout.hero)) {
                    const group = document.createElement('div');
                    group.className = 'atf-hero-panel__grid';
                    group.dataset.afnBand = band;
                    place(entries, group, used);
                    content.append(group);
                }
            } else {
                place(layout[zone], content, used);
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
