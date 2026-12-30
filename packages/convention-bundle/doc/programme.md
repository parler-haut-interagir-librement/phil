# The programme

`Programme` is the service the application calls: it adds the rooms and the slots, schedules the sessions, signs
people up and reads the seats. Every change runs in one transaction of the store: a refusal leaves the programme as it
was.

## Rooms and slots

```php
$hall = $programme->addRoom('Main hall', tables: 12, venue: $venue->id);
$bar = $programme->addRoom('The bar', tables: 2);
$morning = $programme->addSlot('Saturday morning', new DateTimeImmutable('2027-05-01 09:00', $zone), new DateTimeImmutable('2027-05-01 13:00', $zone));
```

A room holds 1 to 500 tables. Its venue is the identifier of a venue of `phil/calendar-bundle`, for a convention spread
over several buildings; the room's name is the location of its events. A slot ends after it starts, in the time zone
of the dates given: its events are published in that time zone.

A room or a slot is removed once no session uses it: `removeRoom()` and `removeSlot()` refuse otherwise.

## Sessions

```php
$session = $programme->schedule('Dungeon crawl', $morning->id, $hall->id, tables: 2, minSeats: 3, maxSeats: 5, language: 'fr');
```

A session runs at 1 or more tables, each of `minSeats` to `maxSeats` players, at most 100; its language is a BCP 47
tag. The room must have the tables free in the slot: the sessions of the same room count, in the same slot and in
every slot that overlaps it — *Saturday morning* and *Saturday noon* share the tables from 12 h to 13 h, *Saturday
afternoon*, from 13 h, does not. Otherwise `schedule()` throws a `ProgrammeConflict` of reason `RoomFull`, with the
tables left and the sessions that hold the others.

`cancelSession()` removes a session and its sign-ups. If it is published, its event stays in the calendar, marked
cancelled: see [The calendar](#the-calendar).

## Sign-ups

```php
$programme->signUp($session->id, 'member:17', Role::GameMaster);       // the first table without a game master
$programme->signUp($session->id, 'member:42');                          // the table with the fewest players
$programme->signUp($session->id, 'member:43', Role::Player, table: 2);  // table 2, or its waiting list
```

The person is the application's reference — a member's identifier, a badge number —, 1 to 190 bytes, compared exactly;
the bundle keeps nothing else about them.

A **player** who asks for no table is seated at the table with the fewest players, the lowest number first, so that
the tables reach their minimum together. A player who asks for a table is seated there if it has a seat. Otherwise
they go on the **waiting list**, with the table they asked for.

A **game master** runs the table asked for, or the first that has none, and takes no seat. A session whose tables all
have their game master refuses another: `ProgrammeConflict` of reason `NoGameMasterSeat`.

A person signs up once for a session, whatever the role: `AlreadySignedUp` otherwise. And a person holds one seat at
a time: a sign-up in a session whose slot overlaps one where they are seated or run a table is refused with
`PersonBusy`, which names that session. A place on a waiting list holds nobody: a person may wait for one game and
play another at the same time.

## Withdrawing and the waiting list

```php
$seated = $programme->withdraw($signUp->id);
```

When a player leaves a seat, it goes to the first on the waiting list, in the order they signed up, who asked for that
table or for none and is not seated elsewhere at that time. `withdraw()` returns that sign-up, now seated, or null.

A game master who withdraws leaves the table without one: the table stays, its players keep their seats, and another
game master may take it. Given an event dispatcher, `Programme` then tells the application with a `GameMasterWithdrew`
— the session, the table, the game master and the players seated at it —, so that it warns them; the organisers may
also cancel the session. Nothing is cancelled by itself.

## Paid sessions

```php
$session = $programme->schedule('Dungeon crawl', $morning->id, $hall->id, fee: new Fee(1500, 'CAD'));
$programme->signUp($session->id, 'member:42', order: 'A-1001');
```

A session with a `Fee` — minor units of an ISO 4217 currency, never zero — sells its seats; one without is free. A
player of a paid session signs up through the number of the order that paid the seat, and the sign-up keeps it;
`paidBy($order)` gives the sign-ups of an order. A game master pays nothing, and a free session takes no order:
`InvalidProgramme` otherwise.

With `phil/commerce-bundle` registered, the bundle sells the seats itself:

| Step | What happens |
|---|---|
| The cart | `SessionSellables` resolves the references of type `convention_session`, whose identifier is the session's, to a seat at its fee, under the tax category `commerce.tax_category`. A free session, an unknown one or one whose tables are full is nothing sold. |
| The payment | At `OrderPurchased`, `SessionPurchases` signs the order's customer up to play in each session of the order, through the order — one seat each, whatever the quantity. A guest order signs nobody up. Two buyers of the last seat at once both pay; the second waits on the list. |
| A refund | At `OrderRefunded`, `SessionRefunds` withdraws the seats of the order, in the order they were taken, each only while what is left of the refund covers its whole fee in its currency. A smaller refund keeps every seat. A refund announced again withdraws nothing more. |

A paid seat given up otherwise — withdrawn, or its session cancelled — is told with a `PaidSeatReleased`: the sign-up,
its order, the fee and the `ReleaseReason`. The bundle refunds nothing by itself: phil/commerce-bundle grants a refund
only through a person of the staff, so the application shows them what is owed. A seat withdrawn by the refund of its
order is not told again.

## Events

Given a PSR-14 event dispatcher — `event_dispatcher` when FrameworkBundle registers it —, `Programme` tells, once the
change is committed:

| Event | When |
|---|---|
| `Domain\Event\PaidSeatReleased` | A paid seat, seated or waiting, is withdrawn (`Withdrawn`) or its session cancelled (`SessionCancelled`) |
| `Domain\Event\GameMasterWithdrew` | A game master leaves a table |

A listener that throws keeps no other event from being dispatched: a session cancelled with three paid seats tells all
three, then throws the first failure. The change stays made, and calling it again tells nothing more: a listener that
may fail records the refund owed in a queue that retries, and the seat whose listener failed is refunded by hand.

## Importing a programme

```php
$reader = new TabletopEventsReader(new DateTimeZone('America/Toronto'), 'CAD');
$report = $programmeImport->import($reader->read($page));
```

A reader turns another platform's programme into an `ImportedProgramme`; `ProgrammeImport` merges it into this one. A
session is known by its source — the platform and its own identifier, `tabletop.events:A1B2`. A new one is scheduled in
the room of the same name and the slot of the same start and end; a room missing is added with the tables its imported
sessions need, at most 500, and a slot missing under the platform's name for it, or its times. A session imported
before is never overwritten: the organisers may have changed it here, and people may have signed up. The
`ImportReport` lists what was `created`, what is `unchanged`, what the platform now gives otherwise (`changed`), what
it no longer gives (`missing`), what the programme refused (`refused`, with the reason) and what the reader left out
(`skipped`). Nothing is removed.

`TabletopEventsReader` reads the events of a convention as the API of [Tabletop.Events](https://tabletop.events/developer/)
gives them: a page `{"result": {"items": [...]}}`, its `result`, or the items of several pages put in one list. The
application fetches the pages itself, within the platform's terms and its rate of about one request a second; the
reader makes no request.

| Field of the event | In the session |
|---|---|
| `id` | The source, `tabletop.events:<id>` |
| `name` | The title |
| `start_date` (UTC) and `duration` (minutes, a day at most) | The slot, in the time zone given |
| `startdaypart_name` | The name of a slot added |
| `room_name`, else `space_name` | The room |
| `spaces_needed` | The tables, 1 by default |
| `max_quantity` | The seats, shared between the tables and rounded up; a table seats 1 to 100 |
| `price` | The fee, in the currency given; a paid event is left out without one |

An event cancelled, not scheduled, without tickets or out of bounds is left out with its reason. A document that is
not such a list, larger than 8 MiB or of more than 5,000 events is refused whole with `InvalidImport`. Warhorn's
programme is not read here: its adapter waits for the platform's leave.

## The frab export

```php
$conference = new FrabConference('GA27', 'Gnome Archiviste 2027', new DateTimeZone('America/Toronto'), version: '2027-04-01');
$xml = $frabExport->xml($conference);
$json = $frabExport->json($conference);
```

`FrabExport` writes the programme as a frab schedule, the format of the Chaos Computer Club's scheduling tool that
schedule apps, Engelsystem and C3VOC read: `schedule.xml`, or its JSON form of the C3VOC schema. It is the bundle's
only export; `phil/schedule-app`, `phil/shifts` and `phil/digital-signage` read it.

Its days begin at midnight in the convention's time zone. Each holds the rooms in use that day, by name, and their
sessions, by start: the session's identifier as `guid`, a number derived from it as `id`, the start, the duration of
its slot, its room, its title, its language, and the `type` of the `FrabConference`, `game` by default. A slot of more
than a day is written as it is, though most readers refuse it.

The seats, the players and the fees are never published. A session's game masters are listed only by the name the
application's `PublicNames` gives them — the option `public_names` —, and left out when it gives none: the bundle keeps
references, not names, and publishes a name only with the person's leave.

## Reading the seats

```php
$seats = $programme->seats($session->id);

foreach ($seats->tables as $table) {
    // $table->number, $table->gameMaster, $table->players, $table->free, $table->playable
}

$seats->waiting;  // the sign-ups waiting, in the order they are served
$seats->free();   // the seats left at all the tables
```

A table is playable once it has its minimum of players. `programmeOf($person)` gives a person's sign-ups by the start
of their slot: their own programme of the convention.

## The calendar

```php
$event = $programmeCalendar->publish($session->id);
```

`ProgrammeCalendar` publishes a session as an event of `phil/calendar-bundle`: its title, the times of its slot in
their time zone, its room's name as the location, the room's venue, its seats as the capacity and the tags of the
configuration. The session keeps the event's identifier, so that publishing it again updates the same event — after a
change of title or of tables. An event removed from the calendar is published anew. `unpublish()` removes the event and
forgets it; the session stays.

A published session that is cancelled keeps its event, marked cancelled: the calendar takes no more attendance for it,
and the iCalendar feeds give the same `UID` with `STATUS:CANCELLED` and a higher `SEQUENCE`. An event that vanished from
a feed could stay in a subscriber's calendar as if the session still ran. The event is marked in the transaction that
removes the session: if the calendar refuses, the session is kept.

The programme no longer knows the event afterwards. To take it off later, keep its identifier — the session's
`calendarEvent` — before cancelling, and give the event to `Calendar::remove()`. To remove it at once, for a session
published by mistake, call `unpublish()` before `cancelSession()`.

`draftOf()` gives the calendar's `EventDraft` of a session without saving anything, for an application that fills the
rest — a description, an image — before it schedules the event itself.

## Several people at once

The store runs each change in a transaction, but two sign-ups for the last seat at the same moment can both read it
free on a database that does not lock what it reads. `Programme` therefore runs each change under locks of
the `LockFactory` of `symfony/lock` that the option `lock_factory` names, `lock.factory` by default, held until its
transaction is committed:

| Change | Locks |
|---|---|
| `schedule()` | the room, then the slot |
| `removeRoom()` | the room |
| `removeSlot()` | the slot |
| `signUp()` | the session, then the person |
| `withdraw()` | the session, then whoever it seats from the waiting list |
| `cancelSession()` | the session |
| An import | the room, then the slot, of each session it schedules |

The second of two sign-ups for the last seat waits for the first, then reads the seat taken and goes on the waiting
list; a person signed up for two games of the same time at once gets one and a `PersonBusy` conflict. The names start
with `phil_convention.`; a person's is a hash of their reference, which the lock store never sees. A slot removed
while a session is being scheduled in it is either removed first, and the session refused as `UnknownItem`, or kept
with the session, and its removal refused.

The store of the factory must be shared by every server that takes sign-ups: a `FlockStore` holds for one machine
only, a `RedisStore` or the database's `DoctrineDbalStore` for all. The bundle refuses to
run without a factory; only a `Programme` you build yourself without one takes no lock.
