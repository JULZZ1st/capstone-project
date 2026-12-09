import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeStaffAccountActions } from '../../resources/js/staff-account-actions.js';

class FakeMenu {
    constructor(rect) {
        this.open = false;
        this.panel = {
            offsetHeight: 100,
            style: {},
            removeAttribute: (name) => {
                if (name === 'style') this.panel.style = {};
            },
        };
        this.trigger = { getBoundingClientRect: () => rect };
    }

    querySelector(selector) {
        return selector === ':scope > div' ? this.panel : this.trigger;
    }

    closest(selector) {
        return selector === '[data-account-actions]' ? this : null;
    }
}

class FakeTarget {
    constructor(menu = null, isDialogAction = false) {
        this.menu = menu;
        this.isDialogAction = isDialogAction;
    }

    closest(selector) {
        if (selector === '[data-account-actions]') return this.menu;
        if (selector === '[data-dialog-open]') return this.isDialogAction ? this : null;
        return null;
    }
}

function fixture() {
    const menus = [
        new FakeMenu({ top: 100, bottom: 120, right: 300 }),
        new FakeMenu({ top: 740, bottom: 760, right: 500 }),
    ];
    const listeners = {};
    const document = {
        querySelectorAll: () => menus,
        addEventListener: (name, callback, capture) => { listeners[name] = { callback, capture }; },
    };
    const window = { innerHeight: 800, innerWidth: 1200 };
    initializeStaffAccountActions(document, window);

    const toggle = (menu, open) => {
        menu.open = open;
        listeners.toggle.callback({ target: menu });
    };

    return { menus, listeners, toggle };
}

test('opening another staff menu closes the first and positions the newly opened menu', () => {
    const { menus, listeners, toggle } = fixture();
    toggle(menus[0], true);
    listeners.click.callback({ target: new FakeTarget(menus[1]) });
    toggle(menus[1], true);

    assert.equal(menus[0].open, false);
    assert.deepEqual(menus[0].panel.style, {});
    assert.equal(menus[1].open, true);
    assert.deepEqual(menus[1].panel.style, {
        position: 'fixed',
        top: '636px',
        right: '700px',
        marginTop: '0',
    });
});

test('clicking outside closes an open staff menu', () => {
    const { menus, listeners, toggle } = fixture();
    toggle(menus[0], true);
    listeners.click.callback({ target: new FakeTarget() });

    assert.equal(menus[0].open, false);
    assert.deepEqual(menus[0].panel.style, {});
});

test('clicking another table row or empty table space closes the active menu', () => {
    const { menus, listeners, toggle } = fixture();
    toggle(menus[0], true);
    listeners.click.callback({ target: new FakeTarget() });

    assert.equal(menus[0].open, false);
    assert.deepEqual(menus[0].panel.style, {});
});

test('clicking the same Actions trigger twice toggles it closed', () => {
    const { menus, listeners, toggle } = fixture();
    toggle(menus[0], true);
    listeners.click.callback({ target: new FakeTarget(menus[0]) });
    assert.equal(menus[0].open, true);

    toggle(menus[0], false);
    assert.equal(menus[0].open, false);
    assert.deepEqual(menus[0].panel.style, {});
});

test('selecting each dialog action closes the active menu', () => {
    for (const action of ['View Details', 'Edit Account', 'Deactivate Account']) {
        const { menus, listeners, toggle } = fixture();
        toggle(menus[0], true);
        listeners.click.callback({ target: new FakeTarget(menus[0], true) });

        assert.equal(menus[0].open, false, `${action} closes the menu`);
        assert.deepEqual(menus[0].panel.style, {});
    }
});

test('scrolling closes open staff menus using a capture listener', () => {
    const { menus, listeners, toggle } = fixture();
    toggle(menus[0], true);
    listeners.scroll.callback();

    assert.equal(listeners.scroll.capture, true);
    assert.equal(menus[0].open, false);
    assert.deepEqual(menus[0].panel.style, {});
});
