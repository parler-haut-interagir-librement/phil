# Testing

## How the library is tested

| Suite | Directory | Needs | What it covers |
|---|---|---|---|
| Unit | `tests/Unit` | nothing | `Identifier` (generation, parsing, the refusal of a UUID of another version, equality by class and value), `InvalidValue`, and the two PHPStan rules on fixtures, each error at its line |

From the root of the monorepo: `vendor/bin/phpunit packages/ddd/tests`. Infection holds the code at 100 % of covered
mutants.

## Benchmarks

The benchmarks in `tests/Benchmark` measure what an `Identifier` costs: its generation, its parsing, a refusal, the
comparison. From the root of the monorepo:

```bash
composer bench -- packages/ddd/tests/Benchmark
```

## Testing a project's own types

An identifier, a value object or a domain error needs no container: build it and assert on it. Compare identifiers
with `equals()`, which compares their class and their UUID. A test of an integration event lets PHPStan run on it: the
rules of `extension.neon` refuse its shape before any test does.
