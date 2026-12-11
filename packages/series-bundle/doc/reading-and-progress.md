# Reading and progress

## Readings

```php
$reading->markRead($memberId, new Target('lesson', '42'));
```

A member reads a target once: a second call keeps the first reading. The reading counts in every series that holds the
target, and starts each of them for the member when they had not started it. A target that no series holds is refused
with `TargetNotAllowed`: nothing is kept without a reason. When the reading is the last entry of a series the member had
not read, `SeriesFinished` is dispatched for that series, after the reading is saved.

The bundle does not refuse a reading of a locked entry: the application decides what a member may open, with the
progress below and its own rules of access.

## Progress

```php
$progress = $reading->progress($memberId, $series->id());

$progress->percent();     // the share read, from 0 to 100, rounded down
$progress->next;          // the first open entry not read yet, or null
$progress->read;          // how many entries are read
$progress->total;
$progress->isFinished();
$progress->startedAt;     // when the member started, or null

foreach ($progress->entries as $item) {
    $item->state;         // EntryState::Read, Open or Locked
    $item->opensAt;       // when it opens, when that is known
    $item->readAt;
}
```

## How entries open

The date of an entry, when it has one, always applies. On top of it, a series opens its entries one of three ways:

| Way | An entry opens |
|---|---|
| `Unlock::Open` | At its own date, or at once without one. |
| `Unlock::Sequential` | Once the member read the entry before it; the first entry at its own date. |
| `Unlock::Drip` | n − 1 drip intervals after the member started the series, for the entry n. |

A member starts a series with `ReadingTracker::start()`, or by their first reading of one of its entries; a series
started keeps its first day. Before the member starts, only the first entry of a drip is open. The intervals are added
on the calendar: with `P1M`, an entry opens on the same day of each month, and with `P1D`, at the same hour of each day
across a change of clocks, in the time zone of the start date as the store gives it back: UTC with the Doctrine store,
which keeps every instant in UTC.

A locked entry whose date is not known yet — waiting for the entry before it, or for the member to start — has a null
`opensAt`.

## Combining with access rights

The bundle orders and opens; it does not decide who may see a series or what a member paid for. An application that
sells courses checks its own access rights — phil/content-access, for example — before showing an entry, and the state
of the entry in the member's progress after.

## Export and erasure

```php
$privacy->export($memberId); // ['starts' => [...], 'readings' => [...]], dates in ISO 8601
$privacy->forget($memberId); // removes every start and reading, in one transaction
```

The package keeps of a member only the series they started and the targets they read. A member is a stable identifier,
never an email address.

With phil/privacy-bundle installed, `SeriesPrivacy` answers for the module `series` in an access or erasure request,
the data subject being the member: the export lists their starts and readings, the erasure deletes both. A subject that
cannot be a member, such as an email address, has nothing here.

## Followers

With phil/follow-bundle registered, `NotifySeriesFollowers` publishes an activity `entry.added` on the series, subject
`phil_series.series` and the series' identifier, at each `EntryAdded`; follow-bundle then notifies each follower
through phil/notifications-bundle, at the level they chose. The activity takes the identifier `series-entry:` and the
entry's, so an event dispatched twice reaches each follower once. Members follow a series with
`Follows::follow($member, new SubjectReference('phil_series.series', $seriesId))`; `followers.enabled: false` turns the
notice off.
