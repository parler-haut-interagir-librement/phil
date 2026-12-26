# phil/webauthn-step-up

**Ask for a passkey again before a sensitive action, on Symfony 8.2's sudo mode.**

phil/webauthn-step-up confirms that the person at the keyboard is still the account's owner before an action that
cannot be taken back: deleting a site, changing the sign-in address, sending money. The person is already signed in;
the site asks their passkey once more, with user verification required, so that touching a security key is not
enough, and an unlocked computer left alone is not either.

Each confirmation is bound to one action. The challenge carries a SHA-256 digest of the action's name and parameters,
so a confirmation for "delete site 42" cannot be spent on "delete site 43", nor on another action. Each action states
how fresh its confirmation must be: five minutes for changing an address, one confirmation for each use for deleting
an account.

It is for a standalone site that keeps its own passkeys, whatever registered them: the package reads them through a
small interface, as COSE keys or as the SubjectPublicKeyInfo the browser gives, and verifies ES256, RS256 and EdDSA
assertions with `phil/webauthn`, the verification it shares with `phil/identity-provider-bundle`, without a
third-party WebAuthn library. A site whose sign-in is `phil/identity-provider-bundle`
uses that bundle's own step-up instead.

On Symfony 8.2, the voter `PASSKEY_CONFIRMED` denies an action not confirmed with a request for re-authentication, so
that the firewall starts its `re_authentication_entry_point` rather than answering 403; and a confirmation can be
recorded as an authentication proof of the token, which makes `IS_AUTHENTICATED_RECENTLY` hold for the whole site, as
a sudo mode does. Outside Symfony's security, the library works alone.

## Status

| Part | State |
|---|---|
| `StepUp`: options, verification of the answer, confirmations bound to an action, freshness, spending | Implemented and tested |
| Verification of the answer by `phil/webauthn`: ES256, RS256 and EdDSA keys read from COSE or SPKI | Implemented and tested |
| `SensitiveAction`, `RelyingParty`: digests, freshness, origins checked when built | Implemented and tested |
| `Symfony\PasskeyConfirmationVoter`, `Symfony\AuthenticationProofs`: the sudo mode of Symfony 8.2 | Implemented and tested |
| `Symfony\SessionStore`, `Memory\InMemoryStore`: challenges and confirmations | Implemented and tested |
| `Symfony\LockedStore`: a shared store under a lock, so that two requests at once never spend one confirmation twice | Implemented and tested |
| `Cache\CacheStore`: challenges and confirmations in a PSR-6 cache pool shared by every server | Implemented and tested |
| Fuzz targets for browser answers and public keys | Implemented |
| Asking an identity provider instead (RFC 9470, `acr_values` and `max_age`) | Not planned for 0.1 |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, and the services to declare. |
| [Confirming an action](doc/confirmation.md) | The two requests of a confirmation, the browser's side, freshness and spending. |
| [Symfony's sudo mode](doc/symfony.md) | The voter, the re-authentication entry point, the proofs of the token, the session store, the cache store, the locked store. |
| [Security](doc/security.md) | What is verified, in which order, what a refusal tells, and the limits. |
| [Upgrading](doc/upgrading.md) | What to change from one version to the next. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz targets. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/webauthn-step-up
```

```php
use Phil\WebauthnStepUp\RelyingParty;
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\StepUp;

$stepUp = new StepUp(new RelyingParty('example.com', ['https://example.com']), $passkeys, $store, $store, $clock);
$action = new SensitiveAction('site.delete', ['site' => 42]);

// First request: the options of navigator.credentials.get(), sent as JSON.
$options = $stepUp->options($userId, $action);

// Second request: the browser's answer, the JSON of PublicKeyCredential.toJSON().
$stepUp->confirm($userId, $action, $request->getContent());

// When acting: a confirmation for each use is spent once.
if ($stepUp->spend($userId, $action)) {
    // Delete site 42.
}
```

## Requirements

PHP 8.5 or later; `phil/webauthn`, with `ext-mbstring`, `ext-openssl` and `ext-sodium`; `psr/clock` 1, and
`symfony/security-core` and `symfony/http-foundation` 8.2 for the Symfony side; `psr/cache` 3 for `Cache\CacheStore`;
`symfony/lock` 8.2 for `Symfony\LockedStore`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
