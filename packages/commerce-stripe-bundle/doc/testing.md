# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

## The local Stripe

`tests/Fixture/FakeStripe` stands for Stripe, offline:

- it answers the requests a test queues by method and path — the objects of `tests/Fixture/stripe`, written by hand as
  Stripe's API reference shows a PaymentIntent, a Checkout Session, a refund, a dispute, a reader, a list and the
  errors —, and `404` for any other;
- it keeps every request, with its headers and its form-encoded body decoded, so that a test checks the amount, the
  metadata and the `Idempotency-Key` sent;
- `FakeStripe::event()` writes an event as Stripe's webhook sends it, and `FakeStripe::sign()` signs it at a time with
  a secret, to test a valid, expired, forged or rolled signature;
- `api.stripe.com` is pinned to an address of the documentation range, so phil/safe-http resolves nothing and still
  applies its guard; the HTTP transport is Symfony's `MockHttpClient`.

## The fuzz target

`tests/Fuzz/commerce-stripe-notifications.php` reads a `Stripe-Signature` header and a body nobody wrote: the signature
never verifies without the secret, and the body, read as a verified event, gives a reading within its bounds or
`InvalidNotification`, never another exception:

```sh
composer fuzz -- commerce-stripe-notifications
```

Its seeds are in `tests/Fuzz/corpus/commerce-stripe-notifications`.

## Against Stripe's test mode

`tests/Integration/StripeTestModeTest.php` creates a PaymentIntent in Stripe's test mode, reads it back and cancels it;
then it authorizes another for 12.34 CAD with `pm_card_visa`, Stripe's test card, captures 10.00 CAD of it, and checks
that Stripe received 10.00 and holds nothing more; last, it saves `pm_card_visa` for a new customer by a SetupIntent,
charges it off session and checks that the PaymentIntent succeeded. It runs only with a test key, and is skipped otherwise:

```sh
PHIL_TEST_STRIPE_SECRET_KEY=sk_test_… vendor/bin/phpunit --no-configuration tests/Integration
```

A live key is never used: the test is skipped for any key that does not start with `sk_test_`.
