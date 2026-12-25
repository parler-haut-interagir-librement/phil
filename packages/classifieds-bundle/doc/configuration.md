# Configuration

The bundle's configuration lives under `phil_classifieds`:

```yaml
# config/packages/phil_classifieds.yaml
phil_classifieds:
    lifetime_days: 30
    edit_hours: 24
    currencies: [CAD, USD]
    photos:
        max: 8
    categories:
        games:
            label: 'category.games'
            fields:
                condition:
                    type: choice
                    label: 'field.condition'
                    required: true
                    choices: { new: 'condition.new', used: 'condition.used' }
                players: { type: number, label: 'field.players', min: 1, max: 100 }
                complete: { type: flag, label: 'field.complete' }
        toys:
            label: 'category.toys'
            notice:
                links:
                    en: 'https://recalls-rappels.canada.ca/en'
                    fr: 'https://recalls-rappels.canada.ca/fr'
        knives:
            label: 'category.knives'
            minimum_age: 18
    meeting_places:
        police_station:
            label: 'place.police_station'
            address: '495, boulevard Louis-XIV, Québec'
            neutral_zone: true
            note: 'place.police_station_note'
            link: 'https://www.ville.quebec.qc.ca/citoyens/police/intervention/services/zone-rencontre-neutre.aspx'
```

A mistake in the categories or the meeting places, a currency that does not exist or a number out of its bounds stops
the building of the container, with a message that says what to correct. Quote a label made of digits only, such as that
of a size: `choices: { 38: '38', 39: '39' }`.

## The life of an ad

| Option | Default | What it does |
|---|---|---|
| `enabled` | `true` | Registers the bundle's services; `false` registers none. The entities stay mapped. |
| `kind` | `classifieds` | The kind of listing an ad is, distinct from the other kinds of the site. |
| `lifetime_days` | `30` | How long an ad stays published: 1 to 365 days. |
| `reminder_days` | `3` | How many days before its expiry the author is reminded, fewer than `lifetime_days`; `0` for no reminder. |
| `extension_days` | `30` | How many days one extension adds: 1 to 365. |
| `max_extensions` | `3` | How many times an ad may be extended or relaunched: 0 to 52. |
| `edit_hours` | `24` | How long the author may edit an ad after its publication or its last relaunch: 1 to 8,760 hours; `0` for no limit. |
| `moderation` | `after_publication` | `after_publication`, or `before_publication` for a moderator to read each ad first. |
| `reports_to_hide` | `3` | How many members' reports hide an ad until a moderator decides: 1 to 100. |
| `minimum_age` | none | The youngest age that may respond to any ad. |
| `max_open_responses` | `50` | How many waiting and accepted responses one ad takes. |
| `closed_days` | `7` | How long the page of an ad sold, given or swapped stays, marked so: 0 to 90 days. |
| `retention_days` | `365` | How long an ad that ended, or was never submitted, is kept: 91 to 3,650 days. |

## Prices and photos

| Option | Default | What it does |
|---|---|---|
| `currencies` | `[CAD]` | The currencies of the prices; the first is that of a search that names none. |
| `photos.max` | `8` | How many photos an ad takes: 0 to 24. |
| `photos.max_bytes` | `10485760` | The heaviest photo taken, in bytes: at most 52,428,800. |
| `photos.collection` | `classifieds` | The collection of `phil/media-bundle` that keeps the photos, and nothing else: lowercase letters, digits, `_` or `-`, starting with a letter. |
| `photos.format` | `original` | The format of `phil/media-bundle` they are shown in. |

Photos are always served as WebP renderings, `original` included: the position and the camera, which a file may carry, do
not go out with them.

## Categories

Each category has a key — lowercase letters, digits, hyphens and underscores, starting with a letter — and these options.
A label is a message of the application's own catalogue, or plain text.

| Option | What it does |
|---|---|
| `label` | The name shown; the key when it is not given. |
| `minimum_age` | The youngest age that may respond to an ad of the category. |
| `fields` | Its fields, by their key: at most 20. |
| `notice.links` | The `https` address of the official list of recalls, by language, or one address for all. |
| `notice.text` | The sentence of the warning; the bundle's when it is not given. |

Each field has a `type`:

| Type | Value of an ad | Search | Options |
|---|---|---|---|
| `choice` | One of the `choices`, or several with `multiple: true` | One or more of them | `choices`, `multiple` |
| `number` | A whole number | A number, or a range | `min`, `max` |
| `flag` | Yes or no | Yes or no | |

`required: true` makes the author fill it in. Any field may have a `label`.

A category removed from the configuration keeps its ads: they show without its fields, and their author chooses another
category when editing.

## Meeting places

The public places the site proposes to hand things over, by their key, at most 100; none by default. A key follows the
rule of those of the categories.

| Option | What it does |
|---|---|
| `label` | The name shown, a message of the application's own catalogue or plain text of at most 120 characters; the key when it is not given. |
| `address` | Required: its address, at most 200 characters. |
| `neutral_zone` | `true` for a neutral meeting zone, which a city or its police mark out for such exchanges; the page says so. |
| `note` | Its hours or its rules, a message of the application's own catalogue or plain text of at most 500 characters. |
| `link` | The `https` address of the page that presents it. |

Read the rules of a place before you propose it, and repeat them in its `note`. The zone of the example, in Québec City,
is open day and night and takes 10 minutes of parking, but [the city](https://www.ville.quebec.qc.ca/citoyens/police/intervention/services/zone-rencontre-neutre.aspx)
says that it is not watched at all times (read on December 24, 2026).
