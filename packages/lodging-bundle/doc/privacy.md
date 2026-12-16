# Privacy

A stay is personal data, and its needs may reveal a health condition. The bundle collects only what the intake policy
asks ([Stays](stays.md#the-intake-policy)), shows each reader only their part, and keeps it no longer than the event
needs.

## Two views

| View | Method | Who reads it | What it shows |
|---|---|---|---|
| Rooming list | `Lodging::roomingList()` | Hosts, the hotel, the reception | `RoomingRow`: room, its label, bed, guest, arrival, departure. |
| Coordinator's list | `Lodging::coordinatorList()` | The lodging coordinator | `CoordinatorRow`: the rooming line, the needs the room must meet, whether the guests who asked each other sleep in the same room. |

Neither says why a need is there, nor who asked for whom: `together` is `true` or `false` only for a guest who and
another asked each other, `null` otherwise. Both list the beds in the order of the rooms, then of their beds, then of
the arrivals. Which reader gets which view is the application's call, with its own access rules.

## The purge after the event

`Lodging::purgeEnded()` removes, for every event that ended `purge.after_days` days ago or more — 30 by default —, the
event, the stays of its guests and their beds, and returns the events purged. The day is read in the clock's time
zone. The rooms stay: they are the application's and hold no personal data.

Three ways run it:

- the schedule `phil_lodging`, once `purge.schedule.enabled` is on, sends `PurgeEndedEvents` every period from the
  configured UTC time; `messenger:consume scheduler_phil_lodging` runs it;
- the message `PurgeEndedEvents`, sent by the application, is handled by `PurgeEndedEventsHandler`;
- the command `phil:lodging:purge`, from a cron job.

## Export and erasure

With phil/privacy-bundle installed and the `doctrine` store, `LodgingPrivacy` answers as the module `lodging`. The
data subject is the guest's identifier.

- The export gives, under `stays`, each stay of the guest — event, arrival, departure, needs, the roommates asked,
  the preferred rooms — and the bed given, or `null`. It never says who asked for the guest.
- The erasure removes the guest's stays and beds in every event, and reports `deleted` for the stay and bed tables.
  Running it again finds nothing more and reports the same.
