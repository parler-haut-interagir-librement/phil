# phil/delegated-accounts

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/delegated-accounts/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/delegated-accounts)

**Dated delegations from one account to another, a parent for a minor or a colleague at the desk: exact rights,
checked when acting, the accounts a session acts for, and the delegations that end during a shift.**

phil/delegated-accounts is a plain PHP library.

A parent manages their young child's account; a volunteer sells tickets at the front desk for the evening; an
assistant answers the mail of an organization. Each acts for another account, and each stays named while doing it: a
delegation is a declared link between two accounts, never an impersonation that erases who acted. An identity
provider reads it to put the `act` claim of RFC 8693 in its tokens, and an audit trail keeps both the actor and the
subject.

A delegation runs from a start until an end, or with no end, and names the exact rights it hands over. The person who
grants it may hand over only rights they hold, and is told which ones they lack. Paying and erasing the account stay
with the holder unless the grant names them. An action is checked against its exact right at the moment it is done; a
pattern such as `orders.*` only lists what to show.

A session switches to an account a delegation allows, and back; every link of the chain is checked again on each
call, so a delegation revoked or ended sends the session back to the signed-in account. A guardian's delegation holds
only while the application says the subject is a minor, and is ended the day they come of age: the account stays
theirs, with its data.

Before a shift, the manager sees whose access ends during it, so that someone takes over in time; afterwards, the
expired and revoked delegations form the history. A delegation whose source gave no end is shown as such and never
held, rather than read as one that never ends.

The library holds no state of its own and reads no clock: the application gives it the stores, the ages and the
moment.

## Status

| Part | State |
|---|---|
| `Delegation`: an account acting for another, with exact rights, from a start until an end | Implemented |
| `DelegatedAccounts`: granting, revoking, checking a right, the `act` chain of a session | Implemented |
| Guardians: a minor's account only, handed over at the age of majority | Implemented |
| The delegations ending during a shift, and the history of those that ended | Implemented |
| `Rights`: exact names, the rights a grantor lacks, patterns for display | Implemented |
| The stores in memory, for tests | Implemented |
| The Doctrine stores and the Symfony integration | Implemented in `phil/delegated-accounts-bundle` |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Granting a delegation, switching a session, the `act` claim, guardians and shifts. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests. |
| [Reference](doc/reference.md) | Every public type, with its role. |
| [Upgrading](doc/upgrading.md) | From one version to the next. |

## Quick start

```sh
composer require phil/delegated-accounts
```

```php
use Phil\DelegatedAccounts\DelegatedAccounts;
use Phil\DelegatedAccounts\Delegation;
use Phil\DelegatedAccounts\DelegationKind;

$accounts = new DelegatedAccounts($delegationStore, $actingStore, $minors);

$accounts->grant(
    Delegation::until('d-42', DelegationKind::Assistant, 'camille', 'front-desk', ['tickets.sell'],
        $startsAt, $endsAt, grantedBy: 'manager', grantedAt: $now),
    grantorRights: $rightsOfTheManager,
);

$accounts->switchTo($sessionId, 'camille', 'front-desk', $now);
$accounts->may('camille', 'front-desk', 'tickets.sell', $now);
```

## Requirements

PHP 8.5 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
