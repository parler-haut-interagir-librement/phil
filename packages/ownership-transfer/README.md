# phil/ownership-transfer

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/ownership-transfer/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/ownership-transfer)

**Hand a page, a course or a group to another member: an offer they accept or decline, a role the former owner keeps,
transfers forced by an administrator, a history.**

phil/ownership-transfer hands a resource of the application — a page, a course, a group, an order — from its owner to
another member, the way a code host transfers a repository or a shared drive transfers a file:

- **An offer, never imposed**: the owner offers the resource, the recipient accepts or declines it within seven days
  (one hour to thirty days, as the application chooses), and the owner may cancel while it waits. A resource is offered
  to one member at a time; a member has fifty offers waiting at most.
- **A role kept**: the former owner may keep a role on the resource, such as `editor` or `viewer`, among those the
  policy allows.
- **Forced by an administrator**: only the administrators the policy names move a resource without an offer, and each
  says why. A resource without an owner may be given this way.
- **A policy that may refuse a recipient**, for instance one who already holds an active order, asked when the offer is
  made and again when it is accepted.
- **A history**: every transfer is kept once it ended — accepted, declined, cancelled, expired or forced — so the
  history of a resource shows each owner it had and how it changed hands.

The library never keeps ownership itself: the application's **owner registry** says who owns a resource and moves it,
once, before the transfer is recorded. Asking the owner to authenticate again before an offer (the sudo mode of
Symfony), telling the former owner, redirecting the old addresses of the resource and writing the audit trail belong
to the application, on the events.

It is a plain PHP library on `psr/clock`, `psr/event-dispatcher` and `symfony/uid`. The transfers live in a store behind
one interface, in memory for tests and scripts. It holds no state between calls and runs in a worker.

## Status

| Part | State |
|---|---|
| Offers accepted, declined or cancelled; one offer per resource; fifty offers waiting per member; a chosen lifetime | Implemented and tested |
| The role the former owner keeps, among those the policy allows | Implemented and tested |
| Transfers forced by an administrator, with a reason; resources without an owner | Implemented and tested |
| An offer cancelled when its maker no longer owns the resource; the policy asked again on acceptance | Implemented and tested |
| Expiry, on reading and by a scheduled task | Implemented and tested |
| The history of a resource, the offers waiting for a member or made by it | Implemented and tested |
| The transfer policy and its default, named administrators and roles | Implemented and tested |
| Events with identifiers only; the export of a member's data; forgetting a member or a resource | Implemented and tested |
| In-memory store and owner registry | Implemented and tested |
| A Symfony bundle: Doctrine store, sudo mode before an offer, scheduled expiry, notifications, pages | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the service. |
| [Transfers](doc/transfers.md) | Offers, answers, forced transfers, statuses, bounds, and how an application wires them. |
| [Extension points](doc/extension-points.md) | The ports, events and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests and benchmark, and how to test code that transfers resources. |
| [Reference](doc/reference.md) | Every public type, with its role. |
| [Upgrading](doc/upgrading.md) | From one version to the next. |

## Quick start

```sh
composer require phil/ownership-transfer
```

```php
use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Symfony\Component\Clock\NativeClock;

$owners = new InMemoryOwnerRegistry();
$transfers = new OwnershipTransfers(new InMemoryOwnershipTransferStore(), $owners, new NativeClock());

$group = new ResourceRef('group', '42');
$owners->own($group, 'ana');

$offer = $transfers->offer($group, 'ana', 'bob', 'editor');
$transfers->accept($offer->id, 'bob');

$owners->ownerOf($group);           // bob
$owners->roleOf($group, 'ana');     // editor
```

## Requirements

PHP 8.5 or later with `ext-mbstring`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
