import assert from 'node:assert/strict';
import { test } from 'node:test';
import NearbyController from '../../assets/src/nearby_controller.js';

const SORT = 'phil--geo-bundle--distance-sort';

const connected = (sort) => {
    const controller = new NearbyController();
    const attributes = {};
    controller.element = {
        attributes,
        setAttribute(name, value) {
            attributes[name] = value;
        },
    };
    controller.application = {
        getControllerForElementAndIdentifier: (element, identifier) =>
            element === controller.element && identifier === SORT ? sort : null,
    };
    controller.aroundTarget = { hidden: true };
    controller.radiusTarget = { value: '25' };
    controller.statusTarget = { textContent: '' };
    controller.foundValue = 'Within %radius% km: %count%';
    controller.searchingValue = 'Searching';
    controller.deniedValue = 'Denied';
    controller.connect();

    return controller;
};

const sorter = () => {
    const calls = [];

    return {
        calls,
        locate() {
            calls.push('locate');
        },
        sortFrom(origin) {
            calls.push(origin);
        },
    };
};

test('the button shows once the script runs, and asks nothing by itself', () => {
    const sort = sorter();
    const controller = connected(sort);

    assert.equal(controller.aroundTarget.hidden, false);
    controller.measure();
    assert.deepEqual(sort.calls, []);
    assert.deepEqual(controller.element.attributes, {});
});

test('the position is asked with the distance chosen, and what is found is said', () => {
    const sort = sorter();
    const controller = connected(sort);

    controller.locate();
    assert.deepEqual(sort.calls, ['locate']);
    assert.equal(controller.element.attributes[`data-${SORT}-radius-value`], '25000');
    assert.equal(controller.statusTarget.textContent, 'Searching');

    const origin = { latitude: 45.5, longitude: -73.5 };
    controller.sorted({ detail: { origin, shown: 3 } });
    assert.equal(controller.statusTarget.textContent, 'Within 25 km: 3');

    controller.radiusTarget.value = '100';
    controller.measure();
    assert.deepEqual(sort.calls, ['locate', origin]);
    assert.equal(controller.element.attributes[`data-${SORT}-radius-value`], '100000');
});

test('a browser that gives no position, or a page without the other controller, is said', () => {
    const refused = connected(sorter());
    refused.locate();
    refused.denied();
    assert.equal(refused.statusTarget.textContent, 'Denied');

    const alone = connected(null);
    alone.locate();
    assert.equal(alone.statusTarget.textContent, 'Denied');
});
