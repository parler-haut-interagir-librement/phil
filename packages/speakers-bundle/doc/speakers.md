# Speakers

The services of this page belong to the organisers: none of them checks who asks. Call them from pages your
application protects.

## A speaker

A speaker is one profile — a name, pronouns, a line, a biography, up to ten links — kept from one event to the next.
They need no account. An address is where their personal link is sent; an account ties them to a member.

```php
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

$ana = $speakers->reuseOrCreate(
    new SpeakerProfile('Ana Lopes', 'she/her', 'Cartographer', 'Draws maps by hand.', [new ProfileLink('Site', 'https://example.org/ana')]),
    'ana@example.org',
);
```

`reuseOrCreate()` gives back the speaker already known under the account or the address, with the profile they have: a
new event never overwrites it, nor their address, nor their account. `create()` refuses an address or an account someone
else has. Tie a speaker found by their address to an account with `contact()`: until then, an export or an erasure asked
for under the account does not find them.

`copyFromAccount()` replaces the profile by the public one of the account in `phil/profiles-bundle`; see
[Extension points](extension-points.md).

`erase()` removes the speaker, their availability, their links, the messages they wrote and their name on their talks.
The talks and their slides stay until `Talks::remove()`.

## An event and its speakers

```php
$events->save('spring-2027', 'Spring Days 2027', 'America/Toronto', $startsAt, $endsAt, editableUntil: $deadline);
$events->invite('spring-2027', $ana->id);
$events->writeBiography('spring-2027', $ana->id, 'Ana draws the map of this year.');
```

The identifier is the application's own: 1 to 64 letters, digits, dots, hyphens and underscores. Speakers change their
talks and their availability until `editableUntil`, the start of the event by default. The biography written for an
event replaces the one of the profile there, and nowhere else.

When two requests save the same event at the same instant, one is refused with `Refusal::EventBusy`, whose sentence asks
to start again. Nothing of it is saved, the other one's values stay, and the entity manager stays open.

```php
$events->withdraw('spring-2027', $ana->id); // their name leaves the talks of this event, and their links close
$events->remove('spring-2027');             // the event goes, with everything it holds
```

`remove()` takes the talks, their slides and files, feedback and messages, the notes of the rooms, the invitations and
their links. The speakers stay, with the other events. Nothing brings an event removed back: export first what you keep.

## Talks

```php
$talk = $talks->create('spring-2027', 'Maps drawn by hand', 'From the coast to the city.', [$ana->id, $ben->id], reference: 'session-42');
$talks->schedule($talk->id, new Interval($from, $until), 'Room B');
$talks->publish($talk->id, true);
$talks->noteRoom('spring-2027', 'Room B', 'The adapter is at the front desk.');
```

Each speaker of a talk is invited to its event first. `reference` is the application's identifier of the session, by
which it finds the attendees. The note of a room is read in the space of the speakers who give a talk there, never on a
public page.

## Availability

A speaker says when they are available, in the time zone of the event: spans, "at no time", or nothing yet. Spans that
overlap or touch are joined, and cut to the event.

```php
$common = $planner->common($talk->id, minutes: 50);

foreach ($common->windows->intervals as $window) {
    echo $window->start->format('D H:i'), ' – ', $window->end->format('H:i'), "\n";
}

$common->unanswered;                // the speakers who have not said: only their other talks are taken out
$planner->conflicts('spring-2027'); // the talks at a time that does not suit a speaker
```

`common()` keeps the times every speaker is available, takes out their other talks at any event, and leaves out what is
too short. `schedule()` refuses a time outside the event and nothing else: an organiser may know better. `conflicts()`
then lists each talk given while a speaker is not available, or gives another one of the event.

## What the public reads

`SpeakerPages::page()` gives the page of a speaker who asked for one: their profile and their published talks at every
event, the most recent first. A speaker opens it themselves in their space, or an organiser with `Speakers::publish()`.

`SpeakerPages::programme()` gives the speakers of published talks, with or without a page, for a programme or a schedule
export:

```php
foreach ($pages->programme([$talk->id])[$talk->id] ?? [] as $speaker) {
    echo $speaker->name; // the public name a frab export puts in "persons"
}
```
