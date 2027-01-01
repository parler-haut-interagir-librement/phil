import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import StickyHeaderController from '../../sticky-header/assets/controllers/sticky_header_controller.js';
import { hiddenAfter, SIZE } from '../../sticky-header/assets/controllers/sticky_header_core.js';
import ThemeSwitcherController, { apply } from '../../theme-switcher/assets/controllers/theme_switcher_controller.js';
import { scopedTheme, stored } from '../../theme-switcher/assets/controllers/theme_switcher_core.js';
import { browser, FakeElement, stimulate } from './fake.mjs';

let listeners;
let root;

/** The root of the page: its dataset and the properties written on its style. */
const page = (options = {}) => {
    listeners = browser(options);
    root = {
        dataset: {},
        properties: new Map(),
        style: {
            setProperty: (name, value) => root.properties.set(name, value),
            removeProperty: (name) => root.properties.delete(name),
        },
    };
    globalThis.document.documentElement = root;
    globalThis.document.activeElement = null;
    globalThis.window.scrollY = 0;
};

/** A storage of the browser, or one that refuses every call. */
const storage = (entries = {}, refused = false) => {
    const map = new Map(Object.entries(entries));
    const refuse = () => {
        throw new Error('SecurityError');
    };
    globalThis.localStorage = refused
        ? { getItem: refuse, setItem: refuse, removeItem: refuse }
        : {
              getItem: (key) => (map.has(key) ? map.get(key) : null),
              setItem: (key, value) => map.set(key, String(value)),
              removeItem: (key) => map.delete(key),
          };

    return map;
};

beforeEach(() => page());

const radio = (value) => Object.assign(new FakeElement(), { value, checked: value === 'system' });

const switcher = (key = 'theme', scope = '') => {
    const options = (scope ? ['light', 'dark'] : ['light', 'dark', 'system']).map(radio);
    const element = Object.assign(new FakeElement(), { hidden: true });
    const controller = stimulate(ThemeSwitcherController, {
        element,
        targets: { option: options },
        values: { key, scope },
    });

    return { controller, element, options };
};

const read = () => globalThis.localStorage;

const checked = (options) => options.filter((option) => option.checked).map((option) => option.value);

test('theme switcher: the stored scheme, else the system', () => {
    storage({ theme: 'dark', other: 'sepia' });
    assert.equal(stored(read, 'theme'), 'dark');
    assert.equal(stored(read, 'other'), 'system');
    assert.equal(stored(read, 'missing'), 'system');
    storage({}, true);
    assert.equal(stored(read, 'theme'), 'system');
});

test('theme switcher: a storage the browser refuses as soon as it is named', () => {
    Object.defineProperty(globalThis, 'localStorage', {
        configurable: true,
        get() {
            throw new Error('SecurityError');
        },
    });

    try {
        assert.equal(stored(read, 'theme'), 'system');
        const { controller, element, options } = switcher('unnamed');
        controller.connect();
        assert.equal(element.hidden, false);
        assert.deepEqual(checked(options), ['system']);
        controller.choose({ target: options[1] });
        assert.equal(root.dataset.theme, 'dark', 'the choice holds for the page');
    } finally {
        Object.defineProperty(globalThis, 'localStorage', { configurable: true, writable: true, value: undefined });
    }
});

test('theme switcher: writes the scheme on the root, or takes it away', () => {
    apply('light');
    assert.equal(root.dataset.theme, 'light');
    apply('dark');
    assert.equal(root.dataset.theme, 'dark');
    apply('system');
    assert.equal('theme' in root.dataset, false);
    root.dataset.theme = 'dark';
    apply('sepia');
    assert.equal('theme' in root.dataset, false);
});

test('theme switcher: shows itself with the stored choice checked', () => {
    storage({ look: 'light' });
    const { controller, element, options } = switcher('look');
    controller.connect();
    assert.equal(element.hidden, false);
    assert.deepEqual(checked(options), ['light']);
    assert.equal(root.dataset.theme, 'light');
    assert.equal(listeners.window.has('storage'), true);
    controller.disconnect();
    assert.equal(listeners.window.has('storage'), false);
});

test('theme switcher: a choice is stored, written on the root and announced', () => {
    const entries = storage();
    const { controller, options } = switcher();
    controller.connect();
    assert.deepEqual(checked(options), ['system']);
    controller.choose({ target: options[1] });
    assert.equal(entries.get('theme'), 'dark');
    assert.equal(root.dataset.theme, 'dark');
    assert.deepEqual(controller.dispatched, [['change', { detail: { theme: 'dark' } }]]);
    controller.choose({ target: options[2] });
    assert.equal(entries.has('theme'), false);
    assert.equal('theme' in root.dataset, false);
    assert.deepEqual(controller.dispatched[1], ['change', { detail: { theme: 'system' } }]);
    controller.choose({ target: { value: 'sepia' } });
    assert.deepEqual(controller.dispatched[2], ['change', { detail: { theme: 'system' } }]);
});

test('theme switcher: a refused storage keeps the choice for the page', () => {
    storage({}, true);
    const { controller, options } = switcher('refused');
    controller.connect();
    controller.choose({ target: options[0] });
    assert.equal(root.dataset.theme, 'light');
    controller.choose({ target: options[2] });
    assert.equal('theme' in root.dataset, false);
});

test('theme switcher: a choice the storage refused is found by the switcher that comes back in the page', () => {
    const full = () => {
        storage();
        globalThis.localStorage.setItem = () => {
            throw new Error('QuotaExceededError');
        };
    };

    for (const [key, refuse] of [
        ['blocked', () => storage({}, true)],
        ['full', full],
    ]) {
        refuse();
        const first = switcher(key);
        first.controller.connect();
        first.controller.choose({ target: first.options[1] });
        first.controller.disconnect();
        delete root.dataset.theme;
        const second = switcher(key);
        second.controller.connect();
        assert.deepEqual(checked(second.options), ['dark'], key);
        assert.equal(root.dataset.theme, 'dark', key);
        const other = switcher(`${key}-other`);
        other.controller.connect();
        assert.deepEqual(checked(other.options), ['system'], 'each key its own');
    }
});

test('theme switcher: the choice of the system, refused by the storage, is kept too', () => {
    storage({ stuck: 'dark' });
    globalThis.localStorage.removeItem = () => {
        throw new Error('SecurityError');
    };
    const first = switcher('stuck');
    first.controller.connect();
    first.controller.choose({ target: first.options[2] });
    const second = switcher('stuck');
    second.controller.connect();
    assert.deepEqual(checked(second.options), ['system']);
});

test('theme switcher: a choice kept gives way to one the storage takes, here or in another tab', () => {
    for (const [key, then] of [
        ['taken', (controller, options) => controller.choose({ target: options[0] })],
        ['tab', (controller, options, entries) => {
            entries.set('tab', 'light');
            listeners.window.get('storage')({ key: 'tab' });
        }],
    ]) {
        storage({}, true);
        const { controller, options } = switcher(key);
        controller.connect();
        controller.choose({ target: options[1] });
        const entries = storage();
        then(controller, options, entries);
        assert.deepEqual(entries.get(key), 'light');
        entries.delete(key);
        const second = switcher(key);
        second.controller.connect();
        assert.deepEqual(checked(second.options), ['system'], key);
    }
});

test('theme switcher: follows a choice made in another tab, for its own key alone', () => {
    const entries = storage();
    const { controller, options } = switcher();
    controller.connect();
    entries.set('theme', 'dark');
    listeners.window.get('storage')({ key: 'other' });
    assert.deepEqual(checked(options), ['system']);
    listeners.window.get('storage')({ key: 'theme' });
    assert.deepEqual(checked(options), ['dark']);
    assert.equal(root.dataset.theme, 'dark');
});

test('theme switcher: a storage emptied in another tab gives the system back', () => {
    const entries = storage({ theme: 'dark' });
    const { controller, options } = switcher();
    controller.connect();
    assert.deepEqual(checked(options), ['dark']);
    entries.clear();
    listeners.window.get('storage')({ key: null });
    assert.deepEqual(checked(options), ['system']);
    assert.equal('theme' in root.dataset, false);
});

/** A page with one part of its own, and a storage that refuses every call. */
const scene = (theme) => {
    storage({}, true);
    const element = new FakeElement({ dataset: theme ? { theme } : {} });
    globalThis.document.getElementById = (id) => (id === 'scene' ? element : null);

    return element;
};

test('theme switcher, scoped: the scheme of its part, else the one checked, else light', () => {
    assert.equal(scopedTheme('dark', 'light'), 'dark');
    assert.equal(scopedTheme(undefined, 'dark'), 'dark');
    assert.equal(scopedTheme('sepia', undefined), 'light');
});

test('theme switcher, scoped: writes on its part alone, stores nothing and names the part', () => {
    const part = scene('dark');
    root.dataset.theme = 'light';
    const { controller, element, options } = switcher('theme', 'scene');
    controller.connect();
    assert.equal(element.hidden, false);
    assert.deepEqual(checked(options), ['dark']);
    assert.equal(listeners.window.has('storage'), false);
    controller.choose({ target: options[0] });
    assert.equal(part.dataset.theme, 'light');
    assert.equal(root.dataset.theme, 'light');
    assert.deepEqual(controller.dispatched, [['change', { detail: { theme: 'light', scope: 'scene' } }]]);
    controller.disconnect();
    controller.connect();
    assert.equal(part.dataset.theme, 'light', 'the choice of the part outlives the group');
});

test('theme switcher, scoped: a part without a scheme takes the one checked', () => {
    const part = scene();
    const { controller, options } = switcher('theme', 'scene');
    options[1].checked = true;
    controller.connect();
    assert.equal(part.dataset.theme, 'dark');
});

test('theme switcher, scoped: hidden, and without effect, while its part is missing', () => {
    scene();
    const { controller, element, options } = switcher('theme', 'elsewhere');
    controller.connect();
    assert.equal(element.hidden, true);
    controller.choose({ target: options[1] });
    assert.equal('theme' in root.dataset, false);
    assert.deepEqual(controller.dispatched, []);
});

test('sticky header: hidden after a scroll down past it, shown after a scroll up or near the top', () => {
    const at = (y, last, hidden = false) => hiddenAfter({ y, last, height: 60, threshold: 8, hidden });
    assert.equal(at(200, 100), true);
    assert.equal(at(109, 100), true);
    assert.equal(at(108, 100), false);
    assert.equal(at(108, 100, true), true);
    assert.equal(at(100, 200, true), false);
    assert.equal(at(191, 200, true), false);
    assert.equal(at(192, 200, true), true);
    assert.equal(at(60, 0), false);
    assert.equal(at(61, 0), true);
    assert.equal(at(40, 300, true), false);
});

const header = ({ hideOnScroll = true, threshold = 8, height = 60, reduced = false } = {}) => {
    page({ reduced });
    const links = [new FakeElement()];
    const element = Object.assign(new FakeElement({ children: links }), { offsetHeight: height, inert: false });
    const controller = stimulate(StickyHeaderController, { element, values: { hideOnScroll, threshold } });

    return { controller, element, links };
};

test('sticky header: keeps the scroll padding of the page at its height', () => {
    const { controller, element } = header({ hideOnScroll: false, height: 72 });
    controller.connect();
    assert.equal(root.properties.get(SIZE), '72px');
    assert.equal(listeners.window.has('scroll'), false);
    element.offsetHeight = 90;
    controller.measure();
    assert.equal(root.properties.get(SIZE), '90px');
    controller.disconnect();
    assert.equal(root.properties.has(SIZE), false);
});

test('sticky header: follows its height while it changes', () => {
    const observed = [];
    globalThis.ResizeObserver = class {
        constructor(callback) {
            this.callback = callback;
            observed.push(this);
        }

        observe(target) {
            this.target = target;
        }

        disconnect() {
            this.disconnected = true;
        }
    };
    const { controller, element } = header({ hideOnScroll: false });
    controller.connect();
    assert.equal(observed[0].target, element);
    element.offsetHeight = 120;
    observed[0].callback();
    assert.equal(root.properties.get(SIZE), '120px');
    controller.disconnect();
    assert.equal(observed[0].disconnected, true);
    delete globalThis.ResizeObserver;
});

test('sticky header: grown over the element that has the focus, it scrolls the page to show it', () => {
    const { controller, element, links } = header({ hideOnScroll: false, height: 60 });
    const grow = (from, to) => {
        element.offsetHeight = from;
        controller.measure();
        element.offsetHeight = to;
        element.rect = { top: 0, left: 0, right: 100, bottom: to };
        controller.measure();
    };
    const field = (top, bottom) => {
        const focused = new FakeElement({ rect: { top, left: 0, right: 100, bottom } });
        focused.scrolls = [];
        focused.scrollIntoView = (options) => focused.scrolls.push(options);
        document.activeElement = focused;

        return focused;
    };

    let focused = field(10, 50);
    element.rect = { top: 0, left: 0, right: 100, bottom: 60 };
    controller.connect();
    assert.deepEqual(focused.scrolls, [], 'the first measure moves nothing');

    focused = field(70, 110);
    grow(60, 120);
    assert.deepEqual(focused.scrolls, [{ block: 'nearest', behavior: 'instant' }]);
    controller.measure();
    assert.equal(focused.scrolls.length, 1, 'the same height moves nothing');

    focused = field(80, 120);
    grow(60, 120);
    assert.equal(focused.scrolls.length, 1, 'covered to its last pixel');

    for (const [top, bottom] of [[70, 121], [130, 150], [-40, 0]]) {
        focused = field(top, bottom);
        grow(60, 120);
        assert.deepEqual(focused.scrolls, [], `${top} to ${bottom}`);
    }

    focused = field(10, 50);
    grow(120, 60);
    assert.deepEqual(focused.scrolls, [], 'shrunk');

    links[0].rect = { top: 70, left: 0, right: 100, bottom: 110 };
    links[0].scrollIntoView = () => assert.fail('an element of the header stays');
    document.activeElement = links[0];
    grow(60, 120);
    document.activeElement = null;
    grow(60, 120);

    controller.disconnect();
    focused = field(10, 50);
    element.offsetHeight = 200;
    controller.connect();
    assert.deepEqual(focused.scrolls, [], 'measured anew once back in the page');
    controller.disconnect();
});

test('sticky header: hidden, it is inert so that its links cannot be reached', () => {
    const { controller, element } = header();
    controller.connect();
    assert.equal(listeners.window.has('scroll'), true);
    window.scrollY = 300;
    listeners.window.get('scroll')();
    assert.equal(element.inert, true);
    assert.equal(element.hasAttribute('data-hidden'), true);
    controller.update(200);
    assert.equal(element.inert, false);
    assert.equal(element.hasAttribute('data-hidden'), false);
    controller.update(400);
    assert.equal(element.inert, true);
    controller.disconnect();
    assert.equal(element.inert, false);
    assert.equal(element.hasAttribute('data-hidden'), false);
    assert.equal(listeners.window.has('scroll'), false);
});

test('sticky header: never hides while it holds the focus', () => {
    const { controller, element, links } = header();
    controller.connect();
    document.activeElement = links[0];
    controller.update(500);
    assert.equal(element.inert, false);
    document.activeElement = null;
    controller.update(1000);
    assert.equal(element.inert, true);
});

test('sticky header: never hides where motion is reduced', () => {
    const { controller, element } = header({ reduced: true });
    controller.connect();
    controller.update(500);
    controller.update(1000);
    assert.equal(element.inert, false);
    assert.equal(element.hasAttribute('data-hidden'), false);
});

test('sticky header: never hides under data-motion="reduce"', () => {
    const { controller, element } = header();
    element.closest = (selector) => (selector === '[data-motion="reduce"]' ? element : null);
    controller.connect();
    controller.update(500);
    assert.equal(element.inert, false);
});

test('sticky header: a negative threshold counts as none', () => {
    const { controller, element } = header({ threshold: -50 });
    controller.connect();
    controller.update(61);
    assert.equal(element.inert, true);
    controller.update(60.5);
    assert.equal(element.inert, false);
});
