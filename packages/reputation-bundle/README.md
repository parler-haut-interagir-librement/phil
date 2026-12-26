# phil/reputation-bundle

**Let members recognize each other's help in Symfony: a Doctrine ledger, a private history page, corrections with a reason, and serial votes for moderators.**

phil/reputation-bundle is a Symfony bundle, on [phil/reputation](https://github.com/parler-haut-interagir-librement/reputation).

**Written further than its tests.** The code is complete for its first version; its tests are still to be written, and
its API may change before it is published.

phil/reputation holds the rules: points only from peers, a daily limit, exact withdrawal, serial votes annulled, no
downvotes. This bundle wires them in Symfony. The ledger lives in one Doctrine table, each change runs under a lock per
member and in one transaction, and its events leave once the change is committed.

A member reads their own points and the history that explains them. A contribution they may no longer see is hidden from
that history. Moderators correct a reputation with a reason, and see the votes annulled as serial. Nothing here shows a
number in public, ranks members or opens a right: phil/trust-levels-bundle decides that, with the reputation as one
measure among others.

## Status

| Part | State |
|---|---|
| The Doctrine ledger, its lock and its transaction | Written, not tested yet |
| The cached standings | Written, not tested yet |
| The member's page and those of the moderators | Written, not tested yet |
| The links to trust-levels-bundle, moderation-bundle and qa-bundle | Written, not tested yet |
| The export and the erasure of privacy-bundle | Written, not tested yet |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, table, contributions and routes. |
| [Configuration](doc/configuration.md) | Every option, with its default. |
| [Usage](doc/usage.md) | Recognizing, withdrawing, correcting, the pages and personal data. |
| [Integrations](doc/integrations.md) | Trust levels, moderation, questions and answers. |
| [Extension points](doc/extension-points.md) | What the application provides or replaces, and the events. |
| [Testing](doc/testing.md) | The state of the bundle's tests, and how to test an application. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
use Phil\ReputationBundle\Application\Recognitions;

$recognitions->recognize('helpful', by: $reader->id(), member: $answer->authorId(), subject: 'answer:'.$answer->id());
$recognitions->retract('helpful', by: $reader->id(), member: $answer->authorId(), subject: 'answer:'.$answer->id());
```

## Requirements

PHP 8.5 or later, Symfony 8.2 or later and Doctrine DBAL 4.6 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE).
