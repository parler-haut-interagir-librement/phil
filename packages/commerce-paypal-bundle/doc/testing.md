# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

## The local PayPal

`tests/Fixture/FakePayPal` stands for PayPal, offline:

- it answers an access token to every request of one, the requests a test queues by method and path — orders,
  captures, authorizations, refunds and errors written by hand as PayPal's API reference shows them —, and `404` for
  any other;
- it keeps every request, with its headers and its body, so that a test checks the amount, the `PayPal-Request-Id`,
  and the event sent inside a verification;
- `FakePayPal::event()` writes an event as PayPal's webhook posts it, and `FakePayPal::headers()` its transmission
  headers;
- PayPal's hosts are pinned to addresses of the documentation range, so phil/safe-http resolves nothing and still
  applies its guard; the HTTP transport is Symfony's `MockHttpClient`.

## The fuzz target

`tests/Fuzz/commerce-paypal-notifications.php` reads a body nobody wrote as an event PayPal verified, and interprets it:
each gives a reading within its bounds or `InvalidNotification`, never another exception:

```sh
composer fuzz -- commerce-paypal-notifications
```

Its seeds are in `tests/Fuzz/corpus/commerce-paypal-notifications`. The verification itself is PayPal's, over the
network, which the fuzzer does not call.

## Against PayPal's sandbox

`tests/Integration/PayPalSandboxTest.php` creates an order for 12.34 CAD in PayPal's sandbox, to capture at once, and
another to authorize, and reads them back waiting for their buyer, whom no test can be; then it asks PayPal to verify
a webhook it never sent, which PayPal refuses. It runs only with the credentials of a sandbox REST app, and is skipped
otherwise:

```sh
PHIL_TEST_PAYPAL_CLIENT_ID=… PHIL_TEST_PAYPAL_CLIENT_SECRET=… vendor/bin/phpunit --no-configuration tests/Integration
```

It always calls the sandbox: the live service is never reached.
