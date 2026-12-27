(() => {
    'use strict';

    const script = document.getElementById('af-acp-script');
    const theme = document.getElementById('af-acp-theme');
    const inner = document.getElementById('inner');

    function installShell() {
        const container = document.getElementById('container');
        const page = document.getElementById('page');
        const logo = document.getElementById('logo');
        const menu = document.getElementById('menu');
        const sidebar = document.getElementById('left_menu');
        const welcome = document.getElementById('welcome');
        const breadcrumb = document.querySelector('#content > .breadcrumb');
        if (!container || !page || !logo || !menu || !sidebar || !welcome || !breadcrumb || !inner) {
            return;
        }

        const navigation = document.createElement('aside');
        navigation.id = 'af-acp-sidebar';
        const navToggle = document.createElement('button');
        navToggle.className = 'af-acp-nav-toggle';
        navToggle.type = 'button';
        navToggle.setAttribute('aria-label', script.dataset.navigation);
        navToggle.setAttribute('aria-controls', navigation.id);
        navToggle.textContent = '☰';

        const topbar = document.createElement('div');
        topbar.className = 'af-acp-topbar';
        const mobileBrand = document.createElement('span');
        mobileBrand.className = 'af-acp-mobile-brand';
        mobileBrand.textContent = script.dataset.brand;
        topbar.append(navToggle, mobileBrand, breadcrumb, welcome);
        page.before(navigation, topbar);

        const brand = logo.querySelector('h1');
        if (brand) {
            const name = document.createElement('span');
            name.className = 'af-acp-site-name';
            const source = document.createElement('small');
            source.textContent = script.dataset.hint;
            name.textContent = script.dataset.brand;
            brand.replaceChildren(name, source);
        }

        const icons = JSON.parse(script.dataset.navigationIcons);
        const navIcons = {
            home: 'home', config: 'process', forum: 'forums', user: 'users',
            style: 'style', tools: 'maintenance', advancedfunctionality: 'platform', pluginloaderhub: 'installation',
        };
        function prependIcon(link, name) {
            if (!Object.hasOwn(icons, name)) return;
            const namespace = 'http://www.w3.org/2000/svg';
            const icon = document.createElementNS(namespace, 'svg');
            const path = document.createElementNS(namespace, 'path');
            path.setAttribute('d', icons[name]);
            icon.classList.add('af-acp-icon');
            icon.setAttribute('viewBox', '0 0 24 24');
            icon.setAttribute('fill', 'none');
            icon.setAttribute('stroke-width', '1.6');
            icon.setAttribute('stroke-linecap', 'round');
            icon.setAttribute('stroke-linejoin', 'round');
            icon.setAttribute('aria-hidden', 'true');
            icon.append(path);
            link.prepend(icon);
        }
        menu.querySelectorAll(':scope > ul > li > a').forEach(link => {
            const module = new URL(link.href).searchParams.get('module') ?? 'home';
            prependIcon(link, navIcons[module.split('-')[0]]);
        });
        const user = welcome.querySelector('a.username');
        const forum = welcome.querySelector('a.forum');
        const logout = welcome.querySelector('a.logout');
        if (user && forum && logout) {
            const account = document.createElement('div');
            account.className = 'af-dropdown af-acp-account';
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.id = 'af-acp-account-trigger';
            trigger.className = 'af-acp-account-toggle';
            trigger.dataset.afDropdown = 'af-acp-account-menu';
            trigger.setAttribute('popovertarget', 'af-acp-account-menu');
            trigger.setAttribute('aria-controls', 'af-acp-account-menu');
            trigger.setAttribute('aria-label', user.textContent);
            const initial = document.createElement('span');
            initial.className = 'af-acp-account-initial';
            initial.setAttribute('aria-hidden', 'true');
            initial.textContent = Array.from(user.textContent.trim())[0]?.toLocaleUpperCase() ?? '';
            const username = document.createElement('span');
            username.className = 'af-acp-account-name';
            username.textContent = user.textContent;
            trigger.append(initial, username);

            const panel = document.createElement('div');
            panel.id = 'af-acp-account-menu';
            panel.className = 'af-dropdown-panel';
            panel.setAttribute('popover', 'auto');
            panel.setAttribute('role', 'group');
            panel.setAttribute('aria-labelledby', trigger.id);
            const group = document.createElement('div');
            group.className = 'af-dropdown-group';
            const list = document.createElement('ul');
            [user, forum.cloneNode(true), logout].forEach((link, index) => {
                const item = document.createElement('li');
                if (index === 1) {
                    link.classList.remove('forum');
                    item.className = 'af-acp-mobile-forum';
                }
                item.append(link);
                list.append(item);
            });
            group.append(list);
            panel.append(group);
            account.append(trigger, panel);
            welcome.replaceChildren(forum, account);
            welcome.classList.add('af-acp-welcome');
        }

        menu.setAttribute('role', 'navigation');
        menu.setAttribute('aria-label', script.dataset.navigation);
        const current = menu.querySelector('a.active');
        navigation.append(logo, menu);
        if (current) {
            current.setAttribute('aria-current', 'page');
            current.parentElement.append(sidebar);
        } else {
            navigation.append(sidebar);
        }
        sidebar.querySelectorAll('li.active > a').forEach(link => link.setAttribute('aria-current', 'page'));
        if (script.dataset.appearanceUrl) {
            const appearance = document.createElement('a');
            appearance.className = 'af-acp-appearance';
            appearance.textContent = script.dataset.appearance;
            appearance.href = script.dataset.appearanceUrl;
            prependIcon(appearance, 'process');
            navigation.append(appearance);
        }

        const compact = matchMedia('(max-width: 56rem)');
        function setOpen(open) {
            navToggle.setAttribute('aria-expanded', String(open));
            navigation.hidden = !open;
        }
        setOpen(!compact.matches);
        compact.addEventListener('change', () => setOpen(!compact.matches));
        navToggle.addEventListener('click', () => setOpen(navigation.hidden));
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && compact.matches && !navigation.hidden
                && (navigation.contains(document.activeElement) || document.activeElement === navToggle)) {
                setOpen(false);
                navToggle.focus();
            }
        });
        page.classList.add('af-acp-workspace');
        container.classList.add('af-acp-shell');

        const nativeModule = /^(home|config|forum|user|style|tools)-/.test(theme.dataset.route);
        if (nativeModule && !inner.querySelector(':scope > h1, :scope > h2') && document.title.trim()) {
            const title = document.createElement('h1');
            title.className = 'af-native-title';
            title.textContent = document.title;
            inner.prepend(title);
        }

        if (theme.dataset.route === 'config-settings') {
            // Keep the native group-list wrapper and links used by MyBB's live settings search.
            document.querySelectorAll('#group_list > .border_wrapper > table.general').forEach(table => {
                const rows = Array.from(table.rows);
                const entries = rows.slice(1);
                if (!entries.length || !entries.every(row => row.cells.length === 1
                    && row.cells[0].querySelector(':scope > strong > a'))) {
                    return;
                }
                const list = document.createElement('ul');
                list.className = 'af-settings-groups';
                list.setAttribute('aria-label', rows[0].textContent.trim());
                entries.forEach(row => {
                    const tile = document.createElement('li');
                    const cell = row.cells[0];
                    const link = cell.querySelector('a');
                    const description = cell.querySelector('small');
                    const count = link.parentElement.nextSibling;
                    link.classList.add('af-settings-group-title');
                    tile.append(link);
                    if (description) tile.append(description);
                    if (count instanceof Text && count.textContent.trim()) {
                        const detail = document.createElement('small');
                        detail.textContent = count.textContent.trim();
                        tile.append(detail);
                    }
                    list.append(tile);
                });
                table.replaceWith(list);
            });
        }

        const action = new URL(location.href).searchParams.get('action');
        if (theme.dataset.route === 'home-dashboard' && !action) {
            const table = Array.from(inner.querySelectorAll(':scope > .border_wrapper > table.general')).find(candidate => {
                const rows = Array.from(candidate.rows);
                return rows.length >= 5 && rows[0].cells.length === 2
                    && Array.from(rows[0].cells).every(cell => cell.tagName === 'TH' && cell.colSpan === 2)
                    && rows.slice(1, 5).every(row => row.cells.length === 4);
            });
            if (table) {
                const cards = document.createElement('dl');
                cards.className = 'af-dashboard-metrics';
                cards.setAttribute('aria-label', table.rows[0].cells[1].textContent);
                table.rows[0].cells[1].remove();
                for (const row of Array.from(table.rows).slice(1, 5)) {
                    const card = document.createElement('div');
                    const name = document.createElement('dt');
                    const value = document.createElement('dd');
                    const [, , label, data] = Array.from(row.cells);
                    name.append(...label.childNodes);
                    value.append(...data.childNodes);
                    card.append(name, value);
                    cards.append(card);
                    label.remove();
                    data.remove();
                }
                table.closest('.border_wrapper').before(cards);
            }
        }

        if (theme.dataset.route === 'config-plugins' && !action) {
            const rows = Array.from(inner.querySelectorAll(':scope > .border_wrapper > table.general tr'))
                .filter(row => row.cells.length > 1 && row.cells[0].querySelector(':scope > strong'));
            const tabs = inner.querySelector(':scope > .nav_tabs');
            if (rows.length && tabs) {
                const search = document.createElement('input');
                search.type = 'search';
                search.className = 'af-native-search';
                search.placeholder = script.dataset.pluginSearch;
                search.setAttribute('aria-label', script.dataset.pluginSearch);
                const status = document.createElement('span');
                status.className = 'af-plugin-search-status';
                status.setAttribute('role', 'status');
                search.addEventListener('input', () => {
                    const term = search.value.trim().toLocaleLowerCase();
                    let matches = 0;
                    rows.forEach(row => {
                        row.hidden = !row.cells[0].textContent.toLocaleLowerCase().includes(term);
                        matches += Number(!row.hidden);
                    });
                    status.textContent = term && !matches ? script.dataset.noPlugins : '';
                });
                tabs.after(search, status);
            }
        }

        if (theme.dataset.route === 'tools-system_health' && !action) {
            const tiles = document.createElement('nav');
            tiles.className = 'af-tools-shortcuts';
            sidebar.querySelectorAll('a[href]').forEach(link => {
                const module = new URL(link.href).searchParams.get('module');
                if (['tools-adminlog', 'tools-tasks', 'tools-backupdb', 'tools-cache'].includes(module)) {
                    tiles.append(link.cloneNode(true));
                }
            });
            if (tiles.childElementCount) inner.querySelector('.af-native-title')?.after(tiles);
        }
    }

    function installDropdowns() {
        const nativePopover = typeof HTMLElement.prototype.showPopover === 'function';
        let open = null;

        function place() {
            if (!open) return;
            const {button, panel} = open;
            const rect = button.getBoundingClientRect();
            const viewport = window.visualViewport;
            const left = viewport?.offsetLeft ?? 0;
            const top = viewport?.offsetTop ?? 0;
            const right = left + (viewport?.width ?? document.documentElement.clientWidth);
            const bottom = top + (viewport?.height ?? window.innerHeight);
            const gap = 8;
            const below = bottom - rect.bottom - gap * 2;
            const above = rect.top - top - gap * 2;
            const up = panel.scrollHeight > below && above > below;
            panel.style.maxWidth = Math.max(0, right - left - gap * 2) + 'px';
            panel.style.maxHeight = Math.max(36, up ? above : below) + 'px';
            panel.style.left = Math.max(left + gap, Math.min(rect.right - panel.offsetWidth,
                right - panel.offsetWidth - gap)) + 'px';
            panel.style.top = Math.max(top + gap, up ? rect.top - panel.offsetHeight - gap : rect.bottom + gap) + 'px';
        }

        function close(restoreFocus) {
            if (!open) return;
            const {button, panel, parent} = open;
            open = null;
            if (nativePopover && panel.matches(':popover-open')) panel.hidePopover();
            panel.removeAttribute('data-af-open');
            if (!nativePopover) parent.append(panel);
            button.setAttribute('aria-expanded', 'false');
            if (restoreFocus) button.focus({preventScroll: true});
        }

        document.querySelectorAll('[data-af-dropdown]').forEach(button => {
            const panel = document.getElementById(button.dataset.afDropdown);
            if (!panel) return;
            const parent = panel.parentElement;
            const items = () => Array.from(panel.querySelectorAll('a[href], button:not(:disabled)')).filter(action => action.getClientRects().length);
            function show(last = false) {
                close(false);
                open = {button, panel, parent};
                if (nativePopover) panel.showPopover();
                else document.body.append(panel);
                panel.setAttribute('data-af-open', '');
                button.setAttribute('aria-expanded', 'true');
                place();
                const actions = items();
                actions[last ? actions.length - 1 : 0]?.focus({preventScroll: true});
            }

            button.setAttribute('aria-expanded', 'false');
            button.addEventListener('click', event => {
                event.preventDefault();
                if (open?.button === button) close(true);
                else show();
            });
            button.addEventListener('keydown', event => {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    show(event.key === 'ArrowUp');
                }
            });
            panel.addEventListener('keydown', event => {
                const actions = items();
                const index = actions.indexOf(document.activeElement);
                const destinations = {
                    ArrowDown: (index + 1) % actions.length,
                    ArrowUp: (index + actions.length - 1) % actions.length,
                    Home: 0,
                    End: actions.length - 1,
                };
                if (Object.hasOwn(destinations, event.key)) {
                    event.preventDefault();
                    actions[destinations[event.key]]?.focus();
                }
            });
            panel.addEventListener('click', event => {
                if (event.target.closest('a[href]')) close(true);
            });
            panel.addEventListener('submit', event => {
                if (!event.defaultPrevented) close(true);
            });
            panel.addEventListener('toggle', () => {
                if (nativePopover && open?.panel === panel && !panel.matches(':popover-open')) close(false);
            });
        });

        document.addEventListener('pointerdown', event => {
            if (open && !open.panel.contains(event.target) && !open.button.contains(event.target)) close(false);
        });
        document.addEventListener('focusin', event => {
            if (open && !open.panel.contains(event.target) && !open.button.contains(event.target)) close(false);
        });
        document.addEventListener('keydown', event => {
            if (open && event.key === 'Escape') {
                event.preventDefault();
                close(true);
            }
        });
        window.addEventListener('scroll', place, {passive: true});
        window.addEventListener('resize', place);
        window.visualViewport?.addEventListener('resize', place);
        window.visualViewport?.addEventListener('scroll', place);
    }

    function installCatalogReturn() {
        const catalog = document.querySelector('[data-af-catalog]');
        if (!catalog) return;
        const key = 'af-addon-scroll:' + location.pathname;
        const params = new URL(location.href).searchParams;
        const result = params.get('af_return');
        if (result) {
            try {
                const saved = JSON.parse(sessionStorage.getItem(key));
                if (saved?.id === 'af-addon-' + result
                    && saved.search === (params.get('af_search') ?? '')
                    && saved.filter === (params.get('af_state') ?? '')
                    && Date.now() - saved.time < 30 * 60 * 1000) {
                    sessionStorage.removeItem(key);
                    const target = document.getElementById(saved.id);
                    const visible = target?.matches('[data-af-addon]') ? target : document.getElementById(saved.nearby);
                    const restore = () => {
                        if (visible) {
                            window.scrollBy(0, visible.getBoundingClientRect().top - (visible === target ? saved.top : saved.nearbyTop));
                            visible.setAttribute('tabindex', '-1');
                            visible.focus({preventScroll: true});
                        } else {
                            window.scrollTo(0, saved.y);
                        }
                    };
                    if (document.readyState === 'complete') requestAnimationFrame(restore);
                    else window.addEventListener('load', () => requestAnimationFrame(restore), {once: true});
                }
            } catch {
                // Session storage can be disabled. The server still returns to the card anchor.
            }
        }

        function remember(element, card = element.closest('[data-af-addon]')) {
            if (!card) return;
            const nearby = card.nextElementSibling ?? card.previousElementSibling;
            try {
                sessionStorage.setItem(key, JSON.stringify({
                    id: card.id,
                    top: card.getBoundingClientRect().top,
                    nearby: nearby?.id,
                    nearbyTop: nearby?.getBoundingClientRect().top,
                    y: window.scrollY,
                    time: Date.now(),
                    search: params.get('af_search')?.trim() ?? '',
                    filter: params.get('af_state') ?? '',
                }));
            } catch {
                // Session storage can be disabled.
            }
        }
        document.addEventListener('submit', event => {
            if (!event.target.matches('[data-af-lifecycle]')) return;
            const id = event.target.elements.addon.value;
            remember(event.target, document.getElementById('af-addon-' + id));
        }, true);
        catalog.addEventListener('click', event => {
            const link = event.target.closest('a[href]');
            if (link && new URL(link.href).searchParams.get('af_view') === 'lifecycle_confirm') remember(link);
        }, true);
        document.addEventListener('click', event => {
            // Also catch links in a dropdown moved to body for non-Popover browsers.
            const link = event.target.closest('.af-dropdown-panel a[href]');
            if (!link || catalog.contains(link)) return;
            const url = new URL(link.href);
            if (url.searchParams.get('af_view') === 'lifecycle_confirm') {
                remember(link, document.getElementById('af-addon-' + url.searchParams.get('addon')));
            }
        }, true);
    }

    function installToasts() {
        const messages = document.querySelectorAll('#inner > [id="flash_message"].success, [data-af-filtered]');
        if (!messages.length) return;
        const region = document.createElement('div');
        region.className = 'af-toast-region';
        region.setAttribute('aria-live', 'polite');
        document.body.append(region);

        messages.forEach(message => {
            const toast = document.createElement('div');
            toast.className = 'af-toast';
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'af-toast-close';
            close.textContent = '×';
            close.setAttribute('aria-label', script.dataset.close);
            toast.append(message, close);
            region.append(toast);
            let timer;
            function dismiss() {
                clearTimeout(timer);
                const restoreFocus = toast.contains(document.activeElement);
                toast.remove();
                if (restoreFocus && inner) {
                    inner.setAttribute('tabindex', '-1');
                    inner.focus({preventScroll: true});
                }
                if (!region.childElementCount) region.remove();
            }
            close.addEventListener('click', dismiss);

            if (!message.hasAttribute('data-af-filtered')) {
                const cancel = () => clearTimeout(timer);
                const schedule = () => {
                    cancel();
                    if (!toast.matches(':hover, :focus-within')) timer = setTimeout(dismiss, 6500);
                };
                toast.addEventListener('pointerenter', cancel);
                toast.addEventListener('pointerleave', schedule);
                toast.addEventListener('focusin', cancel);
                toast.addEventListener('focusout', () => queueMicrotask(schedule));
                schedule();
            }
        });
    }

    if (theme) installShell();
    installCatalogReturn();
    document.documentElement.classList.add('af-acp-enhanced');
    installDropdowns();
    installToasts();
})();
