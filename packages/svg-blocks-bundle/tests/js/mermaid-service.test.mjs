import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { CHROMIUM_ARGS, createLimiter, drawAlone, isJson, mermaidConfig, readBody, reason, svgId, withTimeout } from '../../docker/mermaid/lib.mjs';

test('configures Mermaid strictly, with keys a directive cannot change', () => {
    const config = mermaidConfig(20000);

    assert.equal(config.securityLevel, 'strict');
    assert.equal(config.htmlLabels, false);
    assert.deepEqual(config.flowchart, { htmlLabels: false });
    assert.deepEqual(config.class, { htmlLabels: false });
    assert.equal(config.maxTextSize, 20000);
    assert.equal(config.maxEdges, 500);
    assert.equal(config.startOnLoad, false);

    for (const key of ['secure', 'securityLevel', 'htmlLabels', 'flowchart', 'class', 'themeCSS', 'maxTextSize', 'maxEdges', 'dompurifyConfig', 'startOnLoad']) {
        assert.ok(config.secure.includes(key), key);
    }
});

test('closes every way out of Chromium', () => {
    for (const argument of ['--no-sandbox', '--proxy-server=127.0.0.1:9', '--host-resolver-rules=MAP * ~NOTFOUND', '--disable-extensions', '--disable-background-networking', '--js-flags=--jitless']) {
        assert.ok(CHROMIUM_ARGS.includes(argument), argument);
    }
});

test('runs at most so many tasks at once and lets so many wait', async () => {
    const limiter = createLimiter(1, 1);
    let release;
    const first = limiter.run(() => new Promise((resolve) => {
        release = resolve;
    }));
    assert.equal(limiter.running, 1);

    const second = limiter.run(async () => 'second');
    assert.equal(limiter.waiting, 1);
    await assert.rejects(limiter.run(async () => 'third'), /busy/);

    release('first');
    assert.equal(await first, 'first');
    assert.equal(await second, 'second');
    assert.equal(limiter.running, 0);
    assert.equal(limiter.waiting, 0);
});

test('frees its place when a task fails', async () => {
    const limiter = createLimiter(1, 0);

    await assert.rejects(limiter.run(async () => {
        throw new Error('failed');
    }), /failed/);
    assert.equal(await limiter.run(async () => 'next'), 'next');
});

test('gives up after its deadline', async () => {
    await assert.rejects(withTimeout(new Promise(() => {}), 5), /timeout/);
    assert.equal(await withTimeout(Promise.resolve('on time'), 1000), 'on time');
});

/** A browser whose contexts record whether they were closed. */
function fakeBrowser() {
    const contexts = [];

    return {
        contexts,
        async createBrowserContext() {
            const context = { closed: false, close: async () => {
                context.closed = true;
            } };
            contexts.push(context);

            return context;
        },
    };
}

test('draws each diagram in a context of its own, closed once drawn', async () => {
    const browser = fakeBrowser();

    assert.equal(await drawAlone(Promise.resolve(browser), async (context) => (context === browser.contexts[0] ? 'svg' : 'other'), 1000), 'svg');
    assert.equal(browser.contexts.length, 1);
    assert.equal(browser.contexts[0].closed, true);
    await assert.rejects(drawAlone(browser, async () => {
        throw new Error('parse error');
    }, 1000), /parse error/);
    assert.equal(browser.contexts[1].closed, true);
});

test('closes only the context of a diagram past its deadline', async () => {
    const browser = fakeBrowser();
    let finish;
    const second = drawAlone(browser, () => new Promise((resolve) => {
        finish = resolve;
    }), 1000);
    const first = drawAlone(browser, () => new Promise(() => {}), 5);

    await assert.rejects(first, /timeout/);
    assert.equal(browser.contexts[1].closed, true, 'the context past its deadline is closed');
    assert.equal(browser.contexts[0].closed, false, 'the other diagram keeps its context');

    finish('second');
    assert.equal(await second, 'second');
    assert.equal(browser.contexts[0].closed, true);
});

test('closes a context opened after the deadline, without drawing in it', async () => {
    let open;
    const context = { closed: false, close: async () => {
        context.closed = true;
    } };
    const browser = { createBrowserContext: () => new Promise((resolve) => {
        open = () => resolve(context);
    }) };
    let drawn = false;
    const late = drawAlone(browser, async () => {
        drawn = true;
    }, 5);

    await assert.rejects(late, /timeout/);
    await new Promise((resolve) => setImmediate(resolve));
    open();
    await new Promise((resolve) => setTimeout(resolve, 10));
    assert.equal(context.closed, true);
    assert.equal(drawn, false);
});

test('reads a body within its limit', async () => {
    const request = new EventEmitter();
    request.destroy = () => {
        request.destroyed = true;
    };
    const body = readBody(request, 5);
    request.emit('data', Buffer.from('ab'));
    request.emit('data', Buffer.from('cd'));
    request.emit('end');
    assert.equal(await body, 'abcd');

    const large = new EventEmitter();
    large.destroy = () => {
        large.destroyed = true;
    };
    const refused = readBody(large, 3);
    large.emit('data', Buffer.from('abcd'));
    await assert.rejects(refused, /too large/);
    assert.equal(large.destroyed, true);

    const broken = new EventEmitter();
    const failed = readBody(broken, 3);
    broken.emit('error', new Error('reset'));
    await assert.rejects(failed, /reset/);
});

test('names each diagram after its code', () => {
    assert.match(svgId('graph TD'), /^mermaid-[0-9a-f]{16}$/);
    assert.equal(svgId('graph TD'), svgId('graph TD'));
    assert.notEqual(svgId('graph TD'), svgId('graph LR'));
});

test('gives the reason without the files of the service', () => {
    assert.equal(reason(new Error('Parse error on line 1\n    at parse (/srv/mermaid/node_modules/x.js:1:1)\nExpecting X (file:///srv/a.js)')), 'Parse error on line 1');
    // The frames of Mermaid's code, served to the page by mermaid-cli.
    assert.equal(reason(new Error('No diagram type\ndetectType (https://mermaid-cli-intercept.invalid/srv/mermaid/x.mjs:5760:9)')), 'No diagram type');
    assert.equal(reason('plain'), 'plain');
    assert.equal(reason(new Error('x'.repeat(600))).length, 500);
});

test('accepts JSON alone', () => {
    assert.equal(isJson('application/json'), true);
    assert.equal(isJson('Application/JSON; charset=utf-8'), true);
    assert.equal(isJson('application/jsonp'), false);
    assert.equal(isJson('text/plain'), false);
    assert.equal(isJson(undefined), false);
});

const image = (file) => readFileSync(new URL(`../../docker/mermaid/${file}`, import.meta.url), 'utf8');

/** Whether a version is the floor or later, compared number by number: 11.9 comes before 11.16. */
function atLeast(version, floor) {
    const [left, right] = [version, floor].map((text) => text.split('.').map(Number));
    const difference = left.map((number, i) => number - right[i]).find((number) => number !== 0);

    return difference === undefined || difference > 0;
}

test('compares versions by their numbers', () => {
    assert.ok(atLeast('11.16.1', '11.16.1'));
    assert.ok(atLeast('12.0.0', '11.16.1'));
    assert.ok(!atLeast('11.9.9', '11.16.1'));
});

test('locks every copy of Mermaid past its security fixes, and the Puppeteer asked for', () => {
    const { packages } = JSON.parse(image('package-lock.json'));
    const { dependencies } = JSON.parse(image('package.json'));
    const versions = (name) => Object.entries(packages).filter(([path]) => path.endsWith(`node_modules/${name}`)).map(([, { version }]) => version);
    const mermaid = versions('mermaid');

    assert.ok(mermaid.length > 0);
    assert.deepEqual(mermaid.filter((version) => !atLeast(version, '11.16.1')), []);
    assert.ok(atLeast(dependencies.mermaid.replace('^', ''), '11.16.1'));
    assert.deepEqual(versions('puppeteer'), [dependencies.puppeteer]);
});

test('locks every copy of KaTeX past its security fix, which Mermaid 11 does not ask for itself', () => {
    const { packages } = JSON.parse(image('package-lock.json'));
    const { overrides } = JSON.parse(image('package.json'));
    const katex = Object.entries(packages).filter(([path]) => path.endsWith('node_modules/katex')).map(([, { version }]) => version);

    assert.ok(katex.length > 0);
    assert.deepEqual(katex.filter((version) => !atLeast(version, '0.18.2')), []);
    assert.ok(atLeast(overrides.katex.replace('^', ''), '0.18.2'));
});

test('builds from the lock file, on a Node.js release with its security fixes', () => {
    const dockerfile = image('Dockerfile');
    const node = /^FROM node:([\d.]+)-/m.exec(dockerfile)?.[1] ?? '0.0.0';

    assert.ok(atLeast(node, '24.24.0'), node);
    assert.match(dockerfile, /^COPY package\.json package-lock\.json /m);
    assert.match(dockerfile, /^RUN npm ci .*--ignore-scripts/m);
});
