# Beds

## Rooms and beds

A `Room` has 1 to 64 beds and the features it offers (`RoomFeature`). A `Bed` has a kind:

| Kind | Sleeps | Note |
|---|---|---|
| `single` | 1 | The default. |
| `double` | 2 | Shared only by guests who asked each other. |
| `lower_bunk` | 1 | |
| `upper_bunk` | 1 | Refused to a guest who declared `no_upper_bunk`. |
| `cot` | 1 | |

Each bed is a resource of phil/reservation, open every night, holding as many guests as it sleeps; the guests already
in it are its bookings.

## A bed given by hand

`Lodging::assign()` gives a guest a bed, in place of the one they had:

```php
$lodging->assign('summer-weekend', 'u-104', 'cabin-1', 'low');
```

`BedBoard` checks the request and gives every reason it is refused, in a `BedUnavailable` that carries the `BedCheck`:

| Refusal | When |
|---|---|
| `need_not_met` | The room lacks a feature the guest needs. |
| `upper_bunk` | The bed is an upper bunk and the guest cannot climb. |
| `occupied` | Another guest is in it on one of the nights, and it sleeps no more; `conflicts` names them. |
| `shared_with_stranger` | A double bed with a guest the two did not both ask for; `conflicts` names them. |

An unknown guest, room or bed is an `InvalidLodging`.

## The plan

`Lodging::plan()` gives a bed to every guest still without one, keeps the beds it gives and returns a `LodgingPlan`:

```php
$plan = $lodging->plan('summer-weekend', Seed::random());

$plan->assignments;   // BedAssignment for each guest placed
$plan->unplaced;      // UnplacedGuest for each guest left out, with the reason
$plan->seed;          // the same seed, stays and rooms give the same plan
```

`LodgingPlanner` builds a problem of phil/assignment and solves it with the minimum-cost assigner, which places as many
guests as can be placed, at the best ranks:

- each room is a slot as large as its free beds; a bed is free when nobody sleeps in it on any night of the guests
  planned;
- guests who asked each other, and the guests linked to them the same way, are one applicant, placed in the same room;
  a request one guest made and the other did not is never honoured. A group larger than the largest room is not
  formed: its guests are planned one by one;
- an applicant's choices are the rooms with free beds enough, every feature its guests need, and as many lower beds as
  its guests who cannot climb: first the rooms named by the most of its guests, then by the lowest sum of the ranks
  they gave, then in the order of the inventory;
- within a room, in guest order, the guests who cannot climb get the lower beds first, and the others the upper bunks
  first.

The plan is careful rather than tight: each guest planned takes a bed of their own, a double bed included, even when
the nights of two guests do not meet. Double beds are shared by hand.

| Reason left out | When |
|---|---|
| `no_room_meets_needs` | No room with free beds enough meets every need of the guest, or of their group. |
| `no_room_left` | Rooms meet the needs, but others took their beds. |
| `no_lower_bed` | The room the guest was placed in has no lower bed left for them. |

A problem past the limits or the work budget of phil/assignment throws its `AssignmentException`.

## Room blocks

A `RoomBlock` lists rooms a hotel holds for the event until its release date. From that date, in the clock's time
zone, `Lodging::releasedRooms()` lists the rooms of the event's blocks nobody was given a bed in, and `plan()` leaves
them out: they went back to the hotel. A room in two blocks is listed once.
