(() => {
    const root = document.querySelector('[data-atf-header-composition]');
    if (!root) return;

    const layouts = JSON.parse(root.dataset.atfHeaderComposition);
    let previewLayouts;
    const designProperties = {'--atf-header-material':root.style.getPropertyValue('--atf-header-material'),
        '--atf-header-type':root.style.getPropertyValue('--atf-header-type')};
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

    function place(entries, target, used, permitted) {
        for (const [id, display] of Object.entries(entries)) {
            const block = blocks.get(id);
            if (!block || used.has(id) || !permitted.has(id)) continue;
            block.style.cssText = display.css;
            block.dataset.afnStyle = display.style;
            block.toggleAttribute('data-afn-auto', display.auto);
            block.toggleAttribute('data-afn-hide-title', display.hide_title);
            target.append(block);
            used.add(id);
        }
    }

    const mobile = Number(root.dataset.mobile);
    const tablet = Number(root.dataset.tablet);
    let currentLayout = layouts[root.dataset.afnMode];

    function update() {
        const width = root.clientWidth;
        if (!width) return;
        const mode = root.dataset.afnPreviewMode ?? (width <= mobile ? 'mobile' : (width <= tablet ? 'tablet' : 'desktop'));
        const layout = previewLayouts?.[mode] ?? layouts[mode];
        if (layout === currentLayout) return;
        currentLayout = layout;
        root.dataset.afnMode = mode;

        const focused = document.activeElement;
        const used = new Set();
        const baseline = layouts[mode];
        const permitted = new Set([...Object.values(baseline.hero).flatMap(Object.keys),
            ...Object.keys(baseline.panel), ...Object.keys(baseline.below)]);
        for (const grid of grids) {
            const content = document.createDocumentFragment();
            const zone = grid.dataset.afnZone;
            if (zone === 'hero') {
                for (const [band, entries] of Object.entries(layout.hero)) {
                    const group = document.createElement('div');
                    group.className = 'atf-hero-panel__grid';
                    group.dataset.afnBand = band;
                    place(entries, group, used, permitted);
                    content.append(group);
                }
            } else {
                place(layout[zone], content, used, permitted);
            }
            grid.hidden = !content.childElementCount;
            grid.replaceChildren(content);
        }
        if (previewLayouts && permitted.has('brand') && blocks.has('brand') && !used.has('brand')) {
            grids[0].prepend(blocks.get('brand'));
            grids[0].hidden = false;
            used.add('brand');
        }
        for (const [id, block] of blocks) {
            if (!used.has(id)) parked.append(block);
        }
        const emptyHero = grids[0].hidden && !hasHeroBrand;
        hero.toggleAttribute('data-afn-art-only', emptyHero && (layout.background ?? layouts[mode].background));
        hero.hidden = emptyHero && !(layout.background ?? layouts[mode].background);
        frame.hidden = hero.hidden && grids[1].hidden;
        if (root.contains(focused) && !focused.closest('[hidden]')) focused.focus({ preventScroll: true });
    }

    document.addEventListener('atf:header-preview', event => {
        previewLayouts = event.detail?.layouts;
        for (const [key, value] of Object.entries(designProperties)) {
            if (value) root.style.setProperty(key, value);
            else root.style.removeProperty(key);
        }
        const design = event.detail?.design;
        const fonts = {system:'system-ui', serif:'serif', mono:'monospace'};
        if (/^#[a-f0-9]{6}$/i.test(design?.material ?? '')) root.style.setProperty('--atf-header-material', design.material);
        if (Object.hasOwn(fonts, design?.typography)) root.style.setProperty('--atf-header-type', fonts[design.typography]);
        currentLayout = null;
        update();
    });
    if ('ResizeObserver' in window) new ResizeObserver(update).observe(root);
    else window.addEventListener('resize', update);
    update();
})();
