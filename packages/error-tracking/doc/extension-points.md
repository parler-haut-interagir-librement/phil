# Extension points

The library has three ports, all interfaces of `Phil\ErrorTracking\Contract`. Their adapters belong to the
application; `phil/error-tracking-bundle` ships one of each.

## `ErrorStore`

Where the groups and their events are kept.

```php
interface ErrorStore
{
    public function find(string $fingerprint): ?ErrorGroup;

    public function save(ErrorGroup $group, ?ErrorEvent $event = null): void;

    public function addEvent(ErrorGroup $group, ErrorEvent $event): bool;

    public function saveStatus(ErrorGroup $group): void;
}
```

- `find()` answers `null` for a fingerprint never seen.
- `save()` writes the whole group, created or replaced, and keeps the event with it when one is given. The tracker
  calls it for the first event of a group. A store may keep a bounded number of events per group, dropping the oldest.
- `addEvent()` counts one more event of a known group and keeps it. It adds one to the count the store holds, moves the
  last instant and release seen, and leaves the status alone — unless the event brings the group back, which
  `ErrorGroup::regressesOn()` tells, and the group is still resolved in the store: it then regresses, and the method
  answers `true`. Of two events that race, one only gets `true`, and one alert leaves.
- `saveStatus()` writes the status and the release the group was resolved on, and nothing else. An administration page
  calls it when it resolves, ignores or reopens a group.
- Everything a store receives has gone through the scrubber. `ErrorEvent::toArray()` gives the plain values to write
  and `ErrorEvent::fromArray()` reads them back.
- A capture and an administration page may read the same group at once. Each writes its own columns, in a statement
  that starts from what the store holds: a group resolved during a capture stays resolved.

## `CaptureThrottle`

Bounds the events of a key — the fingerprint — in a span of time: see
[Sampling and throttling](sampling-and-throttling.md).

## `GroupAlerter`

Hears of a first event and of a regression, with the group as it was saved:

```php
interface GroupAlerter
{
    public function alert(ErrorGroup $group, Occurrence $occurrence): void;
}
```

An alerter that sends a chat message or an e-mail does well to queue it rather than send it in the request that failed.
It names the group by its title, its culprit and its fingerprint; the event itself, even scrubbed, stays in the store.
