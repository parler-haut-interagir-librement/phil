# Usage

## The programme from a frab schedule

`FrabReader` reads the schedule an event programme exports in the frab format: `readXml()` for `schedule.xml`,
`readJson()` for `schedule.json` (the C3VOC schema), `read()` for either, told apart by its first character.

```php
use Phil\DigitalSignage\Frab\FrabReader;

$programme = new FrabReader()->read($schedule);
```

The programme keeps the conference's title and time zone, its rooms in the schedule's order, and its talks by start.
Each talk takes its identifier from its `guid`, or from its `id` without one; its start from its `date`, an instant
with its offset; its end from its `duration`, `HH:MM` or `HH:MM:SS`; its room from its `room`, or from the room it is
listed under. Its subtitle, track, type, language and persons are kept when they are given.

A schedule comes from another system: it is refused whole, with `InvalidProgramme`, when it is larger than 8 MiB, has
more than 200 rooms or 5,000 events, an event without title, room, date or duration, an event listed twice, more than
50 persons on an event, a talk longer than 24 hours, or a text longer than its bound. An XML schedule with a document
type is refused before it is parsed: no entity is ever declared, expanded or fetched. Read the schedule once, when it
changes, and keep the programme.

`NowAndNext::of()` gives each room its talk under way — the one started last when two overlap — and the next one to
start; `Programme::nextChangeAfter()` the next instant a talk starts or ends.

## Posts and their coverage

A `Post` is a place to staff during a shift: its title, its window, its places, those filled, whether it is critical,
its location, and the names a screen may show.

```php
use Phil\DigitalSignage\Coverage\CoverageBoard;
use Phil\DigitalSignage\Coverage\Post;

$door = new Post('door', 'Door', $from, $until, capacity: 3, filled: 2, critical: true, location: 'Main entrance');

$coverage = CoverageBoard::at($posts, $now, lookAheadMinutes: 60);
$coverage->underWay;   // the posts under way, by start
$coverage->missing;    // those that lack volunteers, under way or about to start, critical first
```

A post is filled, missing volunteers, or critical when it is missing volunteers and marked critical.

From phil/shifts, `RosterPosts` reads each roster as a post: the shift's places, its confirmed volunteers, whether it
is critical. The reserve and the interested fill no place. The names come from `VolunteerNames`, which the
application implements from its members' consent; a volunteer it answers `null` for stays off the screen.

```php
use Phil\DigitalSignage\Shifts\RosterPosts;

$posts = new RosterPosts($volunteerNames)->posts($rosters);
```

## Announcements

```php
use Phil\DigitalSignage\Announcement\Announcement;
use Phil\DigitalSignage\Announcement\Priority;

new Announcement('lunch', 'Lunch is served in the hall', Priority::Normal, $from, $until, ['hall', 'desk']);
new Announcement('fire', 'Leave the building by the nearest exit', Priority::Urgent);
```

An announcement holds 280 characters on one line, and is shown from its start, if it has one, until its end, if it
has one, on the screens it names, or on every screen. `AnnouncementBoard::shownAt()` orders those of a screen: the
urgent ones first, then the most recent. An urgent announcement takes over every screen it targets, even a screen
without the announcements zone.

## A screen and its snapshot

```php
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Screen\ScreenComposer;
use Phil\DigitalSignage\Screen\Zone;

$hall = new Screen('hall', 'Hall', [Zone::Clock, Zone::Programme, Zone::Announcements], [], 'America/Toronto');
$desk = new Screen('desk', 'Volunteers', [Zone::Clock, Zone::MissingShifts, Zone::OnDuty], [], 'America/Toronto', 90);
$roomA = new Screen('room-a', 'Room A', [Zone::Programme, Zone::Clock], ['Room A']);

$composer = new ScreenComposer($clock, $programmeSource, $postSource, $announcementSource);
$snapshot = $composer->compose($hall);
```

A screen's identifier, of lowercase letters, digits and dashes, names its page and its topic. Its zones are drawn in
its order; it follows the rooms it lists, or every room; its clock is in its time zone; it looks for posts to fill up
to 720 minutes ahead, 60 by default.

The composer asks only the sources the screen's zones need, and the announcements for every screen. The snapshot holds
what the screen shows, the instant it was made, its `refreshAt` — the first change it knows of, or five minutes later
— and a `version`, the SHA-256 of what it shows: two snapshots with the same content have the same version.
`toArray()` gives its JSON values, for a data endpoint.

## The page

`ScreenPage::render()` writes the `<main>` of the screen's page, every text escaped, for the application's
full-screen layout.

```php
use Phil\DigitalSignage\Rendering\ScreenPage;
use Phil\DigitalSignage\Rendering\ScreenTexts;

$page = new ScreenPage(new ScreenTexts(
    language: 'fr',
    programme: 'En cours et à suivre',
    lastUpdated: 'Hors ligne — mis à jour à {time}',
    // ...
));

echo $page->render($snapshot, $updates->subscribeUrl($hall));
```

`ScreenTexts` holds the words, in English by default, and the PHP date format of the times, `H:i` by default; the
application passes those of its translator. `language` is a locale, written `fr-CA` or `fr_CA`. Each zone is a
`<section>` with the class `phil-signage-zone--<zone>`; posts carry `phil-signage-post--filled`, `--missing` or
`--critical`. The stylesheet is the application's.

The controller reloads the page when the snapshot is due, never within a second and at least every five minutes, and
when an update announces another version. It ticks the clock every second in the screen's time zone. Once the page
it shows is older than two minutes — the network down, the service worker answering with the last page — it shows
the `lastUpdated` text with the time of that page, and retries after 15 seconds, then 30, up to five minutes.

## Updates

```php
use Phil\DigitalSignage\Mercure\MercureScreenUpdates;
use Phil\DigitalSignage\Screen\ScreenBroadcaster;

$updates = new MercureScreenUpdates($hub, 'https://example.com/screens/{id}');
$broadcaster = new ScreenBroadcaster($composer, $updates);

$broadcaster->broadcast($screens);   // every minute from the scheduler, and after a change
```

`ScreenBroadcaster` composes each screen and tells it only when its version changed since it last told it. The
update is public and carries the version and the refresh time only: the screen reloads its page over HTTP, where the
application's access rules apply. `subscribeUrl()` gives the address in the version of the protocol set for the hub:
`match` for Mercure 1.0, `topic` for a 0.x hub.

## A screen that stops responding

A working screen asks for its page at least every five minutes. `ScreenWatch` keeps when each one last did, and tells
the team when one has been silent for longer than `silentAfterSeconds`, fifteen minutes by default: frozen, turned off
or cut from the network.

```php
use Phil\DigitalSignage\Watch\ScreenWatch;

$watch = new ScreenWatch($clock, $contacts, $alerts, silentAfterSeconds: 900);

$watch->heard($hall);           // in the controller that serves the page to the screen
$watch->alert($screensOn);      // every minute from the scheduler
$watch->contacts($screens);     // for a page of the team: responding, silent or never seen
```

Call `heard()` for the screens' own requests only. A volunteer who opens `/screens/hall` on a phone would otherwise
hide that the screen of the hall is off: give the devices an address of their own, with a secret in it or a session
opened at their installation, and call it there.

Give `alert()` the screens expected to be on: outside opening hours, none. The team is told once for each silence; a
screen that asks again, then stops, is told again. A screen that never asked is `never` in `contacts()`, and is not
told.

The application implements `ScreenContacts` on a table with one row by screen, and `claimAlert()` as one update, so that
two workers never tell the same silence twice:

```sql
UPDATE signage_contact SET alerted_for = last_at
WHERE screen = :screen AND last_at = :since AND (alerted_for IS NULL OR alerted_for <> last_at)
```

The alert is taken before `ScreenAlerts::silent()` is called: send the message through a queue that retries, since an
exception thrown there loses it. The table holds the identifier of the screen and instants, nothing about who looks
at it.
