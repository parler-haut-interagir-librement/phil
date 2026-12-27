# Testing

The code is written, and its tests are still to be written: the package is not released before them.

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, will run without a kernel, a database or a network.

In an application, test your `DocumentProvider` first: `find()` must give back each content `references()` names, with the
same reference, and `null` for the reference of another provider.
