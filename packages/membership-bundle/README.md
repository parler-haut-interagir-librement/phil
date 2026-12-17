# phil/membership-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/membership-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/membership-bundle)

**Paid memberships of an organization through the commerce: levels, computed statuses, seniority, family members,
counted uses, quotas, member cards and renewal reminders.**

phil/membership-bundle keeps the members of an organization: a club, an association, a convention's season pass. A
level says how long a membership lasts — on the anniversary of joining, on the organization's calendar, or for
life —, how many days of grace follow its end, how many uses it serves and whether two may overlap, who else it
serves, how many members it attaches, the quotas it grants and the products it opens. Dues are paid by a subscription
of phil/commerce-subscription-bundle, period after period, or the membership is granted by hand, bought once or
imported.

Statuses are computed from dates — pending, new, current, in grace, expired, cancelled —, never entered by hand. Each
membership keeps the day its member first joined and the start of its unbroken run, so a renewal within the grace
period keeps the member's seniority and a renewal after it starts a new run. A member may hold several memberships
side by side, one per source: when a subscription ends, only the membership it paid ends with it.

It is for any Symfony application that sells or keeps memberships: the roster at a date gives an assembly its quorum,
the quota of guest tickets is told to the member with the level it comes from, and a member card's QR code opens an
address that says whether the card is in good standing, and nothing about its holder.

It is a Symfony bundle; with DoctrineBundle, memberships are mapped on their domain models and stored.

## Status

| Part | State |
|---|---|
| Levels: anniversary, fixed and lifetime terms, grace period, uses, parallel use, transfer, attached members, quotas, products, offers | Implemented and tested |
| Memberships: grant, renewal, extension, cancellation; statuses computed; seniority across renewals and sources | Implemented and tested |
| Several sources per member; the end of a subscription cancels its own membership only | Implemented and tested |
| Dues paid by phil/commerce-subscription-bundle, period after period | Implemented and tested |
| Attached members — a family, an organization's staff —, and the organizations of phil/commerce-subscription-bundle | Implemented and tested |
| Uses counted, refused over the limit, beyond the holder, or over another use's time | Implemented and tested |
| Quotas with their provenance; products a level opens | Implemented and tested |
| Roster and count of members in good standing at a date | Implemented and tested |
| Member card: a random code and the JSON address its QR code opens | Implemented and tested |
| Renewal reminders, once per end, by an event and a command | Implemented and tested |
| The memberships in an access request of phil/privacy-bundle | Implemented and tested |
| Storage on Doctrine | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, importing the route. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Memberships](doc/memberships.md) | Levels, terms, statuses, seniority, sources, uses, quotas, cards, reminders, the roster. |
| [Extension points](doc/extension-points.md) | The services to replace, the events to listen to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and how to run them. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\MembershipBundle\PhilMembershipBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_membership.yaml
phil_membership:
    timezone: America/Toronto
    levels:
        individual:
            term: anniversary
            grace_days: 30
            offers: [individual-yearly]
        family:
            term: fixed
            attached_members: 4
            quotas: { guest-tickets: 2 }
            offers: [family-yearly]
```

```php
$membership = $memberships->grant('member-42', 'individual', Source::manual('board'), $now);
$standing->isMember('member-42', $now);                    // true
$standing->quota('member-42', 'guest-tickets', $now);     // 0, from no level
```

## Requirements

PHP 8.5 or later and Symfony 8.2 or later; Doctrine ORM 3.8 or later for the storage.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
