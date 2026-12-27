(() => {
    'use strict';
    const data = document.querySelector('[data-atf-script-effects]');
    const output = document.querySelector('[data-atf-script-console]');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const controller = new AbortController();
    const animations = new Set();
    const maxOperations = 192;
    let operations = 0;
    let lines = 0;
    const frames = {
        fade: [{opacity: 0.35}, {opacity: 1}],
        glow: [{filter: 'brightness(1)'}, {filter: 'brightness(1.35)'}, {filter: 'brightness(1)'}],
        rise: [{opacity: 0.45, transform: 'translateY(6px)'}, {opacity: 1, transform: 'translateY(0)'}]
    };

    function effect(component, name, trigger, milliseconds) {
        if (controller.signal.aborted || ++operations > maxOperations
            || typeof component !== 'string' || !/^[a-z][a-z0-9.-]{0,95}$/.test(component)
            || !Object.hasOwn(frames, name) || !['load', 'hover'].includes(trigger)
            || !Number.isInteger(milliseconds) || milliseconds < 100 || milliseconds > 3000) return;
        for (const node of Array.from(document.querySelectorAll('[data-atf-component="' + component + '"]')).slice(0, 16)) {
            let running;
            const play = () => {
                if (reduced.matches || document.documentElement.dataset.atfMotion === 'minimal'
                    || animations.size >= 32 || running?.playState === 'running') return;
                try {
                    const animation = node.animate(frames[name], {duration: milliseconds, easing: 'ease-out'});
                    running = animation;
                    animations.add(animation);
                    animation.finished.then(() => animations.delete(animation), () => animations.delete(animation));
                } catch {
                    if (output) log(output.dataset.atfScriptExecutionError + ' · ' + component);
                }
            };
            if (trigger === 'hover') node.addEventListener('pointerenter', play, {signal: controller.signal});
            else play();
        }
    }

    function log(message) {
        if (!output || typeof message !== 'string' || lines++ >= 24) return;
        output.append(document.createTextNode(message.slice(0, 120) + '\n'));
    }

    addEventListener('pagehide', () => {
        controller.abort();
        for (const animation of animations) animation.cancel();
    }, {once: true});
    reduced.addEventListener('change', () => {
        if (reduced.matches) for (const animation of animations) animation.cancel();
    }, {signal: controller.signal});

    if (data) {
        for (const [operation, ...args] of JSON.parse(data.dataset.atfScriptEffects)) {
            if (operation === 'effect') effect(...args);
            else if (operation === 'log') log(...args);
        }
        const config = JSON.parse(document.querySelector('[data-atf-visual-config]')?.dataset.atfVisualConfig || '{}');
        const parentOrigin = document.querySelector('[data-atf-managed-origin]')?.dataset.atfManagedOrigin;
        if (parentOrigin && /^[a-f0-9]{32}$/.test(config.channel || '')) {
            parent.postMessage({version:1,type:'atf:script-preview-ready',channel:config.channel}, parentOrigin);
        }
    } else {
        window.ATFVisual = Object.freeze({effect, log});
    }
})();
