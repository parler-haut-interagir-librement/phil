// Resolves the peer dependency to the tests' stub, the package installing no npm package of its own.
const stubs = { '@hotwired/stimulus': './stimulus.stub.mjs' };

export function resolve(specifier, context, next) {
    return stubs[specifier]
        ? { url: new URL(stubs[specifier], import.meta.url).href, shortCircuit: true }
        : next(specifier, context);
}
