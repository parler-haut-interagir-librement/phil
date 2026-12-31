# PHIL Identity Provider Apple Bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/identity-provider-apple-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/identity-provider-apple-bundle)

**Let people sign in with Apple, private relay included, and link it to their account safely; their sessions end when
they revoke access or delete their Apple ID.**

phil/identity-provider-apple-bundle is Sign in with Apple as a federated provider of phil/identity-provider-bundle. It
plugs into the bundle's module `external`: `/login/with/apple` sends the person to Apple, Apple posts them back to the
bundle's callback, and this package reads the answer; the bundle then signs in, links or creates the account by its
own rules.

The OpenID Connect protocol is Symfony Security's: its discovery of Apple's endpoints, its client for the token
endpoint and its check of the ID token's claims. The package adds what Apple does differently:

- a **client secret the team signs**: Apple has no static secret; the package signs a JWT ES256 with the team's key at
  each request, valid five minutes. The key comes from Symfony secrets — a key pasted into the configuration is refused
  when the container compiles — or from a service of your own that signs in a KMS or an HSM;
- an **answer by `POST`** (`form_post`) from Apple's site, which a session cookie `SameSite=Lax` does not come with:
  the attempt is kept in a cache pool under the SHA-256 of its state, bound to the browser by a cookie of its own,
  `__Host-phil_idp_apple`, and taken once;
- **Apple's keys** read from `https://appleid.apple.com/auth/keys`, kept an hour, read again at most once a minute for
  a key Apple rotated in, and served up to a day while Apple cannot be read, with a warning in the log;
- **safe linking**: the address comes from the signed ID token only, and is handed to the bundle as verified only when
  Apple is its authority — a private relay address, or an `icloud.com`, `me.com` or `mac.com` one —, so the bundle
  never links an Apple ID to an existing account on any other address; the name, which Apple gives on the first sign-in
  only, is read once the token is checked, bounded and cleaned;
- a **receiver of Apple's server-to-server notifications**: `consent-revoked` closes the sessions of the linked
  account, `account-deleted` closes them and unlinks the Apple ID, `email-disabled` and `email-enabled` are dispatched
  for the application's mail.

Every request to Apple goes through phil/safe-http: addresses checked, private networks refused, no redirect, time and
size bounded.

## Status

| Part | State |
|---|---|
| `AppleProvider` and `AppleSignIn`: authorization code flow, `form_post`, state and nonce, attempt bound to the browser | Implemented and tested |
| `ClientSecret`, `PemTeamKey` and `TeamKeyInterface`: the client secret signed ES256 at each request | Implemented and tested |
| `AppleKeys` and `AppleTokenVerifier`: Apple's keys cached, rotated and served through an outage; `RS256` only | Implemented and tested |
| `AppleClaims`: subject, address trusted on Apple's authority, name of the first sign-in | Implemented, tested and fuzzed |
| `NotificationReceiver` and its endpoint: signed notifications, replay guard under a lock, sessions closed, Apple IDs unlinked | Implemented and tested |
| Configuration and Flex recipe | Implemented and tested |
| Revoking Apple's tokens (`/auth/revoke`) and the team transfer (`transfer_sub`) | Left out by design: no token is kept, and `transfer_sub` is never linked on; see [Notifications](doc/notifications.md#what-is-not-done) |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the Services ID and the key at Apple, the bundle, the routes and the firewall. |
| [Configuration](doc/configuration.md) | Every option, with its default. |
| [Linking accounts](doc/linking.md) | Sign-in, the cookie of the answer, linking, which address is trusted, the name. |
| [Notifications](doc/notifications.md) | The receiver of Apple's server-to-server notifications, and what each one does. |
| [Extension points](doc/extension-points.md) | The ports, the event and the services an application replaces. |
| [Testing](doc/testing.md) | The tests, the local Apple and the fuzz target. |
| [Reference](doc/reference.md) | Every public type, route and service. |

## Quick start

```sh
composer require phil/identity-provider-apple-bundle
php bin/console secrets:set APPLE_TEAM_KEY AuthKey_FGHIJ67890.p8
```

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    modules:
        external: true

# config/packages/phil_identity_provider_apple.yaml
phil_identity_provider_apple:
    services_id: '%env(APPLE_SERVICES_ID)%'
    team_id: '%env(APPLE_TEAM_ID)%'
    key_id: '%env(APPLE_KEY_ID)%'
    team_key: '%env(APPLE_TEAM_KEY)%'
```

A "Link with Apple" button then appears on the bundle's page of linked identities, and `/login/with/apple` signs a
person in.

## Requirements

PHP 8.5 or later with `ext-mbstring`, `ext-openssl` and `ext-sodium`, Symfony 8.2.2, phil/identity-provider-bundle with
its module `external`, a cache pool and a lock store shared by the servers, and `web-token/jwt-library`, which checks
Apple's signatures.

The bundle also requires `phil/ddd-bundle` 0.5, 0.6 or 0.7, the shared vocabulary of the bundles with a Domain layer,
which brings `phil/ddd`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
