# Installation

```sh
composer require phil/invitations
```

The package needs PHP 8.5 or later with `ext-mbstring`, and installs `phil/access-links`, `phil/url` and `psr/clock`.
The database store needs `doctrine/dbal` 4.6 or later:

```sh
composer require doctrine/dbal
```

## Building the service

`Invitations` takes a store, the hasher and the link format of `phil/access-links`, a PSR-20 clock and, optionally, a
policy and a randomizer:

```php
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\Invitations\Dbal\DbalInvitationStore;
use Phil\Invitations\InvitationPolicy;
use Phil\Invitations\Invitations;
use Phil\Url\Url;
use Symfony\Component\Clock\NativeClock;

$invitations = new Invitations(
    new DbalInvitationStore($connection),
    new TokenHasher($_SERVER['INVITATIONS_KEY'], $_SERVER['INVITATIONS_PREVIOUS_KEY']),
    new LinkFormat(Url::fromString('https://club.example/join')),
    new NativeClock(),
    new InvitationPolicy(validity: 'P14D', maxPending: 50),
);
```

- **The key** is at least 32 bytes, read from the secrets vault. It hashes the link tokens and the addresses; the keys
  after the first only find what they hashed before, so that a key rotates without breaking the links sent.
- **The link format** names the invitation page; the token is added as its `token` parameter, or the parameter given.
- **The clock** gives every moment: a frozen one in tests.
- **The randomizer** draws the tokens and the identifiers; PHP's secure engine when none is given.

The service holds no state between calls: one instance serves every request of a worker.

## The tables

The database store adds its two tables to a schema; a migration creates them:

```php
$schema = new DbalInvitationStore($connection)->configureSchema($schema);
```

[Storage](storage.md) describes them.
