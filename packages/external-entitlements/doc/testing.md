# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the Patreon, GitHub Sponsors and
Open Collective listings are read from `MockHttpClient`. It checks each status and paid period through the ledger, the
rereading that fails halfway, the mapping of each Patreon status and charge, of each Ko-fi payment type and of each
GitHub sponsorship action, each refusal of a platform document with its place, the signatures, tokens and events of
the webhooks, and the pages, answers and limits of the listings. In the monorepo, Infection holds the package
at 100 % of covered mutants.

The fuzz targets, in `tests/Fuzz`, read any bytes as a webhook body and verify that they are refused with
`InvalidPayload`, or read into a membership that the ledger applies twice with nothing to change the second time:
`patreon-member` and `github-sponsorship` also check that it grants nothing to a supporter who did not pay,
`kofi-payment` that nothing holds past the month paid.

## Testing code that uses the entitlements

Use `InMemoryEntitlementStore`, build memberships with `Membership::of()`, and pass every moment explicitly: no method
reads the clock. To test a webhook controller, sign the body with `hash_hmac('md5', $body, $webhookSecret)` for
Patreon, with `'sha256='.hash_hmac('sha256', $body, $webhookSecret)` for GitHub Sponsors, and put the verification
token in the Ko-fi document.
