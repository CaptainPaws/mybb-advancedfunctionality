'use strict';

// Run against a disposable MyBB forum. The configured user must own the last post.
const {strict: assert} = require('node:assert');
const {chromium} = require('playwright');

async function replyValue(textarea, next) {
    return textarea.evaluate((node, value) => {
        const instance = window.jQuery?.fn.sceditor && window.jQuery(node).sceditor('instance');
        if (value !== undefined) {
            if (instance && !instance.__afAeSourceAdapter) {
                instance.val(value);
                instance.updateOriginal();
            } else {
                node.value = value;
            }
            node.dispatchEvent(new Event('input', {bubbles: true}));
        }
        return instance && !instance.__afAeSourceAdapter ? instance.val() : node.value;
    }, next);
}

async function main() {
    const {AF_SYNC_TEST_THREAD, AF_SYNC_TEST_STATE, AF_SYNC_TEST_CHROMIUM, AF_SYNC_TEST_APC,
        AF_SYNC_TEST_MODE, AF_SYNC_TEST_OWNER_AREAS, AF_SYNC_TEST_VISIBILITY} = process.env;
    assert(AF_SYNC_TEST_THREAD && AF_SYNC_TEST_STATE, 'Set AF_SYNC_TEST_THREAD and AF_SYNC_TEST_STATE for the test forum.');
    const browser = await chromium.launch({executablePath: AF_SYNC_TEST_CHROMIUM || undefined});
    try {
        const page = await browser.newPage({storageState: AF_SYNC_TEST_STATE});
        await page.addInitScript(mode => {
            if (mode) localStorage.setItem('af_ae_editor_mode', mode);
            window.syncEvents = [];
            for (const name of ['confirmed', 'updated', 'complete', 'partial']) {
                document.addEventListener('af:post-sync-' + name, event => {
                    window.syncEvents.push({event: name, ...event.detail});
                });
            }
        }, AF_SYNC_TEST_MODE);
        await page.goto(AF_SYNC_TEST_THREAD);
        await page.waitForFunction(() => window.AFPostSync?.version === 1);
        const settings = await page.locator('meta[name="af-post-sync"]').evaluate(node => ({...node.dataset}));
        const form = page.locator('#quick_reply_form');
        const textarea = form.locator('textarea[name="message"]');
        assert.equal(await page.locator('script[src*="forcerefresh.js"]').count(), 0);
        if (AF_SYNC_TEST_MODE) {
            await page.waitForFunction(mode => {
                const node = document.querySelector('#quick_reply_form textarea[name="message"]');
                if (mode === 'source') return Boolean(node?.__afAeAdapter && window.afAeResolveEditorMode?.(node) === 'source');
                const editor = node && window.jQuery?.fn.sceditor && window.jQuery(node).sceditor('instance');
                return Boolean(editor && !editor.__afAeSourceAdapter && !editor.inSourceMode());
            }, AF_SYNC_TEST_MODE);
        }
        const replies = page.locator('#posts [id^="post_"].post');
        const lastPid = await form.locator('#lastpid').inputValue();
        const originalHash = await form.locator('#posthash').inputValue();
        const native = page.locator('[data-af-sync-area="native"][data-af-sync-uid="' + settings.viewer + '"]');
        const count = await native.first().textContent();
        const originalReplies = await replies.count();
        const newReply = 'AF Post Sync test ' + Date.now();
        const draft = 'The next draft must survive a failed data refresh.';
        let nativeWrites = 0;
        let syncRequests = 0;
        let navigation = 0;
        page.on('request', request => {
            const url = new URL(request.url());
            if (request.method() === 'POST' && url.pathname.endsWith('/newreply.php')) nativeWrites++;
            if (url.searchParams.get('action') === 'af_post_sync') syncRequests++;
        });
        page.on('framenavigated', frame => { if (frame === page.mainFrame()) navigation++; });
        const read = '**/xmlhttp.php?action=af_post_sync';
        await page.route(read, route => route.fulfill({status: 503, json: {version: 1, code: 'TEST'}}), {times: 1});
        await replyValue(textarea, newReply);
        await form.locator('#quick_reply_submit').click();
        await page.waitForFunction(() => window.syncEvents.some(value => value.event === 'partial'));
        const pid = await form.locator('#lastpid').inputValue();
        assert.notEqual(pid, lastPid);
        assert.notEqual(await form.locator('#posthash').inputValue(), originalHash);
        assert.equal(await replyValue(textarea), '');
        assert.equal(await replies.count(), originalReplies + 1);
        assert.equal(await page.locator('#pid_' + pid).textContent().then(value => value.includes(newReply)), true);
        assert.equal(nativeWrites, 1);
        assert.equal(syncRequests, 1);
        assert.equal(navigation, 0);

        await replyValue(textarea, draft);
        await page.locator('#af-post-sync-status button').click();
        await page.waitForFunction(() => window.syncEvents.some(value => value.event === 'complete'));
        assert.equal(await replyValue(textarea), draft);
        assert.notEqual(await native.first().textContent(), count);
        assert.equal(new Set(await native.allTextContents()).size, 1);
        assert.equal(nativeWrites, 1);
        assert.equal(syncRequests, 2);
        assert.equal(navigation, 0);
        if (AF_SYNC_TEST_APC) {
            const marker = page.locator('#post_' + pid + ' [data-af-sync-area="apc"]');
            assert((await marker.count()) > 0);
            assert(await marker.first().getAttribute('data-af-title'));
            assert.equal(await page.locator('#posts').evaluate(root => /<af_apc_uid_/.test(root.innerHTML)), false);
            const apc = page.locator('[data-af-sync-area="apc"][data-af-sync-uid="' + settings.viewer + '"] [data-af-sync-field="total"]');
            assert.equal(new Set(await apc.allTextContents()).size, 1);
        }

        await page.locator('#edit_post_' + pid).click();
        await page.locator('#quick_edit_post_' + pid).press('Enter');
        const edit = page.locator('#pid_' + pid);
        await replyValue(edit.locator('textarea[name="value"]'), newReply + ' (edited)');
        await edit.locator('button[type="submit"]').click();
        await page.waitForFunction(() => window.syncEvents.some(value => value.event === 'complete' && value.operation === 'edit'));
        assert((await edit.textContent()).includes('(edited)'));
        assert.equal(await replyValue(textarea), draft);
        assert.equal(nativeWrites, 1);
        assert.equal(navigation, 0);

        const key = await form.locator('[name="my_post_key"]').inputValue();
        const endpoint = new URL('xmlhttp.php?action=af_post_sync', page.url()).href;
        const request = {version: '1', viewer: settings.viewer, tid: settings.tid, pid,
            operation: 'reply', areas: 'native', my_post_key: key};
        const snapshot = await page.request.post(endpoint, {form: request});
        assert.equal(snapshot.status(), 200);
        assert.match(snapshot.headers()['cache-control'], /private, no-store/);
        assert.equal((await snapshot.json()).context.uid, Number(settings.viewer));
        if (AF_SYNC_TEST_OWNER_AREAS) {
            const owners = await page.request.post(endpoint, {form: {...request, areas: AF_SYNC_TEST_OWNER_AREAS}});
            assert.equal(owners.status(), 200);
            const data = await owners.json();
            for (const key of AF_SYNC_TEST_OWNER_AREAS.split(',')) {
                assert(data.areas[key]?.values, 'Expected authoritative area ' + key);
            }
        }
        for (const [expected, overrides] of [
            [403, {my_post_key: ''}],
            [403, {viewer: '0'}],
            [404, {tid: String(Number(settings.tid) + 999999)}],
            [400, {pid: '-1'}],
            [400, {areas: 'native,../balance'}],
        ]) {
            const response = await page.request.post(endpoint, {form: {...request, ...overrides}});
            assert.equal(response.status(), expected);
        }
        assert.equal((await page.request.get(endpoint)).status(), 405);
        if (AF_SYNC_TEST_VISIBILITY) {
            for (const action of ['deletePost', 'restorePost']) {
                await page.evaluate(([action, pid]) => Thread[action](pid), [action, pid]);
                await page.getByRole('button', {name: 'Yes', exact: true}).click();
                await page.waitForFunction(count => window.syncEvents.filter(value =>
                    value.event === 'complete' && value.operation === 'visibility').length >= count, action === 'deletePost' ? 1 : 2);
            }
        }
        await page.goto(new URL('index.php', page.url()).href);
        assert.equal(await page.locator('script[src*="af-post-sync.js"]').count(), 0);
        const owners = [AF_SYNC_TEST_MODE, AF_SYNC_TEST_APC && 'APC', AF_SYNC_TEST_OWNER_AREAS,
            AF_SYNC_TEST_VISIBILITY && 'delete/restore'].filter(Boolean);
        console.log('PASS native Quick Reply, Quick Edit, draft, retry, counts, XMLHTTP guards and delivery scope'
            + (owners.length ? ' (' + owners.join(', ') + ')' : ''));
    } finally {
        await browser.close();
    }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
