# phil/classifieds-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/classifieds-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/classifieds-bundle)

**Classified ads between members: sell, give or swap, with categories, photos, responses the author accepts, moderation,
and no payment taken by the site.**

phil/classifieds-bundle runs the classified ads of a community in a Symfony application: what a member sells, gives away
or wants to swap. An ad is a listing of `phil/listings`: it lives 30 days, is extended or relaunched, moderated and
reported by its rules. The bundle adds what an ad needs. The site declares its categories and their own fields; an ad
has a price, photos kept by `phil/media-bundle`, and an area, with an exact place that only an accepted member reads.

A member who is interested responds, and the author accepts or declines: the application then puts both in touch. An ad
may change hands at an event of the site, with the hours when the author is there, or in one of the public places the
site proposes. A category whose products are often recalled shows a warning and the official list of recalls. The site
takes no payment and holds no money.

The bundle gives services and templates for an ad, in English and in French. The pages and the forms belong to the
application, which calls the services.

## Status

| Part | State |
|---|---|
| Ads: drafts, edits for 24 hours, extension, relaunch, closing | Implemented and tested |
| Categories and their fields, risk notices, minimum ages | Implemented and tested |
| Photos through `phil/media-bundle` | Implemented and tested |
| Responses: sent, accepted, declined, withdrawn | Implemented and tested |
| Search, moderation, reports, expiry, purge | Implemented and tested |
| Handover at the events of `phil/calendar-bundle` | Implemented and tested |
| Public places proposed for the handover | Implemented and tested |
| Access and erasure requests of `phil/privacy-bundle` | Implemented and tested |
| Templates, structured data, English and French | Implemented and tested |
| The Flex recipe: the bundle and its configuration, turned off until its two services are given | Implemented and tested |
| Pages, forms and messages to members | Not here: the application's, on the services |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, the bundles, the tables, the two services to give, the scheduled commands. |
| [Ads](doc/ads.md) | Writing an ad, its photos, its life, the responses, the search, the pages. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Extension points](doc/extension-points.md) | The ports, the events, the templates, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, and testing an application. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```yaml
# config/packages/phil_classifieds.yaml
phil_classifieds:
    categories:
        games:
            label: 'Board games'
            fields:
                condition:
                    type: choice
                    label: 'Condition'
                    required: true
                    choices: { new: 'New', used: 'Used' }
```

```php
use Phil\ClassifiedsBundle\Application\AdContent;
use Phil\ClassifiedsBundle\Application\Ads;
use Phil\ClassifiedsBundle\Domain\Description;
use Phil\ClassifiedsBundle\Domain\Price;
use Phil\Listings\ListingId;
use Phil\Listings\Location;
use Phil\Listings\MemberId;
use Phil\Listings\Title;
use Phil\Money\Currency;
use Phil\Money\Money;

$id = ListingId::of('0197f3a0-5b1c-7c1e-9d1e-2f6f0a4b8c11');
$author = MemberId::of('member-1');
// $ads is the service Ads
$ads->draft($id, $author, new AdContent(
    Title::of('Cooperative board game'),
    'games',
    Description::of('Complete, played twice.'),
    Price::amount(Money::ofDecimal('25.00', Currency::of('CAD'))),
    Location::area('Rosemont', '12 Example Street'),
    ['condition' => ['used']],
));
$ads->submit($id, $author); // published, for 30 days
```

## Requirements

PHP 8.5 or later with `ext-fileinfo`, `ext-intl` and `ext-mbstring`; Symfony 8.2 or later; Doctrine ORM 3.8;
`phil/listings`, `phil/media-bundle`, `phil/money`, `phil/structured-data` and `phil/url`. `phil/calendar-bundle` and
`phil/privacy-bundle` are optional.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
