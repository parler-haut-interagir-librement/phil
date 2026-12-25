# Testing

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The tests need no server. They cover each rule of the credits and its limits, the words of both languages, the four forms
and the stored form with the place of each error. The codes of `Relator` are compared with the list the Library of
Congress publishes.

Two checks are optional:

- set `EPUBCHECK` to the EPUBCheck executable to validate a book that carries the credits;
- the fuzz target `credits-json` reads any text as stored credits: it is refused with `InvalidCredits`, or written, read
  again the same and published.

In your own tests, build credits with `Credits::of()`: nothing needs a double.
