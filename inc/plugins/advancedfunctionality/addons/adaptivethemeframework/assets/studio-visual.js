(() => {
    'use strict';
    const atf = window.ATF ||= {};
    if (atf.visual || atf.components || atf.events) return;

    const root = document.documentElement;
    const selector = '[data-atf-component]';
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const mounted = new Map();
    const factories = new Map();
    const bus = new EventTarget();
    const types = new Set(['family:changed', 'component:mounted', 'component:updated',
        'component:unmounted', 'motion:changed']);
    const family = () => root.dataset.atfVisualFamily || '';
    const emit = (type, id) => bus.dispatchEvent(new CustomEvent(type, {
        detail: Object.freeze({version: 1, id, family: family()})
    }));
    function on(type, callback, signal) {
        if (!types.has(type) || typeof callback !== 'function') throw new TypeError('ATF_EVENT');
        const listener = event => callback(event.detail);
        bus.addEventListener(type, listener, {signal});
        return () => bus.removeEventListener(type, listener);
    }
    function limitedMotion() {
        return motion.matches || root.dataset.atfMotion === 'minimal';
    }
    function unmount(element) {
        const record = mounted.get(element);
        if (!record) return;
        mounted.delete(element);
        record.controller.abort();
        for (const cleanup of record.cleanup.reverse()) {
            try { cleanup(); } catch { console.warn('ATF_DISPOSE'); }
        }
        emit('component:unmounted', record.id);
    }
    function mount(element) {
        if (!element.matches(selector) || mounted.has(element) || !element.isConnected ||
            element.closest('[hidden], [aria-hidden="true"], dialog:not([open])')) return;
        const id = element.dataset.atfComponent;
        const factory = factories.get(id);
        if (!factory) return;
        const controller = new AbortController();
        const cleanup = [];
        const record = {id, controller, cleanup};
        mounted.set(element, record);
        const manage = fn => {
            if (controller.signal.aborted) fn();
            else cleanup.push(fn);
        };
        try {
            record.update = factory(element, Object.freeze({
                signal: controller.signal, manage,
                on: (type, cb) => on(type, cb, controller.signal),
                animate(frames, options) {
                    if (limitedMotion() || controller.signal.aborted || !element.animate) return null;
                    const animation = element.animate(frames, options);
                    if (typeof IntersectionObserver === 'function') {
                        let visible = false;
                        const sync = () => {
                            if (controller.signal.aborted || animation.playState === 'finished'
                                || animation.playState === 'idle') return;
                            if (!visible || document.hidden || limitedMotion()) animation.pause();
                            else if (animation.playState === 'paused') animation.play();
                        };
                        const visibility = new IntersectionObserver(entries => {
                            visible = entries[entries.length - 1].isIntersecting;
                            sync();
                        });
                        animation.pause();
                        visibility.observe(element);
                        document.addEventListener('visibilitychange', sync, {signal:controller.signal});
                        manage(() => visibility.disconnect());
                    }
                    manage(() => animation.cancel());
                    return animation;
                },
                delay(fn, ms) {
                    if (controller.signal.aborted) return;
                    const timer = setTimeout(fn, ms);
                    manage(() => clearTimeout(timer));
                }
            }));
            emit('component:mounted', id);
        } catch {
            unmount(element);
            console.warn('ATF_MOUNT');
        }
    }
    function update(element) {
        const record = mounted.get(element);
        if (!record) return mount(element);
        if (record.id !== element.dataset.atfComponent) {
            unmount(element);
            return mount(element);
        }
        try {
            if (typeof record.update === 'function') record.update();
            emit('component:updated', record.id);
        } catch { unmount(element); }
    }
    function scan(node) {
        if (node.nodeType !== 1) return;
        if (node.matches(selector)) mount(node);
        node.querySelectorAll(selector).forEach(mount);
    }
    function dispose(node) {
        for (const element of [...mounted.keys()]) {
            if (node.contains(element)) unmount(element);
        }
    }
    function register(id, factory) {
        if (factories.has(id) || typeof factory !== 'function') throw new TypeError('ATF_FACTORY');
        factories.set(id, factory);
        scan(root);
        return () => {
            if (factories.get(id) !== factory) return;
            factories.delete(id);
            for (const [element, record] of mounted) if (record.id === id) unmount(element);
        };
    }
    function refresh(type) {
        dispose(root);
        emit(type, family());
        scan(root);
    }
    const observer = new MutationObserver(records => {
        for (const change of records) {
            if (change.type === 'childList') {
                for (const node of change.removedNodes) dispose(node);
                for (const node of change.addedNodes) scan(node);
            } else if (change.target === root && change.attributeName === 'data-atf-motion') {
                refresh('motion:changed');
            } else if (change.target === root && change.attributeName === 'data-atf-visual-family') {
                refresh('family:changed');
            } else if (['hidden', 'open', 'aria-hidden'].includes(change.attributeName)) {
                dispose(change.target);
                scan(change.target);
            } else {
                update(change.target);
            }
        }
    });
    observer.observe(root, {subtree: true, childList: true, attributes: true,
        attributeFilter: ['hidden', 'open', 'aria-hidden', 'data-atf-visual-family', 'data-atf-component',
            'data-atf-state', 'data-atf-size', 'data-atf-motion']});
    motion.addEventListener('change', () => refresh('motion:changed'));
    atf.visual = Object.freeze({
        getFamily: family,
        getMotionPreference: () => limitedMotion() ? 'reduce' : 'normal',
        getToken: key => /^color\.[a-z-]+$/.test(key)
            ? getComputedStyle(document.body).getPropertyValue('--atf-' + key.replace('.', '-')).trim() : ''
    });
    atf.events = Object.freeze({on});
    atf.components = Object.freeze({register, mount, update, unmount, dispose});
})();
