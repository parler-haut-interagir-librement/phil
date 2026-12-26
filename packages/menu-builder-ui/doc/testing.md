# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests/Unit tests/Integration tests/Functional
node --import ./tests/js/register.mjs --test 'tests/js/**/*.test.mjs'
```

The unit suite, under `tests/Unit`, runs without a kernel, a server or a network; its repository is on SQLite, in memory.
`tests/Integration` saves menus on the servers named by `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL`, two people
at once among them, and is skipped without them. It also compares, with Node.js, each move of the script with the same
move on the server. `tests/Functional` edits menus in an application installed as [Installation](installation.md) says.

`tests/Browser` drives the editor in a headless Chrome, with symfony/panther, under a strict Content Security Policy:
without a script, with the buttons, the arrow keys, a mouse and a finger, from right to left, and axe-core on each page.
From the monorepo:

```sh
vendor/bin/phpunit --configuration=phpunit.browser.dist.xml packages/menu-builder-ui/tests/Browser
```

It is skipped without a chromedriver for the installed Chrome, and in part without the packages of the browser suite of
`phil/ux-kit-bundle` (`npm ci` in its `tests/Browser`).

A fuzz target, `outline-json`, run by `phil-dev fuzz`, reads any bytes as a stored menu: it is read, or refused with the
exception of the package, nothing else.

## Testing your destinations

In an application, test your `DestinationProvider` first: `find()` must give back each destination `offer()` gave, with
the same identifier, and none for a page that is no longer published.
