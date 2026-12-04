# Testing

## The bundle's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the configuration, the `Barcodes`
service, the Twig extension with the bundle's template, and each constraint with Symfony's
`ConstraintValidatorTestCase`. The functional suite, under `tests/Functional`, boots a small application —
FrameworkBundle with the validator and the translator in French, and Twig — that draws codes and the scanner field and
validates an article with every constraint, in French. In the monorepo, Infection holds the package at 100 % of
covered mutants.

## The Stimulus controller

The controller and what it does with a code are tested under Node's test runner, Stimulus resolved to a stub:

```sh
node --import ./tests/js/register.mjs --test 'tests/js/**/*.test.mjs'
```

The tests give the controller a page whose window may offer the Barcode Detection API and a camera, a detector that
answers what the test says, and timers the test runs one by one.

## The browser suite

`tests/Browser` opens the codes and the scanner field in a headless Chrome 375 pixels wide, with symfony/panther and
the chromedriver of the system, from the root of the monorepo:

```sh
vendor/bin/phpunit --configuration=phpunit.browser.dist.xml packages/barcode-bundle/tests/Browser
```

The page must fit without a horizontal scroll, and axe-core must find nothing on it when the kit's browser suite has
installed it (`npm ci` in its `tests/Browser`). A code typed as the application's scanner types it, prefix and stand-in
for the group separator included, is read by the bundle's own controller, on the Stimulus of that same suite: outside
the monorepo, that step is skipped. Without a chromedriver that drives the installed Chrome, the suite is skipped, with
the reason.
