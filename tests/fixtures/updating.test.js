// Runs resources/assets/foundation-updating.js against a pretend browser.
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const source = fs.readFileSync(path.join(__dirname, '../../resources/assets/foundation-updating.js'), 'utf8');
const tick = () => new Promise((resolve) => setImmediate(resolve));

function browser() {
    const timers = [];
    const events = {};
    const calls = [];
    const state = { up: true, status: 200, offline: false, notice: null, hook: null };
    const on = (name, handler) => { (events[name] = events[name] || []).push(handler); };
    const element = () => {
        const attributes = {};

        return {
            attributes, isConnected: false,
            setAttribute: (name, value) => { attributes[name] = value; },
            removeAttribute: (name) => { delete attributes[name]; },
            append() {}, showPopover() {}, hidePopover() {},
        };
    };
    const window = {
        addEventListener: on,
        Livewire: { hook: (name, handler) => { state.hook = handler; } },
        fetch: (input) => {
            calls.push(String(input));
            if (state.offline) return Promise.reject(new TypeError('Failed to fetch'));

            return Promise.resolve({ status: state.status, ok: state.status < 300 });
        },
    };
    const document = {
        currentScript: null,
        addEventListener: on,
        createElement: element,
        body: { appendChild: (node) => { node.isConnected = true; state.notice = node; } },
    };

    vm.runInNewContext(source, {
        window, document, location: new URL('https://app.test/page'), URL, Headers, Request,
        setTimeout: (callback) => timers.push(callback),
    });

    return {
        state, calls, fetch: (...args) => window.fetch(...args),
        shown: () => !! state.notice && 'data-shown' in state.notice.attributes,
        async runTimers() { timers.splice(0).forEach((callback) => callback()); await tick(); await tick(); },
        fail(status) {
            let prevented = false;
            state.hook({ fail: (callback) => callback({ status, preventDefault: () => { prevented = true; } }) });

            return prevented;
        },
    };
}

(async () => {
    // Ordinary answers, app errors included, change nothing.
    let page = browser();
    for (const status of [200, 404, 419, 422, 500]) {
        page.state.status = status;
        assert.strictEqual((await page.fetch('/x')).status, status);
        assert.strictEqual(page.shown(), false);
        assert.strictEqual(page.fail(status), false, `${status} keeps Livewire's handling`);
    }

    // A server that is away shows the notice until /up answers.
    for (const status of [502, 503, 504]) {
        page = browser();
        page.state.status = status;
        assert.strictEqual((await page.fetch('/x')).status, status);
        assert.strictEqual(page.shown(), true);
        assert.strictEqual(page.fail(status), true);
        await page.runTimers();
        assert.strictEqual(page.shown(), true, 'still away');
        page.state.status = 200;
        await page.runTimers();
        assert.strictEqual(page.calls.at(-1), '/up');
        assert.strictEqual(page.shown(), false);
    }

    // No answer at all.
    page = browser();
    page.state.offline = true;
    await assert.rejects(page.fetch('/x'), TypeError);
    assert.strictEqual(page.shown(), true);

    // A cancelled request, and another site, are not the server being away.
    page = browser();
    page.state.offline = true;
    await assert.rejects(page.fetch('/x', { signal: { aborted: true } }), TypeError);
    await assert.rejects(page.fetch('https://elsewhere.test/x'), TypeError);
    assert.strictEqual(page.shown(), false);

    // A wire:navigate visit waits and is made again once the app is back.
    page = browser();
    page.state.status = 502;
    let landed = null;
    page.fetch('/next', { headers: { 'X-Livewire-Navigate': '1' } }).then((response) => { landed = response; });
    await tick();
    assert.strictEqual(landed, null);
    assert.strictEqual(page.shown(), true);
    page.state.status = 200;
    await page.runTimers();
    assert.strictEqual(landed.status, 200);
    assert.deepStrictEqual(page.calls, ['/next', '/up', '/next']);
})().catch((error) => {
    console.error(error);
    process.exit(1);
});
