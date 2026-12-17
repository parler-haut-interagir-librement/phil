# phil/accessibility-info

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/accessibility-info/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/accessibility-info)

**Publish what a venue or an event offers for accessibility: measured entrances, toilets, supports on request,
emergency exits, contact and disruptions, checked against CAN-ASC-5.2.1.**

phil/accessibility-info is a plain PHP library.

Before coming, a visitor who uses a wheelchair, who is Deaf, who is blind or who avoids crowds wants to know what the
place is like and what to ask for. The library holds that information for a venue or an event, and checks it against
what [CAN-ASC-5.2.1:2026, Accessible Service Delivery](https://accessible.canada.ca/creating-accessibility-standards/summary-can-asc-5212026-accessible-service-delivery)
asks a service provider to publish.

Entrances and toilets are measured rather than judged: the steps, the height of a step, the clear width of a door, a
ramp, an automatic door. Each visitor decides from them whether the place suits them, and a summary in OpenStreetMap's
three values — yes, limited, no — sits beside them. The supports offered — sign language, captioning, a quiet room, a
relief area for service dogs — are either always there or given on request, with the days of notice to ask.

The standard also asks for a map and a description of the layout, photos with their descriptions, the emergency exits,
the type of fire alarm and the elevators, a contact for questions and accommodation requests, free entry for support
persons, the welcome of service dogs, the steps followed when a feature is out of service, and a way to give feedback.
Each piece may be missing while it is gathered: `gaps()` names what is still to publish, with the clause that asks for
it. A disruption notice cannot be written without its estimated end, its alternatives and a contact.

The library holds no state and reads no clock: the application stores the information, as JSON, and gives it the time.

## Status

| Part | State |
|---|---|
| `AccessibilityInfo`: the information of a venue or an event, always valid; its changes | Implemented |
| `Entrance` and `Toilet`: measured, with the summary in `Level` | Implemented |
| `Offer`, `Feature` and `Availability`: the supports, always there or on request, with notice | Implemented |
| `Photo`, `Sensory`, `Contact`, `Consultation` and `ServiceDogs` | Implemented |
| `Disruption`: a notice with its estimated end, alternatives and contact; the current notices | Implemented |
| `Gap`: what CAN-ASC-5.2.1 asks to publish that is still missing, with its clause | Implemented |
| The answer to a visitor's needs (`View\Answer`) | Implemented |
| schema.org `amenityFeature` values (`View\SchemaOrg`) | Implemented |
| `AccessibilityInfoJson`: the stored form, strict, each error with its place | Implemented |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | Describing a place, finding the gaps, announcing a disruption, answering needs and storing the information. |
| [CAN-ASC-5.2.1](doc/standard.md) | What the standard asks to publish, and where the library holds each piece. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and its fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/accessibility-info
```

```php
use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Entrance;
use Phil\AccessibilityInfo\Level;
use Phil\AccessibilityInfo\Subject;

$info = AccessibilityInfo::of(Subject::Venue, 'Centre des congrès', Level::Yes)
    ->withEntrance(Entrance::of('main', 'Main entrance, rue Saint-Denis', main: true, doorWidthMm: 900, automaticDoor: true));

$info->stepFreeEntrances(); // the main entrance
$info->gaps();              // Gap::Map, Gap::Layout, Gap::Photos, Gap::EmergencyExits…
```

## Requirements

PHP 8.5 or later, with the filter and mbstring extensions.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
