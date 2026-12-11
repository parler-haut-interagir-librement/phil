# Testing

## The bundle's tests

The tests are PHPUnit tests, run from the root of the monorepo with `composer test`:

- `tests/Unit`, without a kernel: the repositories and the application services on SQLite in memory
  (`tests/Fixtures/Stage`), the voter, the privacy contracts, the command and the configuration;
- `tests/Functional`, in the application of `tests/Functional/App/TestKernel`: FrameworkBundle with sessions and CSRF
  protection, DoctrineBundle with the ORM on a SQLite file, SecurityBundle with people in memory, Twig, a clock the tests
  move, and the bundle under `/assessment`. The pages are posted as a browser without JavaScript posts them.

`tests/Fixtures/Documents` is a document of the exchange format with a question of each type, a deferred assessment with
a time limit, an interactive one and a certainty-based one. In the monorepo, Infection holds the package at 100 % of
covered mutants.

## The JavaScript tests

The arithmetic of the timer — the time written `m:ss`, the time left from the server's figure, the moments it is said
aloud — is tested under Node's test runner:

```sh
node --test tests/js
```

## The screens at 375 pixels

`tests/Browser/AssessmentBrowserTest`, run with `composer test:browser`, opens the assessment, the attempt, the result,
the bank and the markers' pages in a headless Chrome 375 pixels wide, through Symfony Panther, with the stylesheet of
the PHIL UX kit. Each page must fit without a horizontal scroll, and axe-core must find nothing on it when the kit's
browser suite installed it (`npm ci` in the kit's `tests/Browser`). The server runs the functional kernel in its
environment `browser`, in debug so that a changed template is never served from a stale cache, with PHP's own sessions
and HTTP Basic. The test is skipped, with the reason, when no Chrome session starts, such as when the installed
chromedriver is older than the browser.
