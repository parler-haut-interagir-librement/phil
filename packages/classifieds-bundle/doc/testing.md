# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the rules of the ads, of the
photos and of the responses on the real repositories with SQLite in memory, the search, the expiry and the purge, the
photo library, the calendar, the access and erasure requests, every option of the configuration, and the recipe.

The functional suite, under `tests/Functional`, boots a small application with the real photo library: the pages of an ad
and of a list, in English and in French, the text of a member escaped, a photo served upright without its metadata, and
the number of queries of a list.

The integration suite, under `tests/Integration`, runs the storage on MySQL 8.4 and PostgreSQL 17, with several processes
that take the last place, close an ad during a response, or edit it while a moderator approves it. It reads its servers
from `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, and is skipped without them.

The browser suite, under `tests/Browser`, goes from the list to an ad with the keyboard in a Chrome 320 pixels wide, with
axe-core. It needs a chromedriver of the version of Chrome, and is skipped without one.

## Testing an application

Give the application the clock of `symfony/clock` in its tests, and move it past a delay, here the 24 hours during which
an author edits an ad:

```php
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

self::mockTime('+25 hours');
```

Alias `PhotoStore` to a store in memory to test a page without an image library. The rest is read through the services:
a test that submits an ad finds it with `AdBoard::show()`.
