# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. In the monorepo, Infection holds
the package at 100 % of covered mutants.

## The local Apple

`tests/Fixture/FakeApple` stands for Apple, offline:

- its discovery document is a fixture shaped as Apple publishes it, in `tests/Fixture`;
- its key set holds an RSA key made for the run, and `FakeApple::sign()` signs ID tokens and notifications with it, or
  with another key to test a forged signature; `signRaw()` signs a payload that is not JSON;
- its token endpoint answers with the ID token a test chose, and every request is kept, with its headers and body;
- `FakeApple::teamKey()` makes a team key on P-256, and `teamKeySigned()` checks a client secret's signature;
- the host name is pinned to a public address of the documentation range, so phil/safe-http resolves nothing and still
  applies its guard; the HTTP transport is Symfony's `MockHttpClient`.

`SignInHarness` builds `AppleSignIn` as the bundle's services do — Symfony's discovery, client and claim checks over the
local Apple, the client secret signed by `PemTeamKey` —, with a pool and a clock at a fixed time. `NotificationHarness`
builds the receiver over phil/identity-provider-bundle's stores in memory: an account linked to the Apple subject, with
two open sessions.

## The fuzz target

`tests/Fuzz/apple-claims.php` reads JSON nobody wrote as the claims of an Apple ID token, and the input itself as the
`user` field of Apple's answer. It accepts only `Refused`, or an identity whose subject is printable, whose address is
trusted only on Apple's authority, and whose name is valid UTF-8 without control or format characters, 200 characters
at most:

```sh
composer fuzz -- apple-claims
```

Its seeds are in `tests/Fuzz/corpus/apple-claims`.
