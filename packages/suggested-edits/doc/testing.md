# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network, on the in-memory store. In the
monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `merge`, in `tests/Fuzz`, reads any three texts with each tokenizer and checks that a change that applies
points at the very text it removes, that every change applies on the base and gives the proposed text, and that a merge
stays UTF-8.

The benchmark `SuggestedEditsBench` measures the review of a suggestion of 50 changes on about 60 KiB, against the
unchanged content and against a content changed at 50 other places, merged, and the queue among 2 000 suggestions.

## Testing code that suggests

Build the service on `InMemorySuggestionStore`, a policy of the test and Symfony's `MockClock`:

```php
$edits = new SuggestedEdits(new InMemorySuggestionStore(), $policy, new MockClock('2026-12-04 10:00:00'));
$suggestion = $edits->submit('alice', Target::of('answer:1'), 'a b', 'a c', 'Why');

self::assertSame('a c', $edits->accept($suggestion->id, 'rita', 'a b')->text);
```
