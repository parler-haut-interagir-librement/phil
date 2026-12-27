// Resolves the peer dependencies to the tests' stubs, the bundle installing no npm package of its own. Turbo itself is
// proved in the browser suite: its morphing needs a real document.
const stubs = { '@hotwired/stimulus': './stimulus.stub.mjs' };

export function resolve(specifier, context, next) {
    return stubs[specifier]
        ? { url: new URL(stubs[specifier], import.meta.url).href, shortCircuit: true }
        : next(specifier, context);
}
