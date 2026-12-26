# Testing

The tests of the package are not written yet. They will run without a kernel, a database or a network:

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

To test your own code, parse a text written by hand and give the parser a fixed instant, so that `today` is always the
same day. A `Query` can also be built from clauses, without a parser.
