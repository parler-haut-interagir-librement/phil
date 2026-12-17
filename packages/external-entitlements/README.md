# phil/external-entitlements

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/external-entitlements/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/external-entitlements)

**Dated entitlements from supporter platforms, kept locally and reread from the platform; a supporter who cancels
keeps the paid period. Patreon, Ko-fi, GitHub Sponsors and Open Collective adapters.**

phil/external-entitlements is a plain PHP library.

A creator who has supporters on Patreon, Ko-fi, GitHub Sponsors or Open Collective wants them to find, on the creator's
own site, what their tier promises: early access, a credit, a role. The library turns what the platform says about each
supporter into entitlements: a feature, held from one moment until another, or with no end while the platform keeps
renewing it.

The entitlements are kept by the application and checked locally, never by asking the platform on every request,
which would be slow and fragile. They come in two ways: a webhook for each change, checked against its signature, and
a full rereading of the platform now and then, since a webhook can be lost. The rereading also ends the open
entitlements of supporters the platform no longer lists.

A supporter who cancels, or whose renewal fails, keeps every feature until the end of the period they paid for; a
refund or a charge flagged as fraud ends everything at once. Features are granted by level (Patreon's tiers) or to
any paying supporter, never by a minimum amount, which fails a campaign that charges in another currency.

Each platform has its adapter, which reads its documents into a `Membership`: Patreon through its API v2, Ko-fi through
its payment webhook, GitHub Sponsors through its webhook and its GraphQL API, Open Collective through its GraphQL API.
The library holds no state of its own and reads no clock: the application gives it the store and the moment.

## Status

| Part | State |
|---|---|
| `Entitlement`: a feature held from a start until an end, or with no end | Implemented |
| `Membership` and `MembershipStatus`: what an adapter read about a supporter | Implemented |
| `FeatureMap`: the features of each level, and of any paying supporter | Implemented |
| `Ledger`: the paid period honoured, the rereading of a source, the check of a feature | Implemented |
| `Contract\EntitlementStore`, and `InMemoryEntitlementStore` for tests | Implemented |
| `Patreon\PatreonWebhook`: the signature checked, the member event read | Implemented |
| `Patreon\PatreonMembers`: every member of a campaign, page after page, from the API v2 | Implemented |
| `Kofi\KofiWebhook` and `Kofi\KofiPayment`: the token checked, a subscription payment read as a month paid | Implemented |
| `Contract\EmailMembers` and `HashedEmailMembers`: the member of a Ko-fi address, by its confirmed address | Implemented |
| `GitHubSponsors\GitHubSponsorsWebhook` and `GitHubSponsors\GitHubSponsorship`: the signature checked, the sponsorship read | Implemented |
| `GitHubSponsors\GitHubSponsors`: every active sponsor, page after page, from the GraphQL API | Implemented |
| `OpenCollective\OpenCollectiveMembers`: every active recurring contributor, from the GraphQL API v2 | Implemented |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Mapping levels to features, receiving a webhook, rereading a campaign and checking access. |
| [Patreon](doc/patreon.md) | How the Patreon adapter reads a member, and the dates it takes for the paid period. |
| [Ko-fi](doc/kofi.md) | How the Ko-fi adapter reads a payment, names the member and the level, and checks the webhook. |
| [GitHub Sponsors](doc/github-sponsors.md) | How the GitHub Sponsors adapter reads each action of a sponsorship, and lists the sponsors. |
| [Open Collective](doc/open-collective.md) | Why the Open Collective adapter only rereads, and how it reads the contributions. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and its fuzz targets. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/external-entitlements
```

```php
use Phil\ExternalEntitlements\FeatureMap;
use Phil\ExternalEntitlements\Ledger;
use Phil\ExternalEntitlements\Patreon\PatreonWebhook;

$ledger = new Ledger($store, FeatureMap::of('patreon', ['10223' => ['early-access']], ['supporters-chat']));

$membership = new PatreonWebhook($webhookSecret)->receive($body, $eventHeader, $signatureHeader);

if (null !== $membership) {
    $ledger->apply($membership, $now);
}

$ledger->has('patreon', $patreonMemberId, 'early-access', $now);
```

## Requirements

PHP 8.5 or later. The rereading of Patreon, GitHub Sponsors and Open Collective needs an implementation of
`symfony/http-client-contracts`, such as `symfony/http-client`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
