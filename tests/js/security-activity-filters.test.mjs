import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeSecurityActivityFilters } from '../../resources/js/security-activity-filters.js';

class FakeFormData {
    constructor(form) {
        this.values = form.controls
            .filter((control) => control.name)
            .map((control) => [control.name, control.value]);
    }

    [Symbol.iterator]() {
        return this.values[Symbol.iterator]();
    }
}

class FakeAbortController {
    constructor() {
        this.signal = {};
    }

    abort() {
        this.signal.aborted = true;
    }
}

const jsonResponse = (payload, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    headers: { get: () => 'application/json; charset=utf-8' },
    text: async () => JSON.stringify(payload),
});

function fixture(fetchResponse = async () => jsonResponse({ html: 'updated activity rows' })) {
    const formListeners = {};
    const resultListeners = {};
    const windowListeners = {};
    const timers = new Map();
    const calls = [];
    const logs = [];
    let timerId = 0;
    const action = {
        name: 'action',
        value: 'donor_deleted',
        dispatchEvent() {},
    };
    const search = { name: 'search', value: 'donor', matches: (selector) => selector === '[name="search"]' };
    const dateFrom = { name: 'date_from', value: '' };
    const dateTo = { name: 'date_to', value: '' };
    const staffRole = { name: 'staff_role', value: 'staff' };
    const clearButton = { hidden: false };
    const form = {
        action: 'https://barangay.test/system-security',
        controls: [staffRole, action, search, dateFrom, dateTo],
        addEventListener: (name, callback) => { formListeners[name] = callback; },
        querySelector: (selector) => ({
            '[name="action"]': action,
            '[name="search"]': search,
            '[name="date_from"]': dateFrom,
            '[name="date_to"]': dateTo,
            '[data-activity-clear]': clearButton,
        })[selector] || null,
    };
    const results = {
        innerHTML: 'existing activity rows',
        attributes: {},
        setAttribute(name, value) { this.attributes[name] = value; },
        addEventListener: (name, callback) => { resultListeners[name] = callback; },
    };
    const loading = { hidden: true };
    const errorMessage = { hidden: true, textContent: '' };
    const document = {
        querySelector: (selector) => ({
            '[data-activity-filter-form]': form,
            '[data-activity-results]': results,
            '[data-activity-loading]': loading,
            '[data-activity-error]': errorMessage,
        })[selector] || null,
    };
    const window = {
        location: { href: 'https://barangay.test/system-security?staff_role=staff' },
        history: {
            state: null,
            entries: [],
            pushState(state, _title, url) {
                this.state = state;
                this.entries.push({ mode: 'push', url });
                window.location.href = url;
            },
            replaceState(state, _title, url) {
                this.state = state;
                this.entries.push({ mode: 'replace', url });
                window.location.href = url;
            },
        },
        scrollX: 4,
        scrollY: 620,
        scrollPositions: [],
        scrollTo(x, y) { this.scrollPositions.push([x, y]); },
        URLSearchParams,
        FormData: FakeFormData,
        Event: class { constructor(type, options) { this.type = type; this.bubbles = options.bubbles; } },
        AbortController: FakeAbortController,
        DOMParser: class {
            parseFromString(html) {
                const match = html.match(/<div[^>]*data-activity-results[^>]*>([\s\S]*?)<\/div>/i);
                return { querySelector: () => match ? { innerHTML: match[1] } : null };
            }
        },
        console: { error: (...args) => logs.push(args) },
        setTimeout(callback) {
            const id = ++timerId;
            timers.set(id, callback);
            return id;
        },
        clearTimeout(id) { timers.delete(id); },
        addEventListener: (name, callback) => { windowListeners[name] = callback; },
        async fetch(url, options) {
            calls.push({ url, options });
            return fetchResponse(url, options);
        },
    };
    initializeSecurityActivityFilters(document, window);

    return {
        action, calls, clearButton, dateFrom, dateTo, errorMessage, form, formListeners, loading,
        results, search, staffRole, timers, window, windowListeners, resultListeners,
        logs,
    };
}

const flush = () => new Promise((resolve) => setImmediate(resolve));
const runTimer = async (fixture) => {
    const [id, callback] = fixture.timers.entries().next().value;
    fixture.timers.delete(id);
    await callback();
};

test('filter submit fetches activity only and updates URL while preserving scroll', async () => {
    const f = fixture();
    let prevented = false;
    f.formListeners.submit({ preventDefault() { prevented = true; } });
    await flush();

    assert.equal(prevented, true);
    assert.equal(f.calls[0].url, 'https://barangay.test/system-security?staff_role=staff&action=donor_deleted&search=donor');
    assert.equal(f.calls[0].options.method, 'GET');
    assert.equal(f.calls[0].options.headers.Accept, 'application/json');
    assert.equal(f.calls[0].options.headers['X-Requested-With'], 'XMLHttpRequest');
    assert.equal(f.results.innerHTML, 'updated activity rows');
    assert.deepEqual(f.window.scrollPositions, [[4, 620]]);
    assert.equal(f.window.history.entries[0].mode, 'push');
    assert.equal(f.loading.hidden, true);
    assert.equal(f.results.attributes['aria-busy'], 'false');
});

test('filter requests use the current route when the generated form URL has the wrong base path', async () => {
    const f = fixture();
    f.form.action = 'https://configured.example/system-security';
    f.window.location.href = 'https://barangay.test/capstone/public/system-security?staff_role=staff';

    f.formListeners.submit({ preventDefault() {} });
    await flush();

    assert.equal(
        f.calls[0].url,
        'https://barangay.test/capstone/public/system-security?staff_role=staff&action=donor_deleted&search=donor',
    );
});

test('action changes fetch immediately and clear resets only activity filters', async () => {
    const f = fixture();
    f.formListeners.change({ target: { matches: (selector) => selector === '[data-security-action-filter]' } });
    await flush();
    assert.equal(f.calls.length, 1);
    assert.match(f.calls[0].url, /action=donor_deleted/);

    let prevented = false;
    f.formListeners.click({
        target: { closest: (selector) => selector === '[data-activity-clear]' ? f.clearButton : null },
        preventDefault() { prevented = true; },
    });
    await flush();

    assert.equal(prevented, true);
    assert.equal(f.calls.length, 2);
    assert.equal(f.calls[1].url, 'https://barangay.test/system-security?staff_role=staff');
    assert.equal(f.action.value, '');
    assert.equal(f.search.value, '');
    assert.equal(f.clearButton.hidden, true);
});

test('date changes fetch activity results with the selected range', async () => {
    const f = fixture();
    f.dateFrom.value = '2026-01-01';
    f.dateTo.value = '2026-01-31';

    f.formListeners.change({
        target: { matches: (selector) => selector === '[data-security-date-filter]' },
    });
    await flush();

    assert.equal(f.calls.length, 1);
    assert.match(f.calls[0].url, /date_from=2026-01-01/);
    assert.match(f.calls[0].url, /date_to=2026-01-31/);
});

test('search input updates results without adding a history entry for each keystroke', async () => {
    const f = fixture();
    f.formListeners.input({ target: f.search });
    await runTimer(f);
    await flush();
    f.search.value = 'donor deleted';
    f.formListeners.input({ target: f.search });
    await runTimer(f);
    await flush();

    assert.equal(f.calls.length, 2);
    assert.equal(f.window.history.entries[0].mode, 'push');
    assert.equal(f.window.history.entries[1].mode, 'replace');
    assert.match(f.window.location.href, /search=donor\+deleted/);
});

test('pagination is fetched and browser back/forward re-fetches its URL', async () => {
    const f = fixture();
    const link = { href: 'https://barangay.test/system-security?action=donor_deleted&search=donor&page=2' };
    let prevented = false;
    f.resultListeners.click({
        target: {
            closest: (selector) => selector === '[data-activity-pagination] a[href]' ? link : null,
        },
        preventDefault() { prevented = true; },
    });
    await flush();
    assert.equal(prevented, true);
    assert.equal(f.calls[0].url, link.href);

    f.window.location.href = 'https://barangay.test/system-security?staff_role=staff';
    f.windowListeners.popstate();
    await flush();
    assert.equal(f.calls[1].url, f.window.location.href);
    assert.equal(f.window.history.entries.length, 1);
});

test('pagination links are rebased onto the current page route', async () => {
    const f = fixture();
    f.form.action = 'https://configured.example/system-security';
    f.window.location.href = 'https://barangay.test/capstone/public/system-security?staff_role=staff';
    const link = { href: 'https://configured.example/system-security?action=donor_deleted&page=2' };
    f.resultListeners.click({
        target: {
            closest: (selector) => selector === '[data-activity-pagination] a[href]' ? link : null,
        },
        preventDefault() {},
    });
    await flush();

    assert.equal(
        f.calls[0].url,
        'https://barangay.test/capstone/public/system-security?action=donor_deleted&page=2',
    );
});

test('request errors preserve existing activity and show a useful message', async () => {
    const f = fixture(async () => jsonResponse({ errors: { search: ['The search is too long.'] } }, 422));
    f.formListeners.submit({ preventDefault() {} });
    await flush();

    assert.equal(f.results.innerHTML, 'existing activity rows');
    assert.equal(f.errorMessage.hidden, false);
    assert.equal(f.errorMessage.textContent, 'The search is too long.');
    assert.equal(f.loading.hidden, true);
    assert.equal(f.window.history.entries.length, 0);
    assert.equal(f.logs[0][1].status, 422);
});

test('a pending request shows loading state without clearing existing results', async () => {
    let resolveResponse;
    const f = fixture(() => new Promise((resolve) => { resolveResponse = resolve; }));
    f.formListeners.submit({ preventDefault() {} });

    assert.equal(f.loading.hidden, false);
    assert.equal(f.results.attributes['aria-busy'], 'true');
    assert.equal(f.results.innerHTML, 'existing activity rows');

    resolveResponse(jsonResponse({ html: 'new activity rows' }));
    await flush();
    assert.equal(f.loading.hidden, true);
    assert.equal(f.results.innerHTML, 'new activity rows');
});

test('a successful HTML document response updates only its activity-results container', async () => {
    const f = fixture(async () => ({
        ok: true,
        status: 200,
        headers: { get: () => 'text/html; charset=utf-8' },
        text: async () => '<!doctype html><html><body><main><div data-activity-results><article>HTML activity</article></div></main></body></html>',
    }));
    f.formListeners.submit({ preventDefault() {} });
    await flush();

    assert.equal(f.results.innerHTML, '<article>HTML activity</article>');
    assert.equal(f.errorMessage.hidden, true);
});

test('a redirected full page without activity results is reported without replacing results', async () => {
    const f = fixture(async () => ({
        ok: true,
        status: 200,
        headers: { get: () => 'text/html; charset=utf-8' },
        text: async () => '<!doctype html><html><body><form>Sign in</form></body></html>',
    }));
    f.formListeners.submit({ preventDefault() {} });
    await flush();

    assert.equal(f.results.innerHTML, 'existing activity rows');
    assert.match(f.errorMessage.textContent, /session may have expired/);
    assert.equal(f.logs[0][1].status, 200);
});

test('server errors expose the status without exposing server response details', async () => {
    const f = fixture(async () => jsonResponse({ message: 'Sensitive database connection details.' }, 500));
    f.formListeners.submit({ preventDefault() {} });
    await flush();

    assert.equal(f.results.innerHTML, 'existing activity rows');
    assert.equal(f.errorMessage.hidden, false);
    assert.match(f.errorMessage.textContent, /HTTP 500/);
    assert.doesNotMatch(f.errorMessage.textContent, /Sensitive database/);
    assert.equal(f.logs[0][1].status, 500);
});
