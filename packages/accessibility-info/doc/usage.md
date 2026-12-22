# Usage

## Describing a place

`AccessibilityInfo::of()` takes the subject (a venue or an event), a name and the wheelchair summary; every other piece
is a named argument or a `with…()` change. Each change returns new information and goes through the same rules.

```php
use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Availability;
use Phil\AccessibilityInfo\Entrance;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\FireAlarm;
use Phil\AccessibilityInfo\Level;
use Phil\AccessibilityInfo\Offer;
use Phil\AccessibilityInfo\Photo;
use Phil\AccessibilityInfo\Subject;
use Phil\AccessibilityInfo\Toilet;

$info = AccessibilityInfo::of(Subject::Venue, 'Centre des congrès', Level::Yes)
    ->withLayout("Two halls on the ground floor.\nRooms 201 to 210 upstairs.", 'maps/centre.pdf')
    ->withPhoto(Photo::of('photos/entrance.jpg', 'The main doors, level with the sidewalk, with a push button on the right.'))
    ->withEntrance(Entrance::of('main', 'Main entrance, rue Saint-Denis', main: true, doorWidthMm: 900, automaticDoor: true))
    ->withEntrance(Entrance::of('dock', 'Loading dock', steps: 3, stepHeightMm: 180, doorWidthMm: 1200))
    ->withToilet(Toilet::of('wc-1', 'Hall A, beside the cloakroom', wheelchair: true, doorWidthMm: 950, grabBars: true))
    ->withOffer(Offer::of(Feature::QuebecSignLanguage, Availability::OnRequest, 'Ask the accessibility desk', 14))
    ->withEmergency('Step-free exits at each end of both halls.', [FireAlarm::Audible, FireAlarm::Visual], 'Two elevators beside the main entrance.');
```

Measurements are in millimetres, from 1 to 10 000. An entrance counts the steps without a ramp or a lift beside them;
`stepFreeEntrances()` gives those without any. The wheelchair summary uses OpenStreetMap's values, so that it can be
copied to a map as `wheelchair=yes|limited|no`.

An entrance, a toilet and a disruption are replaced by their id, a photo by its reference and an offer by its feature;
`withoutEntrance()`, `withoutToilet()`, `withoutPhoto()`, `withoutOffer()` and `withoutDisruption()` remove one and
throw `UnknownEntry` when it is not there.

## Finding what is still to publish

```php
foreach ($info->gaps() as $gap) {
    printf("%s: %s\n", $gap->reference(), $gap->value); // "13.2 a) i: map"
}

$info->isComplete(); // true once no gap is left
```

Each `Gap` is a piece CAN-ASC-5.2.1:2026 asks a service provider to publish, with the clause and the subclause that ask
for it; the [standard page](standard.md) lists them. The support persons count as published only when they come in at no
charge and without proof of need, as clause 14 requires.

## Announcing a disruption

```php
use Phil\AccessibilityInfo\Disruption;

$info = $info->withDisruption(Disruption::of(
    'lift-2',
    'Elevator to the second floor',
    new DateTimeImmutable('2026-07-11T08:00:00-04:00'),
    new DateTimeImmutable('2026-07-11T17:00:00-04:00'),
    'Workshops of the second floor move to room 104.',
    '514-555-0100, accessibility desk',
));

$info->currentDisruptions(new DateTimeImmutable()); // under way or announced, not yet over, the soonest first
```

The estimated end, the alternatives and the contact are required, since clause 11 asks for each of them. Announce a
disruption as early as it is known: a notice may be added before it starts.

## Answering a visitor's needs

```php
foreach ($info->answer(Feature::QuebecSignLanguage, Feature::QuietRoom) as $answer) {
    $answer->isOffered();      // whether the place offers it
    $answer->needsArranging(); // offered on request: to arrange with the contact, at no cost
    $answer->offer?->noticeDays;
}
```

The needs a visitor names are their own data. The library does not keep them: the application asks for them, answers,
and keeps them only as long as the visit requires.

## Publishing

`View\SchemaOrg::amenityFeatures()` gives the offers, an accessible toilet and a plain yes or no for wheelchairs as
schema.org `LocationFeatureSpecification` values, for the `amenityFeature` of a `Place` in JSON-LD. A limited
wheelchair access is left out, since the value is only true or false: publish the measurements in the page instead.
The labels are in English; translate the page itself from the `Feature` values.

## Storing the information

```php
use Phil\AccessibilityInfo\Format\AccessibilityInfoJson;

$json = AccessibilityInfoJson::encode($info);
$info = AccessibilityInfoJson::decode($json);
```

The stored form is strict: an unknown key, a wrong type or a broken rule is refused with `InvalidAccessibilityInfo`,
which names the place, such as `entrances[1].steps`. A missing piece is not written, and reads back missing.
