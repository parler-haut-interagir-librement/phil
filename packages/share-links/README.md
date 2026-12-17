# phil/share-links

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/share-links/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/share-links)

**Named, revocable links to a resource or its subtree, before or after it goes live: keyed tokens in the path,
optional password, expiry by default, visits counted without keeping addresses, and an alert past a threshold.**

phil/share-links is a plain PHP library.

A draft goes to a journalist before its release; a press kit goes to a few testers; a handbook and its chapters are
opened to a partner; a dashboard is shown to a board. Each is shared by a link with a name, so the owner knows who
received what: "Press, morning daily" or "Beta testers". A link opens one resource read-only, and its descendants
only when asked. It does not depend on the resource being unpublished, so it keeps working once the resource goes
live.

The token is 32 random bytes, meant for the path of the address rather than its query string, where logs and
analytics keep it. Only its keyed hash is stored, bound to opening a link: a copy of the database opens nothing, and
the token is worth nothing anywhere else. A link expires after 30 days unless its owner gives another date, or asks
for a link that never expires. A password may be added; it is kept only as its hash, and a visitor without it learns
neither what the link covers nor whether sharing was turned off.

Visits are counted in total and by distinct visitors of the day, from a fingerprint under a salt drawn each day and
then forgotten: no address is kept. Past a threshold the owner chose, they are told once, since a private link opened
more than expected has likely been passed on. The owner revokes a link at any time; turning sharing off for a
container closes every link inside it, until it is turned back on.

The library holds no state of its own and reads no clock: the application gives it the stores, its hierarchy and the
moment.

## Status

| Part | State |
|---|---|
| `ShareLink`: a named link to a resource or its subtree, with its expiry, password and threshold | Implemented |
| `ShareLinks`: creating, opening, revoking, listing the links of a resource | Implemented |
| Keyed tokens in the path, bound to opening a link | Implemented |
| Visits counted without keeping addresses, and the alert past a threshold | Implemented |
| Sharing turned off for a container | Implemented |
| The headers of a shared page | Implemented |
| The stores in memory, for tests | Implemented |
| The Doctrine stores, the routes, the management page and the Symfony integration | Planned, in phil/share-links-bundle |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Creating a link, opening it, passwords, subtrees, visits and alerts, revoking. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and its fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/share-links
```

```php
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\TokenHasher;

$links = new ShareLinks($linkStore, $visitStore, $dailySalts, new TokenHasher($secret));

$issued = $links->create('l-1', 'Press, morning daily', new SharedResource('document', '42'), 'owner', $now);
// Show the address ending in /s/{$issued->token} once, then forget the token.

$opening = $links->open($tokenFromThePath, new SharedResource('document', '42'), $now, visitor: $visitor);
$opening->isGranted();
```

## Requirements

PHP 8.5 or later.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
