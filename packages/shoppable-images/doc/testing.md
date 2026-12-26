# Testing

## The package's tests

`tests/Unit` runs without a kernel, a database or a network: the image, its hotspots and positions at each bound, the
addresses a card and a cart form refuse, the HTML of both renderers, what the editor sends — well formed, to correct,
or not from the editor at all —, and the words in English and in French.

`tests/js` runs the modules that place the cards and read the positions under Node's test runner, without a DOM.
`tests/Fixtures/positions.json` holds the positions accepted and refused: PHPUnit and Node both read it, so the server
and the controller agree on each.

From the monorepo root, then from the package:

```sh
vendor/bin/phpunit packages/shoppable-images/tests
node --test tests/js/*.test.mjs     # from packages/shoppable-images
```

In the monorepo, Infection holds the package at 100 % of covered mutants.

## The browser suite

`tests/Browser/ShoppableImageBrowserTest.php` drives both controllers in Chrome with Panther, in an application
installed as [Installation](installation.md#the-stimulus-controllers) says and served under a Content-Security-Policy
without `unsafe-inline`. It checks the hotspots on the image, the cards beside them as the page scrolls and the window
shrinks, the keyboard, the cart form, a page written from right to left; the editor by mouse, by finger and by keyboard,
its reading order, its fifty hotspots, the rows to remove; both without JavaScript; and each page with axe-core. What a
screen reader says is not part of it.

It needs the chromedriver of the system, and Stimulus and axe-core, from `npm ci --ignore-scripts` in `tests/Browser`,
and is skipped without them. From the monorepo root, with the other browser suites:

```sh
composer test:browser
```
