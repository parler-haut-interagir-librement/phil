# phil/verification-marks-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/verification-marks-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/verification-marks-bundle)

**Verification marks in Symfony: sites and domains proven through safe HTTP and DNS, marks kept in Doctrine,
pages to prove, grant and revoke, rechecks on schedule.**

phil/verification-marks-bundle brings the marks of `phil/verification-marks` into a Symfony application. A member
confirms their site, whose page links back to their profile with `rel="me"`, proves a domain with a value published in
a TXT record or in a file of the domain, or declares their account automated. A verifier the policy names grants a mark
with a precise statement, a spokesperson recognizes a member of their organization, and either revokes with a reason.
Each mark says what was verified, by whom and since when; a revoked mark stays in the history.

The bundle reads the sites through phil/safe-http, which refuses private and reserved addresses, caps the size and the
time of each read and checks every redirect, and the TXT records through the system resolver or the application's.
It keeps the marks and the domain challenges in two Doctrine DBAL tables, added to the schema the ORM generates, whose
unique indexes hold one standing mark per claim and fifty per subject even when requests give them at once. Its pages
are plain forms that work without JavaScript, granting and revoking after a recent sign-in, and Twig functions show the
marks beside a name in any template, an organization by its name with phil/organizations-bundle. With
phil/well-known-bundle, the site serves the file that proves its own domain to another site.

A Messenger message, a Symfony Scheduler schedule or the command `phil:verification-marks:recheck` checks the links and
domains again and removes the expired domain challenges: a proof gone is revoked, a site that cannot be read keeps its
mark for a grace period. With
phil/privacy-bundle installed, a member's marks answer their access request, and their erasure removes them.

Every service holds no state between requests and runs in a worker.

## Status

| Part | State |
|---|---|
| `PhilVerificationMarksBundle` and its configuration `phil_verification_marks` | Implemented and tested |
| The `VerificationMarks` service, on the store, the policy or its verifiers and spokespeople, the Symfony clock and event dispatcher | Implemented and tested |
| The proofs: a site read through phil/safe-http, TXT records through `dns_get_record()` or the application's resolver, the file of a domain | Implemented and tested |
| The Doctrine DBAL store, one standing mark per claim and fifty per subject kept by unique indexes, its tables in the ORM schema | Implemented and tested |
| The pages: the member's marks, confirm a site, prove a domain, declare the account automated, take a mark off; grant, recognize and revoke for verifiers, after a recent sign-in | Implemented and tested |
| The Twig functions `verification_marks()`, `is_automated_account()` and `verification_mark_organization()`, and the template of the marks, which an application replaces | Implemented and tested |
| The names of the organizations of phil/organizations-bundle | Implemented and tested |
| The proof file of the site's own domain, served by phil/well-known-bundle | Implemented and tested |
| The rechecks by message, schedule and the command `phil:verification-marks:recheck`, with a grace for a site that cannot be read, and the purge of the expired domain challenges | Implemented and tested |
| Export and erasure of a member's marks through phil/privacy-bundle | Implemented and tested |
| The Flex recipe: the bundle, its configuration with the hourly rechecks, its routes | Implemented and tested |
| The store on MySQL 8.4 and PostgreSQL 17 | Implemented and tested |
| Notifications of a revoked mark, an administration page of the marks | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the profile address, the tables, the routes, the rechecks. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Proofs](doc/proofs.md) | How a link and a domain are read, what refuses a read, and the rechecks. |
| [Pages](doc/pages.md) | The routes, the forms and their refusals, the Twig functions, the layout and the translations. |
| [Storage](doc/storage.md) | The tables, their columns and indexes, how a save works, privacy. |
| [Extension points](doc/extension-points.md) | The services to replace, the messages and events, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and the servers its integration tests read. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```sh
composer require phil/verification-marks-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_verification_marks.yaml` with the hourly rechecks and
mounts the pages under `/verification`. The application then says where a member's profile is, the page a site links
back to, and who grants marks:

```yaml
# config/packages/phil_verification_marks.yaml
phil_verification_marks:
    profile:
        route: app_profile          # /@{id}, the profile page of a member
    verifiers: ['member-1']
    http:
        user_agent: 'ExampleSite (+https://example.org/bots)'
    recheck:
        schedule: true
```

A member then opens `/verification/` to confirm their site or prove their domain, and a template shows their marks:

```twig
{{ include('@PhilVerificationMarks/_marks.html.twig', {marks: verification_marks('member', author.id)}) }}
```

## Requirements

PHP 8.5 or later, Symfony 8.2.2 or later, Twig 3.32.1 or later and Doctrine DBAL 4.6 or later. The pages need
symfony/security-bundle and the CSRF protection of FrameworkBundle. symfony/messenger, symfony/scheduler,
symfony/console, doctrine/orm and phil/privacy-bundle are optional: each part is wired when its package is installed.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
