import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import TabsController from '../../tabs/assets/controllers/tabs_controller.js';
import { moved as tabsMoved } from '../../tabs/assets/controllers/tabs_core.js';
import { browser, FakeElement, keydown, stimulate } from './fake.mjs';

beforeEach(() => {
    browser();
});

test('tabs: the keys', () => {
    assert.equal(tabsMoved('ArrowRight', 2, 3), 0);
    assert.equal(tabsMoved('ArrowLeft', 0, 3), 2);
    assert.equal(tabsMoved('ArrowRight', 0, 3, { rtl: true }), 2);
    assert.equal(tabsMoved('ArrowLeft', 0, 3, { rtl: true }), 1);
    assert.equal(tabsMoved('ArrowDown', 0, 3), null);
    assert.equal(tabsMoved('ArrowUp', 0, 3), null);
    assert.equal(tabsMoved('ArrowDown', 0, 3, { vertical: true }), 1);
    assert.equal(tabsMoved('ArrowUp', 0, 3, { vertical: true }), 2);
    assert.equal(tabsMoved('ArrowRight', 0, 3, { vertical: true }), null);
    assert.equal(tabsMoved('ArrowLeft', 0, 3, { vertical: true }), null);
    assert.equal(tabsMoved('Home', 2, 3), 0);
    assert.equal(tabsMoved('End', 0, 3), 2);
    assert.equal(tabsMoved('a', 0, 3), null);
});

const tabs = (active = '') => {
    const triggers = ['a', 'b'].map((id) =>
        Object.assign(new FakeElement({ dataset: { tabId: id } }), { parentElement: new FakeElement() }),
    );
    const panels = ['a', 'b'].map((id) => new FakeElement({ dataset: { tabId: id } }));
    const controller = stimulate(TabsController, {
        targets: { trigger: triggers, tab: panels },
        values: { activeTab: active },
    });

    return { controller, triggers, panels };
};

test('tabs: the first opens when none was asked for, one panel shows', () => {
    const { controller, triggers, panels } = tabs();
    controller.connect();
    assert.equal(controller.activeTabValue, 'a');
    assert.equal(triggers[0].getAttribute('aria-selected'), 'true');
    assert.equal(triggers[0].getAttribute('tabindex'), '0');
    assert.equal(triggers[1].getAttribute('tabindex'), '-1');
    assert.equal(panels[0].hidden, false);
    assert.equal(panels[1].hidden, true);
    assert.equal(panels[1].dataset.state, 'inactive');
});

test('tabs: a click opens, the arrows move the selection and the focus', () => {
    const { controller, triggers, panels } = tabs('a');
    controller.connect();
    controller.open({ currentTarget: triggers[1] });
    assert.equal(panels[1].hidden, false);
    assert.equal(panels[1].dataset.active, 'true');

    const event = keydown('ArrowRight', triggers[1]);
    controller.move(event);
    assert.equal(event.prevented, true);
    assert.equal(controller.activeTabValue, 'a');
    assert.equal(FakeElement.focused, triggers[0]);

    const other = keydown('x', triggers[0]);
    controller.move(other);
    assert.equal(other.prevented, false);
});

test('tabs: a vertical list uses the up and down arrows', () => {
    const { controller, triggers } = tabs('a');
    triggers[0].parentElement.setAttribute('aria-orientation', 'vertical');
    controller.connect();
    controller.move(keydown('ArrowDown', triggers[0]));
    assert.equal(controller.activeTabValue, 'b');
});
