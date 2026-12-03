# Playwright trial

The browser suites of `checkin-bundle` and `data-table-bundle`, written a second time with
[playwright-php/playwright-symfony](https://github.com/playwright-php/playwright-symfony), to compare them with the
Panther suites of `phpunit.browser.dist.xml`. The trial lives outside every gate: no root script runs it, the paths of
`phil-dev.php` leave it out, and its dependencies live in its own `composer.json`.

## What differs from the Panther suites

- No web server and no port: the requests of the page go through the kernel of the test, in the PHPUnit process. Two
  runs, or two ParaTest processes, never compete for a port.
- The scripts and the page the Panther router writes are answered by `page.route()` handlers, before the kernel.
- The network is cut by `BrowserContext::setOffline()`, where Panther calls Chrome's DevTools.
- Waiting uses `page.waitForFunction()`, with the same conditions as the Panther suites.

## Running it

From this directory, once:

```bash
composer install
vendor/bin/playwright-install
npm ci --ignore-scripts --prefix ../../packages/checkin-bundle/tests/Browser
npm ci --ignore-scripts --prefix ../../packages/data-table-bundle/tests/Browser
```

`playwright-install` without `--browsers` installs the Node server only: the suite drives the Chrome of the system
(`PLAYWRIGHT_CHANNEL=chrome` in `phpunit.dist.xml`), as Panther's chromedriver does. Then:

```bash
php ../../vendor/bin/phpunit -c phpunit.dist.xml
php ../../vendor/bin/paratest -c phpunit.dist.xml -p 5 --functional
```

`bootstrap.php` registers the autoloader of this directory before the monorepo's: Composer prepends each one, so the
monorepo's classes win and only Playwright's come from here.
