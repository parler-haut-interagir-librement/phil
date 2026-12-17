# phil/guardian-consent-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/guardian-consent-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/guardian-consent-bundle)

**phil/guardian-consent in Symfony: minors, requests and dated proofs kept by Doctrine, the confirmation emailed by
Mailer, pages for the member to ask and for the holder of parental authority to answer, erased with the account.**

[phil/guardian-consent](https://github.com/parler-haut-interagir-librement/guardian-consent) keeps the consent of the
holder of parental authority for a member below the age of consent — 14 in Québec under Law 25, 13 to 16 under
article 8 of the GDPR —, feature by feature, refused by default, given through a signed, single-use link sent by
email. The library knows neither a database, nor a mailer, nor a page. This bundle gives it all three in a Symfony
application:

- the minors, the requests and the dated proofs kept by Doctrine ORM, in three tables mapped on the models of the
  bundle's Domain layer, with the library's answers written in one transaction;
- the confirmation emailed by Mailer, through its transports at once, never through a queue that would keep the token;
- the member's page to ask, the guardian's page to answer — reached without an account, kept out of caches, of the
  address a followed link sends and of search engines — and the member's page to confirm their own choices once they
  reach the age of consent;
- the daily sweep as a console command, and the module of phil/privacy-bundle that exports and erases what is kept on
  a member or a guardian, a guardian without an account being found by their address.

It is for the sites of PHIL that let minors use features a parent must allow: messages, a public profile, listings.
The date of birth is read once, by the application, and never kept: only the day the age of consent is reached is.

## Status

| Part | State |
|---|---|
| `PhilGuardianConsentBundle` and its configuration `phil_guardian_consent` | Implemented and tested |
| Doctrine stores of the minors, the requests and the proofs, and their transactions | Implemented and tested |
| The confirmation and the handover notice by Mailer | Implemented and tested |
| The pages of the member and of the guardian, in English and French | Implemented and tested |
| The daily sweep, `phil:guardian-consent:sweep` | Implemented and tested |
| The module of phil/privacy-bundle, export and erasure | Implemented and tested |
| A page where the guardian withdraws a consent | Not started: the application calls `GuardianConsent::revoke()` |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the bundle, the routes, the firewall, the tables and the keys. |
| [Configuration](doc/configuration.md) | Every option, with its default and an example. |
| [Pages and messages](doc/pages.md) | The routes, what each page does and answers, the emails, and the templates to override. |
| [Privacy](doc/privacy.md) | The module of phil/privacy-bundle, the identifiers of the guardians, and what is kept. |
| [Extension points](doc/extension-points.md) | The services to replace, the templates and the events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how an application tests its consents. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\GuardianConsentBundle\PhilGuardianConsentBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_guardian_consent.yaml
phil_guardian_consent:
    token_keys: ['%env(GUARDIAN_CONSENT_TOKEN_KEY)%']
    guardian_key: '%env(GUARDIAN_CONSENT_GUARDIAN_KEY)%'
    features:
        messages: Private messages
        public-profile: Public profile
    notice: { version: '2026-01', url: 'https://example.org/privacy' }
    mailer: { from: 'no-reply@example.org' }
```

```yaml
# config/routes/phil_guardian_consent.yaml
phil_guardian_consent:
    resource: '@PhilGuardianConsentBundle/config/routes.php'
    prefix: /guardian-consent
```

The application registers each member below the age of consent from their date of birth, with
`GuardianConsent::register()`, and asks `GuardianConsent::allows()` before it opens a feature.

## Requirements

PHP 8.5 or later and Symfony 8.2 or later, with Doctrine ORM 3.8, DoctrineBundle, Mailer, Twig and the CSRF
protection of Symfony Security.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
