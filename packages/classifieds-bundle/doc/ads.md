# Ads

The examples use the public services of the bundle: `Ads`, `AdPhotos`, `AdBoard`, `AdResponses` and `AdSchema`. Each
takes the member signed in as a `MemberId`, and refuses what is not theirs with `UnknownAd` or `UnknownResponse`, as if
it did not exist. The methods for moderators check no right: the application does, before it calls them.

## Writing an ad

`AdContent` holds what the author writes, as in the [README](../README.md#quick-start). `Ads::draft()` keeps it for its
author, and `Ads::submit()` publishes it, or sends it to a moderator when the site reads ads before they are published.

- The price is `Price::amount()`, `Price::free()`, `Price::swap()` or `Price::unstated()`.
- The place is an area, which everyone reads, with an exact place, which only accepted members read:
  `Location::area('Rosemont', '12 Example Street')`. `Location::online()` is for what is only sent by mail.
- The fields are those of the category: a list of keys for a choice, a whole number, or a boolean.

A value refused throws `InvalidAd`: its `problem` gives a message of the catalogue `phil_classifieds`, under
`problem.`, and its `field` the field at fault, if any. A title, a place or a minimum age out of bounds throws the
`InvalidListing` of `phil/listings`, for which the catalogue has no message.

## Handover at an event

With `phil/calendar-bundle`, or the application's own [`HandoverEvents`](extension-points.md), an ad may name an event
that is not over, and when its author is there:

```php
use Phil\ClassifiedsBundle\Application\Contract\HandoverEvents;
use Phil\ClassifiedsBundle\Domain\Hours;

$events = $handoverEvents->upcoming(new DateTimeImmutable(), 20); // for the list of the form
$content = new AdContent(
    $title,
    'games',
    $description,
    $price,
    $location,
    ['condition' => ['used']],
    eventId: $events[0]->id,
    eventHours: [new Hours(new DateTimeImmutable('2027-05-08 13:00', $zone), new DateTimeImmutable('2027-05-08 15:00', $zone))],
);
```

An ad takes 1 to 12 stretches of time, within the event and apart from each other. **They are public, like the name of
the event**: the form tells the author so. The ad keeps the event as it was when the author chose it; an event moved or
cancelled later does not change it.

An event of the calendar that repeats is offered on its next date, within a year.

## Public places

A site may propose public places to hand things over, under [`meeting_places`](configuration.md#meeting-places): two
people who do not know each other then meet elsewhere than at home. The author chooses up to 5 of them:

```php
use Phil\ClassifiedsBundle\Domain\Place\MeetingPlaces;

$places = $meetingPlaces->all(); // for the list of the form
$content = new AdContent($title, 'games', $description, $price, $location, ['condition' => ['used']], places: [$places[0]->key]);
```

**The places chosen are public**, unlike the exact place of the ad: the form tells the author so. A place removed from
the configuration no longer shows. When the author edits the ad, a key the site does not propose any more is refused with
the problem `invalid_meeting_place`: fill the form from `classified_places(ad)`, which leaves it out.

Whether or not the ad names one, show the whole list to both members once a response is accepted, beside the reminder of
the common frauds:

```twig
{{ include('@PhilClassifieds/_fraud.html.twig', with_context: false) }}
{{ include('@PhilClassifieds/_places.html.twig', {places: classified_places()}, with_context: false) }}
```

## Photos

```php
$adPhotos->add($id, $author, $file->getPathname(), 'The box, open, with all its pieces');
```

A photo is a JPEG, PNG, WebP or AVIF image of at most 25 million pixels, 16,383 on a side, and always has a text that
says what it shows. `describe()`, `order()` and `remove()` change them; the first is the one lists show. Photos follow the
same delay as the text. Keep `max_pixels` of `phil/media-bundle` at 25 million or more: it shows no image above it.

## The life of an ad

| Method of `Ads` | What it does |
|---|---|
| `edit()` | The author corrects the ad: a draft at any time, a published one for `edit_hours`. `isEditable()` says whether to show the button. |
| `extend()` | Adds `extension_days` to the expiry of an ad published or expired. |
| `relaunch()` | Publishes again, at the top of the lists and open to edits once more. It counts as an extension. |
| `waiting()` | How many members wait for an answer: to say before closing. |
| `close()` | Ends the ad as sold, given, swapped or withdrawn. The waiting responses are declined. |
| `report()` | A member reports the ad; enough reports hide it. |

The page of an ad sold, given or swapped stays for `closed_days`, marked so; that of one withdrawn goes at once.

Where ads are moderated before they are published, an ad edited after its publication, or once expired, goes back to the
moderator: no text is shown unread.

## Moderation

`AdBoard::awaitingReview()` lists what waits, the longest wait first. `Ads::approve()` takes the revision the moderator
read, `$ad->revision()`: an ad edited in the meantime throws `ConcurrentChange` rather than being approved unread.
`reject()` and `remove()` take a `ModerationReason` that its author receives, and `editByTeam()` corrects an ad without
its delay.

## Responses

```php
use Phil\Listings\ResponseId;

$refusal = $adResponses->refusal($ad, $member); // null when the member may respond
$adResponses->respond($id, ResponseId::of('0197f3a5-93d2-7a40-8b0e-6d2c1f7e9a02'), $member);
```

The identifier of a response is new each time: one already taken is refused with `identifier_taken`, and changes nothing.

A response carries no message: it says that the member is interested. The author reads those of an ad with `ofAd()`, then
calls `accept()` or `decline()`. Once accepted, the event `ResponseAccepted` lets the application put both in touch; the
bundle opens no conversation and shares no address. The member may `withdraw()` at any time, and then no longer reads the
exact place.

## Search

```php
$query = $adBoard->read($request->query->all());
$page = $adBoard->search($query, $member, limit: 20, offset: 0);
```

`read()` takes these names from the query string, each optional:

| Name | Value |
|---|---|
| `category` | The key of a category |
| `field[<key>]` | A field of that category: one choice or a list, `4` or `2-6` for a number, `0` or `1` for a flag |
| `price` | `amount`, `free`, `swap` or `unstated`, or a list of them |
| `min`, `max`, `currency` | Decimal amounts, such as `12.50`; other prices are then left out |
| `area` | An area, whatever its case |
| `mail` | `0` to leave out what is only sent by mail |
| `event` | The identifier of an event |
| `q` | Words that are all in the title or the description |

A value refused throws `InvalidQuery`. The ads of suspended members and of members blocked either way are left out.

A search reads the 1,000 most recent ads that the database keeps for it. When there are more, `$page->partial` is true:
show the message `search.partial`, which asks to narrow the search.

## Pages

```twig
{{ include('@PhilClassifieds/_ad.html.twig', {ad: ad, location: location}) }}
```

In a list, read the first photo of all its ads at once, rather than one query for each card:

```twig
{% set covers = classified_covers(page.ads) %}
{% for ad in page.ads %}
    <li>{{ include('@PhilClassifieds/_card.html.twig', {ad: ad, url: path('ad', {id: ad.id}), cover: covers[ad.id] ?? null}) }}</li>
{% endfor %}
```

`location` is `$adBoard->location($ad, $member)`, which holds the exact place only for its author and the accepted
members. The other templates, and the variables they take, are in the [extension points](extension-points.md#templates).

Show `_notice.html.twig` on the form that writes an ad of a category with a warning, and above the list of that
category: `_ad.html.twig` already holds it. The bundle compares no ad with the list of recalls: the members do.

The structured data of a page, null when the page is not public:

```php
use Phil\Url\Url;

$node = $adSchema->node($ad, Url::fromString('https://example.org/ads/0197f3a0'));
```

Print it with `phil/structured-data`. It names neither the author nor the exact place.
