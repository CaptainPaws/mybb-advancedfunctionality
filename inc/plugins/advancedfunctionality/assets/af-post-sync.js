(function () {
    'use strict';

    const config = document.querySelector('meta[name="af-post-sync"]');
    const posts = document.getElementById('posts');
    if (!config || !posts || config.dataset.version !== '1' || window.AFPostSync) return;

    const tid = Number(config.dataset.tid);
    const viewer = Number(config.dataset.viewer);
    const endpoint = new URL('xmlhttp.php', document.baseURI);
    if (endpoint.origin !== location.origin) return;

    const id = /^[1-9][0-9]{0,9}$/;
    const has = (object, key) => Object.prototype.hasOwnProperty.call(object, key);
    const declared = JSON.parse(config.dataset.areas);
    const handlers = new Map();
    const identities = new WeakMap();
    const seen = new Set();
    const pending = [];
    const failed = new Map();
    let request;
    let running = false;
    let suspended = false;
    let serial = 0;

    function emit(name, context, extra = {}) {
        document.dispatchEvent(new CustomEvent('af:post-sync-' + name, {
            detail: Object.freeze({...context, ...extra}),
        }));
    }

    // The registration API is for active owner scripts already delivered by AF.
    window.AFPostSync = Object.freeze({
        version: 1,
        nativeReply: typeof window.Thread?.quickReplyDone === 'function',
        register(owner, initialize) {
            if (typeof owner !== 'string' || typeof initialize !== 'function' || handlers.has(owner)) return false;
            handlers.set(owner, initialize);
            return true;
        },
    });

    function postRoot(pid) {
        const root = document.getElementById('post_' + pid);
        return root && posts.contains(root) ? root : null;
    }

    function contextFor(root, pid, operation, source) {
        const body = document.getElementById('pid_' + pid);
        if (!body || !root.contains(body)) return null;
        const marker = body.querySelector('[data-af-sync-reply="' + pid + '"]');
        if (operation === 'reply' && (!marker || marker.dataset.afSyncReply !== String(pid)
            || marker.dataset.afSyncThread !== String(tid))) return null;

        const identity = root.querySelector('[data-af-sync-post="' + pid + '"]');
        if (identity) identities.set(root, Number(identity.dataset.afSyncAuthor));
        const uid = identities.get(root);
        return Object.freeze({
            version: 1, tid, pid, uid: Number.isSafeInteger(uid) ? uid : undefined,
            operation, source, operationId: operation === 'reply' ? 'reply:' + pid : operation + ':' + pid + ':' + (++serial),
        });
    }

    function nodes(area, scope, entity) {
        // Scope and area are checked against locally declared, fixed names.
        return document.querySelectorAll('[data-af-sync-area="' + area + '"][data-af-sync-' + scope + '="' + entity + '"]');
    }

    function areasFor(context) {
        return Object.keys(declared).filter(area => {
            const [scope, operations] = declared[area];
            if (!operations.includes(context.operation)) return false;
            if (scope === 'tid') return nodes(area, scope, tid).length > 0;
            if (scope === 'pid') return context.operation !== 'visibility' && nodes(area, scope, context.pid).length > 0;
            if (context.threadOnly) return false;
            if (context.uid !== undefined) return context.uid > 0 && nodes(area, scope, context.uid).length > 0;
            // A custom postbit may omit the identity anchor. The server still
            // resolves the author from the visible post. Only request areas
            // known to be present somewhere on this thread.
            return Boolean(posts.querySelector('[data-af-sync-area="' + area + '"]'));
        });
    }

    function updateNativeRank(root, uid) {
        if (!(uid > 0)) return;
        for (const kind of ['title', 'stars']) {
            const selector = '[data-af-sync-native-decoration="' + kind + '"][data-af-sync-uid="' + uid + '"]';
            const fresh = root.querySelector(selector);
            if (!fresh) continue;
            // These are the stock MyBB title and star templates from the
            // just-inserted post. Custom interactive markup is left alone.
            if (kind === 'stars' && [...fresh.children].some(node => !['IMG', 'BR'].includes(node.tagName))) continue;
            for (const current of posts.querySelectorAll(selector)) {
                if (current === fresh || current.innerHTML === fresh.innerHTML) continue;
                if (kind === 'title') {
                    setValue(current, fresh.textContent);
                } else {
                    const children = [...fresh.children].map(node => {
                        const copy = document.createElement(node.tagName);
                        for (const attribute of ['src', 'alt', 'title', 'class']) {
                            if (node.hasAttribute(attribute)) copy.setAttribute(attribute, node.getAttribute(attribute));
                        }
                        return copy;
                    });
                    current.replaceChildren(...children);
                }
            }
        }
    }

    function confirmed(root, context) {
        if (!context || seen.has(context.operationId)) return;
        seen.add(context.operationId);
        if (seen.size > 256) seen.delete(seen.values().next().value);
        const areas = areasFor(context);
        emit('confirmed', context, {areas: Object.freeze([...areas])});
        if (root) {
            if (context.source === 'mybb-quick-reply') updateNativeRank(root, context.uid);
            emit('postbit', context, {root});
            for (const [owner, initialize] of handlers) {
                try {
                    initialize(root, context);
                } catch {
                    emit('partial', context, {codes: Object.freeze({[owner]: 'DOM_INIT'})});
                }
            }
        }
        if (areas.length) {
            pending.push({context, areas});
            drain();
        } else {
            emit('complete', context, {areas: Object.freeze([])});
        }
    }

    function setValue(node, text) {
        if (node.textContent === text) return;
        if (node.childNodes.length === 1 && node.firstChild.nodeType === Node.TEXT_NODE) {
            node.firstChild.data = text;
        } else {
            node.textContent = text;
        }
    }

    function apply(area, result, context) {
        const scope = declared[area][0];
        if (result.scope !== scope || !result.values || typeof result.values !== 'object') return;
        const entity = context[scope];
        for (const node of nodes(area, scope, entity)) {
            const fields = node.hasAttribute('data-af-sync-field') ? [node] : node.querySelectorAll('[data-af-sync-field]');
            for (const field of fields) {
                const value = result.values[field.dataset.afSyncField];
                if (typeof value !== 'string') continue;
                setValue(field, value);
                if (field.hasAttribute('data-af-sync-hide-empty')) field.hidden = value === '';
            }
            for (const choice of node.querySelectorAll('[data-af-sync-choice]')) {
                const value = result.values[choice.dataset.afSyncChoice];
                if (typeof value !== 'string') continue;
                const active = value === choice.dataset.afSyncChoiceId;
                if (active) {
                    choice.setAttribute('aria-current', 'step');
                    if (choice.dataset.afSyncChoiceComponent) choice.setAttribute('data-atf-component', choice.dataset.afSyncChoiceComponent);
                } else {
                    choice.removeAttribute('aria-current');
                    if (choice.dataset.afSyncChoiceComponent) choice.removeAttribute('data-atf-component');
                }
                const label = choice.querySelector('[data-af-sync-choice-label]');
                if (label) label.hidden = !active;
            }
            for (const form of node.querySelectorAll('form[data-af-sync-show][data-af-sync-revision]')) {
                const revision = result.values[form.dataset.afSyncRevision];
                const visible = result.values[form.dataset.afSyncShow];
                if (typeof revision !== 'string' || !/^[0-9]{1,20}$/.test(revision)
                    || (visible !== '0' && visible !== '1')) continue;
                const input = form.querySelector('input[type="hidden"][name="revision"]');
                if (input) {
                    input.value = revision;
                    form.hidden = visible === '0';
                }
            }
            for (const state of node.querySelectorAll('[data-af-sync-class]')) {
                const value = result.values[state.dataset.afSyncClass];
                if (typeof value !== 'string' || !/^[a-z_]{1,32}$/.test(value)) continue;
                const prefix = state.dataset.afSyncClassPrefix;
                state.classList.remove(prefix + state.dataset.afSyncClassValue);
                state.classList.add(prefix + value);
                state.dataset.afSyncClassValue = value;
            }
            const title = result.values[node.dataset.afSyncTitle];
            if (typeof title === 'string') {
                node.setAttribute('title', title);
                node.setAttribute('data-af-title', title);
            }
            const progress = result.values[node.dataset.afSyncProgress];
            if (typeof progress === 'string' && /^(?:[0-9]{1,2}|100)$/.test(progress)) {
                node.setAttribute('aria-valuenow', progress);
                const fill = node.querySelector('[data-af-sync-fill]');
                if (fill) fill.style.width = progress + '%';
            }
        }
    }

    function showRetry() {
        let status = document.getElementById('af-post-sync-status');
        if (!failed.size) {
            if (status) status.hidden = true;
            return;
        }
        if (!status) {
            status = document.createElement('div');
            status.id = 'af-post-sync-status';
            status.setAttribute('role', 'status');
            status.append(document.createTextNode(config.dataset.error + ' '));
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.textContent = config.dataset.retry;
            retry.addEventListener('click', () => {
                pending.push(...failed.values());
                failed.clear();
                showRetry();
                drain();
            });
            status.append(retry);
            posts.after(status);
        }
        status.hidden = false;
    }

    async function sync(job) {
        const {context, areas} = job;
        const key = window.my_post_key;
        const controller = new AbortController();
        request = controller;
        const timeout = setTimeout(() => controller.abort(), 8000);
        let failures;
        let synced = [];
        try {
            const url = new URL(endpoint);
            url.searchParams.set('action', 'af_post_sync');
            const body = new URLSearchParams({
                version: '1', tid, pid: context.pid, viewer, operation: context.operation,
                areas: areas.join(','), my_post_key: key,
            });
            const response = await fetch(url, {method: 'POST', body, credentials: 'same-origin',
                cache: 'no-store', signal: controller.signal});
            const data = await response.json();
            if (suspended || request !== controller || key !== window.my_post_key || data.code === 'SESSION') return;
            if (!response.ok) throw new Error('READ_FAILED');
            const actual = data.context;
            if (data.version !== 1 || !data.areas || !data.failures || !actual || actual.viewer !== viewer || actual.tid !== tid
                || actual.pid !== context.pid || actual.operation !== context.operation || !Number.isSafeInteger(actual.uid)
                || (context.uid !== undefined && actual.uid !== context.uid)) throw new Error('CONTEXT_MISMATCH');
            failures = data.failures;
            for (const area of areas) {
                if (data.areas[area]) {
                    try {
                        apply(area, data.areas[area], actual);
                        synced.push(area);
                    } catch {
                        failures[area] = 'DOM_UPDATE';
                    }
                }
            }
            if (synced.length) emit('updated', {...context, uid: actual.uid}, {areas: Object.freeze(synced)});
        } catch {
            if (suspended || request !== controller || key !== window.my_post_key) return;
            failures = Object.fromEntries(areas.map(area => [area, 'READ_FAILED']));
        } finally {
            clearTimeout(timeout);
            if (request === controller) request = undefined;
        }

        const retry = areas.filter(area => has(failures, area));
        if (retry.length) {
            if (failed.size >= 8 && !failed.has(context.pid)) failed.delete(failed.keys().next().value);
            failed.set(context.pid, {context, areas: retry});
            emit('partial', context, {codes: Object.freeze(failures)});
        } else {
            failed.delete(context.pid);
            emit('complete', context, {areas: Object.freeze(synced)});
        }
        showRetry();
    }

    async function drain() {
        if (running || suspended) return;
        running = true;
        try {
            while (pending.length && !suspended) await sync(pending.shift());
        } finally {
            running = false;
        }
    }

    function replyPid(xhr) {
        try {
            const json = JSON.parse(xhr.responseText);
            if (!json || has(json, 'errors') || typeof json.data !== 'string') return null;
            const fragment = document.createElement('template');
            fragment.innerHTML = json.data;
            const markers = fragment.content.querySelectorAll('[data-af-sync-reply]');
            if (markers.length !== 1) return null;
            const marker = markers[0];
            const pid = marker.dataset.afSyncReply;
            if (!id.test(pid) || marker.dataset.afSyncThread !== String(tid)
                || !marker.closest('[id="pid_' + pid + '"]') || !marker.closest('[id="post_' + pid + '"]')) return null;
            return Number(pid);
        } catch {
            return null;
        }
    }

    if (window.Thread && typeof window.Thread.quickReplyDone === 'function') {
        const done = window.Thread.quickReplyDone;
        window.Thread.quickReplyDone = function (xhr, status) {
            const pid = status === 'success' ? replyPid(xhr) : null;
            const existing = pid && postRoot(pid);
            const result = done.apply(this, arguments);
            if (pid && !existing) {
                const root = postRoot(pid);
                if (root && document.getElementById('lastpid')?.value === String(pid)) {
                    const context = contextFor(root, pid, 'reply', 'mybb-quick-reply');
                    try {
                        confirmed(root, context);
                    } catch {
                        if (context) emit('partial', context, {codes: Object.freeze({core: 'DOM_INIT'})});
                    }
                }
            }
            return result;
        };
    }

    function visibilityChanged(url, xhr) {
        const action = url.searchParams.get('action');
        const affectedPid = Number(url.searchParams.get('pid'));
        if (url.searchParams.get('ajax') !== '1' || !id.test(String(affectedPid))
            || !['deletepost', 'restorepost'].includes(action)
            || url.searchParams.get(action === 'deletepost' ? 'delete' : 'restore') !== '1') return;
        const affected = postRoot(affectedPid);
        if (!affected) return;
        const identity = contextFor(affected, affectedPid, 'visibility', 'mybb-post-visibility');
        xhr.done(value => {
            let data;
            try { data = typeof value === 'string' ? JSON.parse(value) : value; } catch { return; }
            if (!data || has(data, 'errors') || String(data.first) === '1'
                || !(String(data.data) === '1' || (action === 'deletepost' && String(data.data) === '2'))) return;
            // Native uses complete() for these operations.
            queueMicrotask(() => refreshVisibility(affected, identity, affectedPid, action === 'restorepost'));
        });
    }

    function refreshVisibility(affected, identity, affectedPid, restored) {
        const visible = [...posts.querySelectorAll('[id^="post_"].post:not(.deleted_post):not(.unapproved_post)')]
            .filter(root => root.id !== affected.id || restored);
        const sameAuthor = identity?.uid > 0 && visible.find(root => {
            const pid = Number(root.id.slice(5));
            return contextFor(root, pid, 'visibility', 'mybb-post-visibility')?.uid === identity.uid;
        });
        const anchor = sameAuthor || visible[0];
        if (!anchor) return;
        const pid = Number(anchor.id.slice(5));
        confirmed(null, Object.freeze({...contextFor(anchor, pid, 'visibility', 'mybb-post-visibility'),
            version: 1, tid, pid, operation: 'visibility', source: 'mybb-post-visibility',
            affectedPid, threadOnly: !sameAuthor, operationId: 'visibility:' + affectedPid + ':' + (++serial),
        }));
    }

    if (window.jQuery?.ajaxPrefilter) {
        window.jQuery.ajaxPrefilter((options, original, xhr) => {
            if ((options.type || '').toUpperCase() !== 'POST') return;
            let url;
            try { url = new URL(options.url, document.baseURI); } catch { return; }
            if (url.origin !== endpoint.origin) return;
            if (url.pathname === new URL('editpost.php', endpoint).pathname) {
                visibilityChanged(url, xhr);
                return;
            }
            if (url.pathname !== endpoint.pathname || url.searchParams.get('action') !== 'edit_post'
                || url.searchParams.get('do') !== 'update_post') return;
            const pid = url.searchParams.get('pid');
            if (!pid || !id.test(pid)) return;
            const root = postRoot(pid);
            const temp = document.getElementById('pid_' + pid + '_temp');
            if (!root || !temp) return;
            const context = contextFor(root, Number(pid), 'edit', 'mybb-quick-edit');
            xhr.done(value => {
                let data;
                try { data = typeof value === 'string' ? JSON.parse(value) : value; } catch { return; }
                if (!data || typeof data.message !== 'string' || has(data, 'errors')
                    || has(data, 'moderation_thread')) return;
                const moderated = has(data, 'moderation_post');
                if (!moderated && !has(data, 'editedmsg')) return;
                // The native jEditable success callback applies message/editedmsg
                // and removes its temporary clone in the same call stack.
                queueMicrotask(() => {
                    if (!temp.isConnected && postRoot(pid) === root) {
                        if (moderated) refreshVisibility(root, context, Number(pid), false);
                        else confirmed(root, context);
                    }
                });
            });
        });
    }

    document.addEventListener('acs:publication-confirmed', event => {
        const receipt = event.detail;
        if (!receipt || receipt.tid !== tid || !id.test(String(receipt.pid))
            || !/^[a-f0-9]{32}$/.test(receipt.submissionId)) return;
        const root = postRoot(receipt.pid);
        // The ACS receipt transport may confirm before its post is on this page.
        // Existing thread data can refresh without synthesizing a postbit.
        confirmed(null, Object.freeze({
            version: 1, tid, pid: receipt.pid, operation: 'reply', source: 'acs-receipt',
            uid: root ? contextFor(root, receipt.pid, 'edit', 'acs-receipt')?.uid : undefined,
            operationId: 'acs:' + receipt.submissionId,
        }));
    });

    addEventListener('pagehide', () => {
        suspended = true;
        if (request) request.abort();
        request = undefined;
        pending.length = 0;
        failed.clear();
        showRetry();
    });
    addEventListener('pageshow', () => { suspended = false; });
}());
