# phil/delegated-accounts-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/delegated-accounts-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/delegated-accounts-bundle)

**Wires phil/delegated-accounts into Symfony: the delegations and the accounts each session acts for kept with
Doctrine DBAL, the `act` claim of phil/identity-provider-bundle answered from them, and a purge of old sessions.**

A parent manages their child's account; a volunteer sells tickets at the front desk for the evening. The library
`phil/delegated-accounts` decides who may act for whom, with which exact rights, at which moment. This bundle gives it
a home in a Symfony application: `DelegatedAccounts` as a service, built from the configuration.

The delegations live in one table, ended and revoked ones kept as the history of who acted for whom; the accounts each
session acts for live in another, keyed by the SHA-256 of the session id, so that a copy of the table does not hand
over the sessions it names. Both tables join the schema the ORM generates, and `doctrine:migrations:diff` writes their
migration. Instants are kept to the microsecond as integers, compared the same way on SQLite, MySQL, MariaDB and
PostgreSQL; a row that breaks a rule of a delegation is refused when it is read rather than trusted.

When phil/identity-provider-bundle is installed, its `Delegations` port is answered from the delegations: its tokens
name the account acting in the `act` claim, and each link is checked again whenever a token is issued, refreshed,
introspected or read. The services the application tags as switch listeners are told when a session switches, and
`phil:delegated-accounts:purge-sessions` forgets the chains of sessions long gone.

## Status

| Part | State |
|---|---|
| `DelegatedAccounts` as a service, from the configuration: chain limit, withheld rights, the source of minors | Implemented and tested |
| The delegations in a DBAL table, the accounts each session acts for in another, both in the ORM schema | Implemented and tested on SQLite, MySQL 8.4 and PostgreSQL 17 |
| The `Delegations` port of phil/identity-provider-bundle | Implemented and tested |
| Switch listeners found by autoconfiguration | Implemented and tested |
| `phil:delegated-accounts:purge-sessions` | Implemented and tested |
| Pages to grant, revoke and switch; the delegations in the export and erasure of phil/privacy-bundle | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the tables, the identity provider. |
| [Configuration](doc/configuration.md) | Every option, and the services the bundle defines. |
| [Extension points](doc/extension-points.md) | The source of minors, the switch listeners, the stores. |
| [Testing](doc/testing.md) | The bundle's tests, and how to test an application that uses it. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/delegated-accounts-bundle
bin/console doctrine:migrations:diff
```

```php
use Phil\DelegatedAccounts\DelegatedAccounts;

$accounts->switchTo($sessionId, 'parent', 'child', $now);    // DelegatedAccounts, from the container
$accounts->may('parent', 'child', 'profile.edit', $now);
```

## Requirements

PHP 8.5 or later, Symfony 8.2, Doctrine DBAL 4.6. `doctrine/orm` to add the tables to its schema, `symfony/console`
for the purge.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
