(() => {
    'use strict';
    const atf = window.ATF ||= {};
    if (atf.visual || atf.components || atf.events) return;

    const root = document.documentElement;
    const config = JSON.parse(document.querySelector('[data-atf-visual-config]')?.dataset.atfVisualConfig || '{}');
    const previewOrigin = document.querySelector('meta[data-atf-managed-origin]')?.dataset.atfManagedOrigin || config.origin;
    const origin = previewOrigin ? new URL(previewOrigin).origin : '';
    const selector = '[data-atf-component]';
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const mounted = new Map();
    const factories = new Map();
    const effects = new Map();
    const disposed = new WeakSet();
    const suspended = new WeakSet();
    const bus = new EventTarget();
    const diagnostics = [];
    const types = new Set(['family:changed','component:registered','component:mounted','component:updated',
        'component:suspended','component:unmounted','component:disposed','preferences:changed','motion:changed','asset:ready']);
    const family = () => root.dataset.atfVisualFamily || config.family || '';
    const motionMode = () => root.dataset.atfMotion || config.motion || 'full';
    const scopedMotion = element => {
        const capped = level => element?.closest('[data-atf-personal-motion="' + level + '"],[data-atf-element-motion="' + level + '"]');
        if (motionMode() === 'minimal' || capped('minimal')) return 'minimal';
        return motionMode() === 'moderate' || capped('moderate') ? 'moderate' : 'full';
    };
    const limitedMotion = element => motion.matches || scopedMotion(element) === 'minimal';
    const modal = () => window.AFModalHost?.get?.();
    let modalLink;
    let modalReady, cancelModal;
    const modalStates = new WeakMap();

    function report(code, id = '') {
        const value = Object.freeze({version:1, code, id, message: config.messages?.[code] || 'ATF_' + code.toUpperCase()});
        if (config.channel && diagnostics.some(item => item.id === id && item.code === code)) return;
        if (diagnostics.length >= 50) diagnostics.shift();
        diagnostics.push(value);
        const output = document.querySelector('[data-atf-preview-diagnostics]');
        if (output) output.textContent = value.message;
        if (config.channel && origin) window.parent.postMessage(
            {version:1,channel:config.channel,type:'visual-diagnostic',value},origin);
    }

    function emit(type, id, facts = {}) {
        bus.dispatchEvent(new CustomEvent(type, {detail:Object.freeze({version:1,id,family:family(), ...facts})}));
    }

    function on(type, callback, signal) {
        if (!types.has(type) || typeof callback !== 'function') throw new TypeError('ATF_EVENT');
        const listener = event => {
            try { callback(event.detail); } catch { report('listener', type); }
        };
        bus.addEventListener(type, listener, {signal});
        return () => bus.removeEventListener(type, listener);
    }

    function permittedFamily() {
        return !config.family || config.family === family();
    }

    // The AF response authorizes the link on the caller page. Fragments never
    // supply executable URLs or add an independent network/asset registry.
    function ensure(group) {
        if (!permittedFamily() || !['base','modal'].includes(group)) return Promise.resolve(false);
        if (group === 'base') return Promise.resolve(true);
        if (modalReady) return modalReady;
        const registered = document.querySelector('template[data-atf-visual-modal-css]');
        const source = registered?.content.querySelector('link[rel="stylesheet"]');
        if (!source) return Promise.resolve(true);
        const url = new URL(source.getAttribute('href'), document.baseURI);
        if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) {
            report('asset', group);
            return Promise.resolve(false);
        }
        if ([...document.querySelectorAll('link[rel="stylesheet"]')].some(link => link.href === url.href)) {
            return Promise.resolve(true);
        }
        const link = source.cloneNode(false);
        modalLink = link;
        modalReady = new Promise(resolve => {
            cancelModal = () => resolve(false);
            link.addEventListener('load', () => {
                const current = modalLink === link && permittedFamily();
                if (current) {
                    cancelModal = null;
                    emit('asset:ready', group);
                }
                resolve(current);
            }, {once:true});
            link.addEventListener('error', () => {
                report('asset',group);
                link.remove();
                if (modalLink === link) {
                    modalLink = null;
                    modalReady = null;
                    cancelModal = null;
                }
                resolve(false);
            }, {once:true});
        });
        document.head.append(link);
        return modalReady;
    }

    function visible(element) {
        if (!element.isConnected || !permittedFamily()
            || element.closest('[hidden], [inert], [aria-hidden="true"], dialog:not([open])')) return false;
        if (!element.getClientRects().length || getComputedStyle(element).visibility === 'hidden') return false;
        // Some legacy providers close only by toggling a class on their host.
        const boundary = element.closest('[role="dialog"],dialog,[data-atf-visual-modal]');
        if (boundary && Number(getComputedStyle(boundary).opacity) === 0) return false;
        if (modal()?.contains(element)) {
            for (let node = element; node && node !== modal(); node = node.parentElement) {
                if (window.AFModalHost?.isProvider?.(node) && Number(getComputedStyle(node).opacity) === 0) return false;
            }
        }
        return true;
    }

    function syncModals() {
        const owner = window.AFModalHost;
        const effectsOwner = window.afElementEffects;
        for (const node of modal()?.children || []) {
            if (!owner?.isProvider?.(node)) continue;
            const open = visible(node);
            if (open) void ensure('modal');
            if (effectsOwner?.suspendVisualScope && modalStates.get(node) !== open) {
                modalStates.set(node,open);
                effectsOwner.suspendVisualScope(node,!open);
            }
        }
    }

    function protectContrast(element) {
        if (element.dataset.atfVisualVersion !== '2') return;
        const rgb = value => value.match(/^rgb\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)$/)?.slice(1).map(Number);
        const luminance = channels => channels.map(channel => {
            const value = channel / 255;
            return value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4;
        }).reduce((acc, value, index) => acc + value * [.2126,.7152,.0722][index], 0);
        for (const target of [element,...element.querySelectorAll('a[href], button, input')]) {
            if (!target.matches('button, a[href], input') || target.matches(':disabled,[aria-disabled="true"]')) continue;
            target.removeAttribute('data-atf-contrast-fallback');
            const foreground = rgb(getComputedStyle(target).color);
            if (!foreground) continue;
            let surface = target;
            while (surface && getComputedStyle(surface).backgroundColor === 'rgba(0, 0, 0, 0)'
                && getComputedStyle(surface).backgroundImage === 'none') surface = surface.parentElement;
            if (!surface) continue;
            const style = getComputedStyle(surface);
            const background = style.backgroundImage === 'none' && rgb(style.backgroundColor);
            if (!background) {
                if (config.channel && surface && (style.backgroundImage !== 'none' || style.backgroundColor.startsWith('rgba('))) {
                    report('contrast_manual',element.dataset.atfComponent);
                }
                continue;
            }
            const tones = [luminance(foreground),luminance(background)].sort((a,b) => a-b);
            if ((tones[1]+.05)/(tones[0]+.05) < 4.5) {
                target.setAttribute('data-atf-contrast-fallback','');
                if (config.channel) report('contrast',element.dataset.atfComponent);
            }
            if (config.channel && target.matches(':focus-visible')) {
                const focusStyle = getComputedStyle(target);
                if (focusStyle.outlineStyle === 'none' && focusStyle.boxShadow === 'none') report('focus',element.dataset.atfComponent);
            }
        }
    }

    function clean(record, id) {
        record.controller.abort();
        for (const callback of record.cleanup.reverse()) {
            try { callback(); } catch { report('dispose',id); }
        }
        record.cleanup.length = 0;
    }

    const pending = new Map();
    let raf = 0;
    const resize = typeof ResizeObserver === 'function'
        ? new ResizeObserver(entries => {
            for (const {target,contentRect} of entries) {
                const record = mounted.get(target);
                if (!record) continue;
                const size = {width:contentRect.width, height:contentRect.height};
                if (size.width === record.size?.width && size.height === record.size?.height) continue;
                record.size = Object.freeze(size);
                schedule(target, 'size');
            }
        }) : null;

    function isSuspended(element) {
        for (let node = element; node; node = node.parentElement) {
            if (suspended.has(node)) return true;
        }
        return false;
    }

    function suspend(node, paused = true) {
        if (node?.nodeType !== 1 || suspended.has(node) === paused) return;
        if (paused) {
            suspended.add(node);
            for (const element of mounted.keys()) {
                if (node.contains(element)) unmount(element, false, true);
            }
        } else {
            suspended.delete(node);
            refresh(node,'resume');
        }
    }

    function unmount(element, permanent = false, pause = false) {
        const record = mounted.get(element);
        if (permanent) disposed.add(element);
        if (!record) return;
        mounted.delete(element);
        pending.delete(element);
        resize?.unobserve(element);
        if (pause) {
            try { record.lifecycle?.suspend?.(); } catch { report('dispose',record.id); }
            emit('component:suspended',record.id);
        }
        if (typeof record.lifecycle?.unmount === 'function') {
            try { record.lifecycle.unmount(); } catch { report('dispose',record.id); }
        }
        for (const scope of record.running.values()) clean(scope,record.id);
        clean(record,record.id);
        emit('component:unmounted',record.id);
        if (typeof record.lifecycle?.dispose === 'function') {
            try { record.lifecycle.dispose(); } catch { report('dispose',record.id); }
        }
        emit('component:disposed',record.id);
    }

    function scope(element, record) {
        const signal = record.controller.signal;
        const manage = callback => {
            if (typeof callback !== 'function') throw new TypeError('ATF_CLEANUP');
            if (signal.aborted) callback();
            else record.cleanup.push(callback);
        };
        return Object.freeze({
            signal, manage,
            on: (type, callback) => on(type, callback, signal),
            listen(target, type, callback, options = {}) {
                if (!signal.aborted) target.addEventListener(type,callback,{...options,signal});
            },
            delay(callback, ms) {
                if (signal.aborted) return;
                const id = setTimeout(() => {
                    const index = record.cleanup.indexOf(cancel);
                    if (index >= 0) record.cleanup.splice(index,1);
                    if (!signal.aborted) {
                        try { callback(); } catch { report('effect'); }
                    }
                }, ms);
                const cancel = () => clearTimeout(id);
                manage(cancel);
            },
            animate(frames, options) {
                if (limitedMotion(element) || signal.aborted || typeof element.animate !== 'function') return null;
                let dispose;
                const animation = element.animate(frames,options);
                let visibleInViewport = typeof IntersectionObserver !== 'function';
                const sync = () => {
                    if (signal.aborted || ['idle','finished'].includes(animation.playState)) return;
                    if (!visibleInViewport || document.hidden || limitedMotion(element)) animation.pause();
                    else if (animation.playState === 'paused') animation.play();
                };
                if (typeof IntersectionObserver === 'function') {
                    const observer = new IntersectionObserver(entries => {
                        visibleInViewport = entries.at(-1).isIntersecting;
                        sync();
                    });
                    observer.observe(element);
                    dispose = () => observer.disconnect();
                }
                document.addEventListener('visibilitychange',sync,{signal});
                const release = () => {
                    dispose?.();
                    document.removeEventListener('visibilitychange',sync);
                    const index = record.cleanup.indexOf(cancel);
                    if (index !== -1) record.cleanup.splice(index,1);
                };
                const cancel = () => {
                    dispose?.();
                    document.removeEventListener('visibilitychange',sync);
                    animation.removeEventListener('finish',release);
                    animation.removeEventListener('cancel',release);
                    animation.cancel();
                };
                manage(cancel);
                animation.addEventListener('finish',release,{once:true});
                animation.addEventListener('cancel',release,{once:true});
                sync();
                return animation;
            }
        });
    }

    const managedAnimations = Object.create(null);
    const activeStudioEffects = new Set();
    const studioVisibility = new Map();
    const studioIntersections = new WeakMap();
    const studioStates = new Map();
    const studioKeyframes = {
        reveal: t => [{opacity:1-.35*t,transform:'translateY(' + 5*t + 'px)'},{opacity:1,transform:'translateY(0)'}],
        'fade-out': t => [{opacity:1},{opacity:1-.35*t}],
        lift: t => [{transform:'translateY(0)'},{transform:'translateY(' + -5*t + 'px)'},{transform:'translateY(0)'}],
        slide: t => [{transform:'translateX(0)'},{transform:'translateX(' + 7*t + 'px)'},{transform:'translateX(0)'}],
        scale: t => [{transform:'scale(' + (1-.06*t) + ')'},{transform:'scale(1)'}],
        pulse: t => [{opacity:1},{opacity:1-.27*t},{opacity:1}],
        glow: (t,color) => [{filter:'none'},{filter:'drop-shadow(0 0 ' + 10*t + 'px ' + color + ')'},{filter:'none'}],
        shine: t => [{opacity:0,backgroundPosition:'100% 0'},{opacity:.3*t,offset:.45},{opacity:0,backgroundPosition:'0 0'}],
        tint: t => [{opacity:0},{opacity:.38*t},{opacity:0}],
        border: t => [{opacity:0},{opacity:.8*t},{opacity:0}],
        ornament: t => [{transform:'translate(0)'},{transform:'translate(' + 6*t + 'px,' + -3*t + 'px)'},{transform:'translate(0)'}],
        sway: t => [{transform:'rotate(0deg)'},{transform:'rotate(' + 2*t + 'deg)'},{transform:'rotate(0deg)'}],
        twinkle: t => [{opacity:1},{opacity:1-.2*t},{opacity:1}],
        transition: t => [{opacity:1-.22*t,transform:'scale(' + (1-.025*t) + ')'},{opacity:1,transform:'scale(1)'}],
    };
    const studioOverlays = new Set(['shine','tint','border','ornament']);
    const validStudioRule = rule => !!rule && Object.hasOwn(studioKeyframes,rule.type)
        && ['visible','hover','focus','state','loop'].includes(rule.trigger)
        && ['linear','ease','ease-in','ease-out','ease-in-out'].includes(rule.easing)
        && ['normal','reverse','alternate'].includes(rule.direction)
        && [[rule.duration,rule.trigger === 'loop' || rule.type === 'twinkle' ? 800 : 200,10000],
            [rule.delay,0,5000],[rule.intensity,0,100],[rule.iterations,1,10]]
            .every(([value,min,max]) => Number.isInteger(value) && value >= min && value <= max)
        && (rule.type !== 'transition' || rule.trigger === 'state')
        && (rule.trigger !== 'state' || /^[a-z][a-z0-9-]{0,31}$/.test(rule.state));
    let pausedStudioEffects = config.manualEffects === true;
    let auditionStudioEffect = false;
    let pausedAudition = false;
    const showEffectStatus = () => {
        const output = config.channel && document.querySelector('[data-atf-preview-effect-status]');
        if (output) output.value = limitedMotion() ? output.dataset.reduced
            : activeStudioEffects.size ? (pausedAudition && output.dataset.paused ? output.dataset.paused : output.dataset.playing) : output.dataset.idle;
    };
    const studioObserver = typeof IntersectionObserver === 'function' ? new IntersectionObserver(entries => {
        for (const {target,isIntersecting} of entries) {
            const observers = studioVisibility.get(target);
            if (!observers) continue;
            studioIntersections.set(target,isIntersecting);
            for (const update of observers) update(isIntersecting);
        }
    }) : null;

    function watchStudioVisibility(element,callback,managed) {
        if (!studioVisibility.has(element)) {
            studioVisibility.set(element,new Set());
            studioObserver?.observe(element);
        }
        const listeners = studioVisibility.get(element);
        listeners.add(callback);
        // Wait for the clipping-aware observer, including when an ancestor scrolls.
        if (studioObserver) {
            if (studioIntersections.has(element)) callback(studioIntersections.get(element));
        } else {
            const rect = element.getBoundingClientRect();
            callback(rect.bottom > 0 && rect.right > 0 && rect.top < innerHeight && rect.left < innerWidth);
        }
        managed.manage(() => {
            listeners.delete(callback);
            if (!listeners.size) {
                studioObserver?.unobserve(element);
                studioIntersections.delete(element);
                studioVisibility.delete(element);
            }
        });
    }

    function studioAnimation(element,managed,rule,artwork = element,ready = () => true) {
        if (!validStudioRule(rule)) return;
        let active, layer, anchor, inView = false, engaged = false, audition = false, seen = false;
        const stop = () => {
            if (active) {
                const animation = active;
                active = null;
                activeStudioEffects.delete(animation);
                animation.cancel();
            }
            layer?.remove();
            anchor?.classList.remove('atf-managed-motion-anchor');
            layer = anchor = null;
            showEffectStatus();
        };
        const qualify = () => {
            switch (rule.trigger) {
                case 'hover': return element.matches(':hover');
                case 'focus': return element.contains(document.activeElement);
                case 'state': return element.dataset.atfState?.split(/\s+/).includes(rule.state) === true;
                default: return true;
            }
        };
        const play = () => {
            if (active || pausedAudition || !inView || limitedMotion(element) || pausedStudioEffects || managed.signal.aborted
                || document.hidden || config.suppressDecorative || !visible(element) || !ready()
                || typeof artwork.animate !== 'function') return;
            const moderate = scopedMotion(element) === 'moderate';
            if (activeStudioEffects.size >= (moderate ? 3 : 6)) {
                report('motion_budget',element.dataset.atfComponent || '');
                return;
            }
            const intensity = rule.intensity / 100 * (moderate ? .5 : 1);
            if (!intensity) return;
            const color = typeof rule.color === 'string' && /^#[a-f0-9]{6}$/i.test(rule.color)
                ? rule.color : 'var(--atf-color-accent,#8fb7ff)';
            let target = artwork;
            if (rule.type === 'ornament') {
                target = artwork.querySelector('[data-atf-frame-track]:not([hidden]) [data-atf-frame-layer="ornament"], .atf-frame__crest') || artwork;
            }
            if (target === artwork && studioOverlays.has(rule.type) && !['INPUT','IMG','SELECT','TEXTAREA'].includes(artwork.tagName)) {
                layer = document.createElement('span');
                layer.className = 'atf-managed-motion-mark';
                layer.dataset.kind = rule.type;
                layer.setAttribute('aria-hidden','true');
                if (getComputedStyle(artwork).position === 'static') {
                    anchor = artwork;
                    anchor.classList.add('atf-managed-motion-anchor');
                }
                artwork.append(layer);
                target = layer;
            }
            const animation = target.animate(studioKeyframes[rule.type](intensity,color),{
                duration:rule.duration,delay:rule.delay,easing:rule.easing,direction:rule.direction,
                iterations:moderate && rule.trigger === 'loop' ? 1 : rule.iterations,
            });
            active = animation;
            activeStudioEffects.add(animation);
            seen = true;
            audition = false;
            showEffectStatus();
            const release = () => { if (active === animation) stop(); };
            animation.addEventListener('finish',release,{once:true});
            animation.addEventListener('cancel',release,{once:true});
        };
        const evaluate = () => {
            const next = qualify();
            if (!next && !audition) stop();
            else if (audition || !engaged || (rule.trigger === 'loop' && !seen)) play();
            engaged = next;
        };
        const updateView = shown => {
            inView = shown && !document.hidden;
            if (!inView) { stop(); engaged = seen = false; }
            else evaluate();
        };
        audition = auditionStudioEffect === true || auditionStudioEffect === element;
        managed.manage(stop);
        watchStudioVisibility(element,updateView,managed);
        if (rule.trigger === 'hover') {
            managed.listen(element,'pointerenter',evaluate);
            managed.listen(element,'pointerleave',() => { engaged = false; stop(); });
        } else if (rule.trigger === 'focus') {
            managed.listen(element,'focusin',evaluate);
            managed.listen(element,'focusout',event => { if (!element.contains(event.relatedTarget)) { engaged = false; stop(); } });
        } else if (rule.trigger === 'state') {
            studioStates.set(element,evaluate);
            managed.manage(() => studioStates.delete(element));
        }
        return () => {
            if (!seen && inView && qualify()) play();
        };
    }

    function runEffect(element, id) {
        const record = mounted.get(element);
        const effect = id === 'studio.fragment' && record?.fragmentRule
            ? (node, managed) => {studioAnimation(node,managed,record.fragmentRule);} : effects.get(id);
        if (!record || !effect || config.suppressDecorative || limitedMotion(element) || record.running.has(id)) return false;
        const state = {controller:new AbortController(),cleanup:[]};
        record.running.set(id,state);
        try {
            const cleanup = effect(element,scope(element,state));
            if (typeof cleanup === 'function') state.cleanup.push(cleanup);
            return true;
        } catch {
            record.running.delete(id);
            clean(state,record.id);
            report('effect',id);
            return false;
        }
    }

    function stopEffects(record) {
        for (const state of record.running.values()) clean(state,record.id);
        record.running.clear();
    }

    function syncEffect(element, record) {
        const policyApplies = !config.suppressDecorative
            && (config.channel || (config.managedFamily && root.dataset.atfBuildFamily === config.managedFamily));
        let userEffect = policyApplies ? managedAnimations[record.id] : '';
        const instance = element.matches('.atf-forum-card,.atf-forum-category,.atf-forumdisplay__category-header')
            ? element.dataset.atfInstanceEffect : undefined;
        if (policyApplies && (instance !== undefined || (!userEffect && !config.channel))) {
            if (instance !== undefined) userEffect = '';
            const encoded = instance ?? element.dataset.atfManagedRule;
            if (record.fragmentSource !== encoded) {
                record.fragmentSource = encoded;
                record.fragmentRule = null;
                stopEffects(record);
                if (encoded?.length <= 1024) {
                    try {
                        const rule = JSON.parse(encoded);
                        if (validStudioRule(rule)) record.fragmentRule = rule;
                    } catch { /* Unrecognized declarative metadata has no behavior. */ }
                }
            }
            if (record.fragmentRule && (instance !== undefined || element.dataset.atfManagedFamily === config.managedFamily)) userEffect = 'studio.fragment';
        }
        const id = userEffect && !pausedStudioEffects ? userEffect : (element.dataset.atfEffect ?? '');
        if (record.effect !== id || limitedMotion(element)) stopEffects(record);
        record.effect = id;
        if (id) runEffect(element,id);
    }

    function mount(element) {
        if (!element?.matches?.(selector) || disposed.has(element) || isSuspended(element) || !visible(element) || mounted.has(element)) return;
        const id = element.dataset.atfComponent;
        const factory = factories.get(id);
        // Native adapters can have lifecycle notifications without a JS factory.
        const record = {id,controller:new AbortController(),cleanup:[],running:new Map()};
        mounted.set(element,record);
        try {
            const result = factory?.(element,scope(element,record));
            record.lifecycle = typeof result === 'function' ? {update:result} : result;
            if (typeof record.lifecycle?.mount === 'function') record.lifecycle.mount();
            syncEffect(element,record);
            protectContrast(element);
            resize?.observe(element);
            emit('component:mounted',id);
            if (element.closest('dialog,[role="dialog"],[data-atf-visual-modal]')) void ensure('modal');
        } catch {
            report('mount',id);
            unmount(element);
        }
    }

    function update(element, reason = 'presentation') {
        if (!element.matches(selector) || !element.isConnected) return unmount(element);
        if (!visible(element) || isSuspended(element)) return unmount(element, false, true);
        const record = mounted.get(element);
        if (!record || record.id !== element.dataset.atfComponent) {
            if (record) unmount(element);
            return mount(element);
        }
        if (reason === 'visibility') return;
        try {
            syncEffect(element,record);
            protectContrast(element);
            if (typeof record.lifecycle?.update === 'function') record.lifecycle.update(Object.freeze({reason,size:record.size}));
            emit('component:updated',record.id,{reason});
        } catch {
            report('update',record.id);
            unmount(element);
        }
    }

    function schedule(element, reason, visibilityOnly = false) {
        if (!visibilityOnly && !element?.matches?.(selector) && !mounted.has(element)) return;
        if (!visibilityOnly) pending.set(element,reason);
        if (!raf) raf = requestAnimationFrame(() => {
            raf = 0;
            syncModals();
            const updates = [...pending];
            pending.clear();
            for (const [target,why] of updates) update(target,why);
        });
    }

    const modularFrames = new Map();
    const frameSelector = '[data-atf-modular-frame]';
    const fitFrame = (frame, width, height) => {
        const state = modularFrames.get(frame);
        const fitting = state.tracks.find(({model}) => model.width[0] <= width && width <= model.width[1]
            && model.height[0] <= height && height <= model.height[1]);
        frame.parentElement.toggleAttribute('data-atf-modular-ready', !!fitting);
        for (const track of state.tracks) {
            track.node.hidden = track !== fitting;
            track.rear.hidden = track !== fitting;
        }
        if (!fitting) return;
        state.refreshGlow?.();
        const {model, pieces, node} = fitting;
        const progress = ([min,max], size) => min === max ? 0 : (size - min) / (max - min);
        const x = progress(model.width,width), y = progress(model.height,height);
        const format = value => Math.round(value * 10000) / 10000;
        const origin = node.firstElementChild;
        origin.style.width = width + 'px';
        origin.style.height = height + 'px';
        fitting.rearOrigin.style.width = origin.style.width;
        fitting.rearOrigin.style.height = origin.style.height;
        const size = (element, width, height) => {
            if (!element) return;
            element.setAttribute('width',format(width));
            element.setAttribute('height',format(height));
        };
        model.start.forEach((start,index) => {
            const values = start.map((value,i) => value + x * (model.wide[index][i] - value) + y * (model.tall[index][i] - value));
            const [left,top,w,h,lw,lh,a,b,c,d,e,f,cx,cy,cw,ch] = values;
            const piece = pieces[index];
            piece.style.left = format(left) + 'px';
            piece.style.top = format(top) + 'px';
            size(piece,w,h);
            piece.querySelector(':scope > g').setAttribute('transform','matrix(' + [a,b,c,d,e,f].map(format).join(' ') + ')');
            const clip = piece.querySelector('clipPath rect');
            clip.setAttribute('x',format(cx));
            clip.setAttribute('y',format(cy));
            size(clip,cw,ch);
            size(piece.querySelector('mask'),lw,lh);
            size(piece.querySelector('mask > :first-child'),lw,lh);
            size(piece.querySelector(':scope > g > g > :first-child'),lw,lh);
        });
    };
    const stopFrameMotion = () => {
        if (limitedMotion()) for (const animation of activeStudioEffects) animation.cancel();
        showEffectStatus();
    };
    const frameResize = typeof ResizeObserver === 'function' ? new ResizeObserver(entries => {
        for (const {target,contentRect} of entries) {
            const frame = target.querySelector(':scope > ' + frameSelector);
            if (frame && modularFrames.has(frame)) fitFrame(frame,contentRect.width,contentRect.height);
        }
    }) : null;

    function mountFrames(node) {
        if (!frameResize) return;
        const list = node.matches(frameSelector) ? [node] : node.querySelectorAll(frameSelector);
        for (const frame of list) {
            if (modularFrames.has(frame)) continue;
            const slot = frame.parentElement, host = slot.parentElement;
            const background = document.createElement('span');
            background.className = 'atf-modular-frame-background';
            background.setAttribute('aria-hidden','true');
            const tracks = [...frame.querySelectorAll(':scope > [data-atf-frame-track]')].map(track => {
                const origin = track.firstElementChild;
                const rear = document.createElement('span');
                const rearOrigin = origin.cloneNode(false);
                const pieces = [...track.querySelectorAll('[data-atf-modular-piece]')];
                rear.className = 'atf-modular-frame-rear';
                rear.style.inset = track.style.inset;
                rear.hidden = true;
                rearOrigin.append(origin.firstElementChild,...pieces.filter(piece => piece.dataset.atfFrameLayer === 'rear'));
                rear.append(rearOrigin);
                background.append(rear);
                return {node:track, model:JSON.parse(track.dataset.atfFrameTrack), pieces, rear, rearOrigin};
            });
            modularFrames.set(frame,{tracks, host:slot, background});
            if (getComputedStyle(host).position === 'static') host.classList.add('atf-modular-position');
            host.classList.add('atf-modular-host');
            host.append(background);
            frameResize.observe(slot);
            if (!frame.dataset.atfFrameGlow) continue;
            const glow = JSON.parse(frame.dataset.atfFrameGlow);
            const state = modularFrames.get(frame);
            state.controller = new AbortController();
            state.cleanup = [];
            state.refreshGlow = studioAnimation(host,scope(frame,state),{...glow,type:'glow'},frame,
                () => slot.hasAttribute('data-atf-modular-ready'));

        }
    }

    function refresh(node = root, reason = 'presentation') {
        if (node?.nodeType !== 1) return;
        mountFrames(node);
        // Schedule a visibility pass for legacy modal providers even if they
        // contain no newly registered visual component.
        if (modal()?.contains(node)) schedule(modal(),'visibility',true);
        schedule(node,reason);
        for (const element of node.querySelectorAll(selector)) schedule(element,reason);
    }

    function dispose(node) {
        if (node?.nodeType !== 1) return;
        if (node.matches(selector)) unmount(node,true);
        for (const element of node.querySelectorAll(selector)) unmount(element,true);
    }

    function register(id, factory) {
        if (!/^[a-z][a-z0-9_.-]{0,95}$/.test(id) || factories.has(id) || typeof factory !== 'function') {
            throw new TypeError('ATF_FACTORY');
        }
        factories.set(id,factory);
        emit('component:registered',id);
        // A factory registered after initial render replaces an inert record.
        for (const [element, record] of mounted) if (record.id === id) unmount(element);
        refresh();
        return () => {
            if (factories.get(id) !== factory) return;
            factories.delete(id);
            for (const [element, record] of mounted) if (record.id === id) unmount(element);
        };
    }

    function reset(type) {
        for (const element of [...mounted.keys()]) unmount(element);
        emit(type,family());
        refresh(root,type);
    }

    effects.set('loading', (_, managed) => {
        managed.animate([{filter:'brightness(1)'},{filter:'brightness(1.25)'},{filter:'brightness(1)'}],
            {duration:900,iterations:Infinity});
    });

    for (const [id,rule] of Object.entries(config.managedAnimation || {}).slice(0,12)) {
        if (!/^[a-z][a-z0-9_.-]{0,95}$/.test(id) || !validStudioRule(rule)) continue;
        const effectId = 'studio.' + id;
        managedAnimations[id] = effectId;
        effects.set(effectId,(element,managed) => {studioAnimation(element,managed,rule);});
    }
    if (config.channel) {
        document.addEventListener('click',event => {
            const pause = event.target.closest?.('[data-atf-preview-pause-effects]');
            if (pause) {
                if (!activeStudioEffects.size) return;
                pausedAudition = !pausedAudition;
                pause.setAttribute('aria-pressed',String(pausedAudition));
                for (const animation of activeStudioEffects) {
                    if (pausedAudition) animation.pause();
                    else animation.play();
                }
                showEffectStatus();
                return;
            }
            const play = event.target.closest?.('[data-atf-preview-play-effects]');
            if (!play && !event.target.closest?.('[data-atf-preview-stop-effects]')) return;
            pausedStudioEffects = !play;
            pausedAudition = false;
            document.querySelector('[data-atf-preview-pause-effects]')?.setAttribute('aria-pressed','false');
            auditionStudioEffect = Boolean(play) && (document.querySelector('[data-atf-component][data-atf-inspected]') || true);
            try {
                for (const [element,record] of mounted) {
                    stopEffects(record);
                    if (!play || auditionStudioEffect === true || auditionStudioEffect === element) syncEffect(element,record);
                }
            } finally {
                auditionStudioEffect = false;
                showEffectStatus();
            }
        });
    }

    atf.visual = Object.freeze({
        getFamily:family,
        getMotionPreference:() => limitedMotion() ? 'reduce' : 'normal',
        getPreferences:() => Object.freeze({motion:limitedMotion() ? 'minimal' : motionMode(),
            sidebar:(root.dataset.atfPostbitSidebar || document.body?.dataset.atfPostbitSidebar) === 'hidden' ? 'hidden' : 'visible'}),
        getPolicy:() => Object.freeze({reducedMotion:limitedMotion(), familyMatchesAssets:permittedFamily()}),
        getToken(key, element) {
            const definition = Object.hasOwn(config.tokens || {}, key) ? config.tokens[key] : null;
            if (!definition || (definition[1] && !element?.matches?.(selector))) return '';
            return getComputedStyle(element?.isConnected ? element : document.body).getPropertyValue(definition[0]).trim();
        }
    });
    atf.events = Object.freeze({on});
    atf.components = Object.freeze({
        register, refresh, suspend, mount(element) { disposed.delete(element); mount(element); },
        update, unmount(element) { unmount(element,true); }, dispose
    });
    atf.assets = Object.freeze({ensure});
    atf.effects = Object.freeze({
        register(id, effect) {
            if (!/^[a-z][a-z0-9_.-]{0,95}$/.test(id) || effects.has(id) || typeof effect !== 'function') {
                throw new TypeError('ATF_EFFECT');
            }
            effects.set(id,effect);
            refresh();
            return () => {
                if (effects.get(id) !== effect) return;
                effects.delete(id);
                for (const record of mounted.values()) {
                    const state = record.running.get(id);
                    if (state) clean(state,record.id);
                    record.running.delete(id);
                }
            };
        },
        play:runEffect
    });
    function metrics() {
        const assets = document.querySelectorAll('link[rel=stylesheet][href], script[src], style');
        const encoder = new TextEncoder();
        let cssBytes = 0;
        for (const asset of assets) {
            if (asset.tagName === 'STYLE') cssBytes += encoder.encode(asset.textContent).length;
            if (asset.tagName === 'LINK' && asset.sheet) {
                try {
                    for (const rule of asset.sheet.cssRules) cssBytes += encoder.encode(rule.cssText).length;
                } catch {
                    // Cross-origin stylesheet size is unavailable to this document.
                }
            }
        }
        let activeEffects = 0;
        for (const record of mounted.values()) activeEffects += record.running.size;
        return {assets:assets.length, cssBytes, activeEffects, components:mounted.size};
    }

    atf.diagnostics = Object.freeze({list:() => diagnostics.slice(), mountedCount:() => mounted.size, metrics});
    document.addEventListener('click', event => {
        if (!config.channel || !event.target.closest?.('[data-atf-preview-metrics]')) return;
        const output = document.querySelector('[data-atf-preview-metrics-output]');
        if (!output) return;
        output.textContent = Object.entries(metrics()).map(([key, value]) =>
            (config.messages?.[key] || key) + ' ' + value).join(' · ');
    });

    if (config.channel && origin) {
        let inspecting = document.body.hasAttribute('data-atf-preview-inspect');
        let selected;
        const notifyParent = (type,value) => window.parent.postMessage(
            {version:1,channel:config.channel,type,value},origin);
        const colorBindings = JSON.parse(document.body.dataset.atfColorBindings || '{}');
        function inspectColors(element) {
            const properties = ['color','background-color','border-top-color','border-top-left-radius',
                'padding-top','gap','font-size','height'];
            const current = getComputedStyle(element);
            const final = properties.map(property => current.getPropertyValue(property));
            const sheets = [...document.querySelectorAll('style[data-atf-expert-module]')]
                .filter(node => node.sheet && !node.sheet.disabled);
            const matching = Object.fromEntries(properties.map(property => [property,[]]));
            let order = 0;
            for (const node of sheets) {
                for (const rule of node.sheet.cssRules) {
                    if (!rule.selectorText || !element.matches(rule.selectorText)) continue;
                    for (const property of properties) {
                        const declared = property === 'border-top-color' ? 'border-color' : property;
                        const value = rule.style.getPropertyValue(declared);
                        if (value) matching[property].push({id:node.dataset.atfExpertModule,selector:rule.selectorText,value,
                            important:rule.style.getPropertyPriority(declared) === 'important',order:order++});
                    }
                }
            }
            // Approximate specificity of the matching comma parts; :not() arguments are
            // not expanded, so confirmation below stays value-guarded.
            const specificity = selector => {
                let best = [0,0,0];
                for (const part of selector.split(',')) {
                    if (!element.matches(part)) continue;
                    const ids = (part.match(/#[\w-]+/g) || []).length;
                    const classes = (part.match(/\.[\w-]+|\[[^\]]*\]|:(?!:)[\w-]+/g) || []).length;
                    const types = (part.replace(/#[\w-]+|\.[\w-]+|\[[^\]]*\]|::?[\w-]+/g,' ')
                        .match(/[a-zA-Z][\w-]*/g) || []).length;
                    const score = [ids,classes,types];
                    if (score[0] > best[0] || (score[0] === best[0] && (score[1] > best[1]
                        || (score[1] === best[1] && score[2] > best[2])))) best = score;
                }
                return best;
            };
            for (const property of properties) {
                matching[property].sort((a,b) => {
                    if (a.important !== b.important) return a.important ? 1 : -1;
                    const sa = specificity(a.selector), sb = specificity(b.selector);
                    for (let i = 0; i < 3; i++) if (sa[i] !== sb[i]) return sa[i] - sb[i];
                    return a.order - b.order;
                });
            }
            let baseline = final;
            if (sheets.length) {
                try {
                    for (const node of sheets) node.sheet.disabled = true;
                    const style = getComputedStyle(element);
                    baseline = properties.map(property => style.getPropertyValue(property));
                } finally {
                    for (const node of sheets) node.sheet.disabled = false;
                }
            }
            const binding = colorBindings[element.dataset.atfComponent] || {};
            return properties.map((property,i) => {
                const candidates = matching[property];
                const winner = candidates.at(-1);
                const probe = document.createElement('span');
                const isColor = i < 3;
                if (winner) probe.style.setProperty(isColor ? 'color' : property, winner.value);
                const normalized = probe.style.getPropertyValue(isColor ? 'color' : property);
                // Non-color values confirm only for absolute px literals; relative or
                // computed-dependent values stay potential overrides.
                const comparable = isColor || /^-?(?:\d+|\d*\.\d+)px$/.test(winner?.value.trim() ?? '');
                const confirmed = Boolean(winner && comparable && final[i] !== baseline[i] && final[i] === normalized
                    && !element.getAnimations?.().some(animation => animation.playState === 'running'));
                return {property,base:baseline[i],computed:final[i],binding:binding[property] ?? null,
                    confirmed,candidates:candidates.slice(-8)};
            });
        }

        const labels = JSON.parse(document.body.dataset.atfPreviewComponents || '{}');
        const known = element => Boolean(element && Object.hasOwn(labels, element.dataset.atfComponent));
        const elements = () => [...document.querySelectorAll(selector)].filter(known);
        const instances = id => elements().filter(element => element.dataset.atfComponent === id);
        function address(element) {
            const id = element.dataset.atfComponent;
            return {id,index:instances(id).indexOf(element),...labels[id]};
        }
        function parentOf(element) {
            let parent = element.parentElement?.closest(selector);
            while (parent && !known(parent)) parent = parent.parentElement?.closest(selector);
            return parent;
        }
        function announce() {
            const shape = [];
            const positions = new Map();
            const ordinals = new Map();
            for (const node of elements().slice(0,256)) {
                const id = node.dataset.atfComponent;
                const index = ordinals.get(id) || 0;
                ordinals.set(id,index + 1);
                positions.set(node,shape.length);
                shape.push({id,index,...labels[id],parent:positions.get(parentOf(node)) ?? -1});
            }
            notifyParent('inspect-available',shape);
        }
        const hint = document.createElement('span');
        hint.className = 'atf-preview-inspect-label';
        hint.hidden = true;
        hint.setAttribute('aria-hidden','true');
        document.body.append(hint);
        let hovered;
        function hover(element) {
            hovered?.removeAttribute('data-atf-hovered');
            hovered = known(element) && inspecting ? element : null;
            hint.hidden = !hovered;
            if (!hovered) return;
            hovered.setAttribute('data-atf-hovered','');
            hint.textContent = labels[hovered.dataset.atfComponent].label;
            const box = hovered.getBoundingClientRect();
            hint.style.insetInlineStart = Math.max(0, Math.min(box.left, innerWidth - hint.offsetWidth)) + 'px';
            hint.style.top = Math.max(0, Math.min(box.top, innerHeight - hint.offsetHeight)) + 'px';
        }
        function hitComponent(target) {
            let node = target instanceof Element ? target.closest(selector) : null;
            while (node && !known(node)) node = node.parentElement?.closest(selector);
            return node;
        }
        document.addEventListener('pointerover',event => hover(hitComponent(event.target)));
        document.addEventListener('pointerout',event => {
            if (!hovered?.contains(event.relatedTarget)) hover(null);
        });
        window.addEventListener('scroll',() => hover(null),true);
        const relatives = element => [...element.querySelectorAll(selector)].filter(child =>
            known(child) && parentOf(child) === element);

        function select(element, restore = false) {
            if (!known(element)) return;
            selected?.removeAttribute('data-atf-inspected');
            element.setAttribute('data-atf-inspected','');
            selected = element;
            const parent = parentOf(element);
            notifyParent('inspect-component', {...address(element),restore,
                parent:parent ? address(parent) : null, children:relatives(element).slice(0,128).map(address),
                colors:labels[element.dataset.atfComponent].editable ? inspectColors(element) : []});
        }
        document.addEventListener('keydown', event => {
            if (!inspecting || !['Enter',' '].includes(event.key) || !known(event.target)) return;
            event.preventDefault();
            select(event.target);
        });
        document.addEventListener('click',event => {
            if (!inspecting || event.target.closest?.([
                '[data-atf-preview-open-dialog]', '[data-atf-preview-close-dialog]',
                '[data-atf-preview-play-effects]', '[data-atf-preview-pause-effects]', '[data-atf-preview-stop-effects]',
                '.af-am-burger', '.af-am-drawer-close', '.af-am-drawer-overlay',
                '[data-afcs-tab]', '[data-af-apui-tabs-nav] [data-tab]'
            ].join(','))) return;
            const piece = [...document.querySelectorAll('[data-atf-frame-piece]')].reverse().find(node => {
                const rect = node.getBoundingClientRect();
                return event.clientX >= rect.left && event.clientX <= rect.right
                    && event.clientY >= rect.top && event.clientY <= rect.bottom;
            });
            const component = hitComponent(event.target);
            if (!piece && !component) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            if (piece) {
                selected?.removeAttribute('data-atf-inspected');
                piece.setAttribute('data-atf-inspected','');
                selected = piece;
                notifyParent('inspect-piece',Number(piece.dataset.atfFramePiece));
            } else select(component);
        },true);
        window.addEventListener('message', event => {
            const data = event.data;
            if (event.source !== window.parent || event.origin !== origin || data?.version !== 1
                || data.channel !== config.channel || typeof data.value !== 'string' || data.value.length > 262144) return;
            if (data.type === 'inspect') {
                inspecting = data.value === 'on';
                for (const node of elements()) {
                    if (inspecting) node.tabIndex = 0;
                    else node.removeAttribute('tabindex');
                }
                if (inspecting) announce();
                else {
                    hover(null);
                    selected?.removeAttribute('data-atf-inspected');
                }
            } else if (data.type === 'inspect-select' && inspecting) {
                const match = /^([a-z][a-z0-9_.-]{0,95}):([0-9]{1,4}):(restore|pick)$/.exec(data.value);
                if (match && Object.hasOwn(labels,match[1])) select(instances(match[1])[Number(match[2])], match[3] === 'restore');
            } else if (data.type === 'inspect-related' && inspecting && selected?.matches(selector)) {
                if (data.value === 'parent') select(parentOf(selected));
                else if (/^[0-9]{1,3}$/.test(data.value)) select(relatives(selected)[Number(data.value)]);
            } else if (data.type === 'restore-scroll' && /^\d{1,7}:\d{1,7}$/.test(data.value)) {
                const [left,top] = data.value.split(':').map(Number);
                window.scrollTo(left,top);
            } else if (data.type === 'tokens') {
                const stylesheet = document.getElementById('atf-preview-tokens');
                if (stylesheet) stylesheet.textContent = data.value;
                refresh(root,'tokens');
            } else if (data.type === 'fragment') {
                const target = document.querySelector('[data-atf-preview-fragment]');
                if (!target) return;
                const fragment = document.createElement('template');
                // The authenticated ACP parent supplies the registered, escaped view.
                fragment.innerHTML = data.value;
                if (fragment.content.children.length !== 1 || !fragment.content.firstElementChild.matches(selector)
                    || fragment.content.querySelector('script,style,link,meta,base,object,embed,iframe')) return;
                for (const node of fragment.content.querySelectorAll('*')) {
                    if ([...node.attributes].some(attribute => /^on/i.test(attribute.name))) return;
                }
                target.replaceChildren(fragment.content);
                if (inspecting) {
                    for (const node of elements()) node.tabIndex = 0;
                    announce();
                }
                if (Number.isSafeInteger(data.requestId)) notifyParent('fragment-applied',data.requestId);
            }
        });
        if (document.body.hasAttribute('data-atf-forum-preview')) {
            const viewport = document.documentElement;
            const drawer = document.querySelector('[data-af-am-drawer-shell]');
            let opener;
            const closeDrawer = () => {
                if (!drawer || drawer.hidden) return;
                drawer.hidden = true;
                opener?.setAttribute('aria-expanded','false');
                opener?.focus();
            };
            document.addEventListener('click',event => {
                const target = event.target;
                if (target.closest?.('a[href]')) event.preventDefault();
                const hamburger = target.closest?.('.af-am-burger');
                if (hamburger && drawer) {
                    drawer.hidden = false;
                    opener = hamburger;
                    opener.setAttribute('aria-expanded','true');
                    drawer.querySelector('.af-am-drawer-close')?.focus();
                }
                if (target.closest?.('.af-am-drawer-close,.af-am-drawer-overlay')) closeDrawer();
                const tab = target.closest?.('[data-afcs-tab], [data-af-apui-tabs-nav] [data-tab]');
                if (!tab) return;
                const parent = tab.closest('[data-afcs-tabs],[data-af-apui-tabs]');
                const key = tab.dataset.afcsTab || tab.dataset.tab;
                if (!parent) return;
                const panels = [...parent.querySelectorAll('[data-afcs-tab-content],[data-panel]')];
                if (!panels.some(panel => (panel.dataset.afcsTabContent || panel.dataset.panel) === key && panel.children.length)) return;
                for (const panel of panels) {
                    const selected = (panel.dataset.afcsTabContent || panel.dataset.panel) === key;
                    panel.hidden = !selected;
                    panel.classList.toggle('is-active',selected);
                }
                for (const sibling of tab.parentElement.children) {
                    sibling.classList.toggle('is-active',sibling === tab);
                    sibling.setAttribute('aria-selected',String(sibling === tab));
                }
                refresh(parent,'preview-tab');
            },true);
            document.addEventListener('submit',event => event.preventDefault(),true);
            document.addEventListener('focusin',event => {
                const component = event.target.closest(selector);
                if (component) requestAnimationFrame(() => protectContrast(component));
            });
            document.addEventListener('keydown',event => {
                if (event.key === 'Escape') closeDrawer();
                if (event.key !== 'Tab' || !drawer || drawer.hidden || !drawer.contains(document.activeElement)) return;
                const controls = [...drawer.querySelectorAll('a[href],button')].filter(node =>
                    node.tabIndex >= 0 && !node.disabled && node.getClientRects().length);
                const first = controls[0], last = controls.at(-1);
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            });
            const report = () => {
                const issues = [];
                if (viewport.scrollWidth > viewport.clientWidth + 1) {
                    issues.push((config.messages?.preview_overflow || 'Overflow') + ' · '
                        + Math.round(viewport.scrollWidth - viewport.clientWidth) + ' px');
                }
                let clipped = 0;
                for (const node of document.querySelectorAll('[data-atf-component],.atf-card,.af-shop-card,.af-inv-card,.af-cs-tab')) {
                    if (!node.getClientRects().length) continue;
                    const active = [...node.querySelectorAll(':scope > [data-atf-slot]')]
                        .filter(slot => slot.getClientRects().length).slice(0,24);
                    const required = active.filter(slot => slot.hasAttribute('data-atf-slot-protected'));
                    if (required.some(slot => {
                        const a = slot.getBoundingClientRect();
                        return active.some(peer => {
                            if (peer === slot) return false;
                            const b = peer.getBoundingClientRect();
                            return Math.min(a.right,b.right) - Math.max(a.left,b.left) > 1
                                && Math.min(a.bottom,b.bottom) - Math.max(a.top,b.top) > 1;
                        });
                    })) report('overlap',node.dataset.atfComponent || '');
                    const style = getComputedStyle(node);
                    if ((['clip','hidden'].includes(style.overflowX) && node.scrollWidth > node.clientWidth + 1)
                        || (['clip','hidden'].includes(style.overflowY) && node.scrollHeight > node.clientHeight + 1)) clipped++;
                }
                const focused = document.activeElement;
                if (focused?.matches?.(':focus-visible') && focused.getClientRects().length) {
                    const rect = focused.getBoundingClientRect();
                    const point = document.elementFromPoint(rect.left + rect.width / 2,rect.top + rect.height / 2);
                    if (point && point !== focused && !focused.contains(point)) {
                        report('overlap',focused.closest(selector)?.dataset.atfComponent || '');
                    }
                }
                if (clipped) issues.push((config.messages?.preview_clipped || 'Clipped components') + ' · ' + clipped);
                notifyParent('layout-diagnostics',issues.join(' · '));
            };
            if ('ResizeObserver' in window) new ResizeObserver(report).observe(document.body);
            window.addEventListener('resize',report);
            for (const type of ['component:mounted','component:updated','component:unmounted']) on(type,report);
            document.fonts?.ready.then(report);
        }
        if (document.body.hasAttribute('data-atf-forum-preview')) {
            let scrollTimer;
            window.addEventListener('scroll', () => {
                clearTimeout(scrollTimer);
                scrollTimer = setTimeout(() => notifyParent('scroll-position',
                    Math.max(0,Math.round(window.scrollX)) + ':' + Math.max(0,Math.round(window.scrollY))), 50);
            }, {passive:true});
            notifyParent('document-ready',true);
        }
        const counter = document.querySelector('[data-atf-preview-count]');
        if (counter) {
            for (const type of ['component:mounted','component:unmounted']) on(type, () => {
                counter.textContent = (config.messages.active_components || '') + ' ' + mounted.size;
            });
        }
    }

    const observer = new MutationObserver(records => {
        if (records.some(change => change.type === 'childList' && change.removedNodes.length)) {
            for (const [frame,state] of modularFrames) {
                if (frame.isConnected) continue;
                frameResize.unobserve(state.host);
                if (state.controller) clean(state,'frame');
                const host = state.background.parentElement;
                state.background.remove();
                if (host && !host.querySelector(':scope > .atf-modular-frame-background')) {
                    host.classList.remove('atf-modular-host','atf-modular-position');
                }
                modularFrames.delete(frame);
            }
            for (const [element] of mounted) if (!element.isConnected) unmount(element);
        }
        for (const change of records) {
            if (change.type === 'childList') {
                for (const node of change.addedNodes) refresh(node,'fragment');
                schedule(change.target.closest?.(selector), 'content');
            } else if (change.target === root && change.attributeName === 'data-atf-motion') {
                reset('motion:changed');
            } else if (change.target === root && ['data-atf-visual-family','data-atf-build-family'].includes(change.attributeName)) {
                if (!permittedFamily()) {
                    cancelModal?.();
                    modalLink?.remove();
                    modalLink = null;
                    modalReady = null;
                }
                reset('family:changed');
            } else {
                if (change.attributeName === 'data-atf-state') studioStates.get(change.target)?.();
                refresh(change.target,change.attributeName.startsWith('data-atf-') ? 'presentation' : 'visibility');
            }
        }
    });
    observer.observe(root,{subtree:true,childList:true,attributes:true,
        attributeFilter:['class','style','hidden','open','inert','aria-hidden','data-atf-visual-family','data-atf-build-family',
            'data-atf-component','data-atf-state','data-atf-size','data-atf-effect','data-atf-motion',
            'data-atf-managed-family','data-atf-managed-rule']});
    motion.addEventListener('change',() => {
        stopFrameMotion();
        reset('motion:changed');
    });
    for (const type of ['transitionend','animationend','close','toggle']) {
        document.addEventListener(type,event => refresh(event.target,'visibility'),true);
    }
    document.addEventListener('af-element-effects-refresh', () => refresh(root,'appearance'));
    document.addEventListener('atf:preferences-applied', () => {
        emit('preferences:changed', family());
        stopFrameMotion();
        refresh(root,'preferences');
    });
    // Existing closed Playground dialog. Native open/close and focus semantics
    // are kept in the browser, including Escape and return to the opener.
    document.addEventListener('click', event => {
        const opener = event.target.closest?.('[data-atf-preview-open-dialog]');
        const dialog = document.querySelector('dialog[data-atf-preview-dialog]');
        if (opener && dialog && !dialog.open) dialog.showModal();
        if (event.target.closest?.('[data-atf-preview-close-dialog]')) dialog?.close();
    });
    window.addEventListener('load', () => syncModals(), {once:true});
    document.addEventListener('visibilitychange',() => {
        if (document.hidden) for (const listeners of studioVisibility.values()) {
            for (const update of listeners) update(false);
        }
        else for (const [element,listeners] of studioVisibility) {
            const bounds = element.getBoundingClientRect();
            const onScreen = studioObserver ? studioIntersections.get(element) === true
                : bounds.bottom > 0 && bounds.right > 0 && bounds.top < innerHeight && bounds.left < innerWidth;
            for (const update of listeners) update(onScreen);
        }
    });
    window.addEventListener('pagehide', () => {
        for (const element of [...mounted.keys()]) unmount(element);
        for (const animation of activeStudioEffects) animation.cancel();
    });
    window.addEventListener('pageshow', event => { if (event.persisted) refresh(); });
    function start() {
        if (window.parent === window) {
            try {
                const key = 'af.atf.visual-family:v1';
                const previous = sessionStorage.getItem(key);
                const active = family();
                if (previous && previous !== active && /^[a-z][a-z0-9_-]{0,95}$/.test(previous)) {
                    emit('family:changed', active, {previous});
                }
                sessionStorage.setItem(key,active);
            } catch { /* The selected family remains server-owned. */ }
        }
        refresh();
        showEffectStatus();
        const target = document.body?.dataset.atfFramePreviewFocus;
        if (target && /^[a-z-]+$/.test(target)) {
            const frame = document.querySelector('.atf-composed-frame[data-atf-frame-role="' + target + '"]');
            if (frame?.getClientRects().length) window.scrollTo(0,frame.getBoundingClientRect().top + window.scrollY - 12);
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',start,{once:true});
    else start();
})();
