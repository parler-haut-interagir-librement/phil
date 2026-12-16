# Stays

## What a stay holds

A `Stay` is a guest's lodging request for an event, and nothing more:

| Part | What it is |
|---|---|
| `event`, `guest` | Identifiers: a letter or a digit, then up to 63 letters, digits, `.`, `_` or `-`. A guest is named by the application's opaque identifier, never by a name or an e-mail address. |
| `dates` | The nights, as `StayDates`. |
| `needs` | Needs from the closed list `LodgingNeed`, each once, without a reason. |
| `roommates` | Up to 10 guests the guest would room with. |
| `preferences` | Up to 20 rooms, the most wanted first. |

There is no free-text field: a need typed in words would carry its reason, often a health condition, which the
lodging has no use for. The needs are those the rooms and beds can answer:

| Need | Met by |
|---|---|
| `no_upper_bunk` | A bed that is not an upper bunk. |
| `ground_floor` | A room with the feature `ground_floor`. |
| `step_free` | A room with the feature `step_free`. |
| `private_bathroom` | A room with the feature `private_bathroom`. |
| `quiet` | A room with the feature `quiet`. |

## Nights without an hour

`StayDates::of('2027-06-11', '2027-06-13')` is two nights: the arrival date is the first night, the departure date is
not a night. A stay lasts 1 to 60 nights, and each date is written `YYYY-MM-DD` and exists. Two stays where one leaves
the day the other arrives share no night, so that both guests may have the same bed.

As a phil/reservation interval, a stay runs from midnight UTC of its arrival to midnight UTC of its departure: a night
is a date, and the time zone of the event never moves it.

## The intake policy

`Lodging::register()` takes in a stay only as the `IntakePolicy` allows: the needs the organiser chose to ask, in
`phil_lodging.needs`, and at most `phil_lodging.roommates` roommates. A stay carrying anything else is refused and
nothing is kept. By default no need is asked: collecting what the lodging does not act on is what the Act respecting
the protection of personal information in the private sector (Quebec's Law 25) forbids, in its sections 4 and 5.

`register()` also refuses a stay for an event not open — `Lodging::open()` opens one with its last day — and a
preferred room the event does not have. Registering again replaces the stay; a bed already given that no longer fits
the new nights or needs is given back.

```php
$lodging->open('summer-weekend', endsOn: '2027-06-13');
$lodging->register(new Stay('summer-weekend', 'u-104', StayDates::of('2027-06-11', '2027-06-13'), needs: [LodgingNeed::StepFree]));
$lodging->withdraw('summer-weekend', 'u-104');   // the guest cancels: the stay and the bed go
```

Every refusal is an `InvalidLodging`, whose message says what is wrong, never whose data it is.
