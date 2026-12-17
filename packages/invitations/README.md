# phil/invitations

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/invitations/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/invitations)

**Members invite new people, within limits: a personal invitation to one email address or a shared link with a number
of uses, quotas per inviter, and a grant handed back on acceptance.**

phil/invitations lets the members of an application — an organization, a course, a club, a group — bring in people
who have no account yet. A **personal invitation** goes to one email address and is accepted once, by a person whose
verified address is that one; a **shared invitation** is a link that several people accept, up to its number of uses,
from the email domains it allows when it allows only some.

The link carries an opaque token of 256 bits from `phil/access-links`: the store keeps its HMAC-SHA-256, never the
token, and the same ordered list of keys rotates without breaking the links already sent. A personal invitation keeps
the keyed hash of its address, never the address: the library holds no email address after the call that sends the
invitation.

Opening a link changes nothing, so the preview of a mail client spends no use. Accepting records the person once —
accepting twice is no error, the second call says it is not new — and hands back the **grant**, a role and groups,
for the application to apply. A pending personal invitation can be declined; an inviter resends an invitation with a
fresh link, which kills the former one, or revokes it.

Every invitation lives under an `InvitationPolicy`, secure by default: valid seven days and ninety at the most, twenty
pending per inviter, fifty sent per inviter and per day, three sends again, fifty uses for a shared link.

It is a plain PHP library on `phil/access-links`, `phil/url` and `psr/clock`. The invitations live in a store: in
memory for tests and scripts, or in two tables of a Doctrine DBAL connection, where each change is one conditional
`UPDATE`, so that two people never take the last place of a link. It sends nothing, holds no state between calls and
runs in a worker. The invitation page, its form and the mail belong to the application or to a bundle.

## Status

| Part | State |
|---|---|
| Personal invitations by keyed address hash, accepted only with the same verified address | Implemented and tested |
| Shared links with a number of uses and allowed email domains, people counted once | Implemented and tested |
| Opening without side effect; accepting, declining, resending with a fresh link, revoking | Implemented and tested |
| Quotas per inviter: pending invitations and invitations sent per window | Implemented and tested |
| Email addresses read strictly, internationalized domains in Punycode, fuzz target | Implemented and tested |
| In-memory store; Doctrine DBAL store and its schema, tested on SQLite | Implemented and tested |
| A Symfony bundle: services from configuration, the invitation page and its form | Not written |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, building the service. |
| [Invitations](doc/invitations.md) | Inviting, sharing, opening, accepting, declining, resending, revoking, the policy. |
| [Storage](doc/storage.md) | The stores, the tables, the atomic writes, purging. |
| [Extension points](doc/extension-points.md) | The ports and arguments an application chooses or replaces. |
| [Testing](doc/testing.md) | The package's tests and fuzz target, and how to test code that invites. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/invitations
```

```php
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\Invitations\Acceptor;
use Phil\Invitations\Grant;
use Phil\Invitations\InMemoryInvitationStore;
use Phil\Invitations\Invitations;
use Phil\Url\Url;
use Symfony\Component\Clock\NativeClock;

$invitations = new Invitations(
    new InMemoryInvitationStore(),
    new TokenHasher($_SERVER['INVITATIONS_KEY']),
    new LinkFormat(Url::fromString('https://club.example/join')),
    new NativeClock(),
);

$issued = $invitations->invite('organization:42', 'member-1842', 'ada@example.org', new Grant('editor'));
$issued->url;   // https://club.example/join?token=… — mail it to ada@example.org

$accepted = $invitations->accept($token, new Acceptor('member-2077', verifiedAddress: 'ada@example.org'));
$accepted->grant();   // role "editor": the application applies it
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, `phil/access-links`, `phil/url` and `psr/clock`; `doctrine/dbal` 4.6 or later
for the database store.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
