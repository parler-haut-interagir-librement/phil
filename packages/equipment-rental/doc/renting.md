# Renting

## The shop

```php
use Phil\EquipmentRental\RentalShop;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\Rule\DurationLimits;

$weekday = [[540, 1020]]; // 9:00 to 17:00, in minutes from midnight
$shop = new RentalShop(
    $zone,
    new WeeklyAvailability([1 => $weekday, 2 => $weekday, 3 => $weekday, 4 => $weekday, 5 => $weekday], $zone),
    [new DurationLimits(60, 14 * 1440)],
);
```

The counter hours apply to the start and to the end of a rental, not to what lies between: equipment collected on Friday
comes back on Monday. The rules are those of `phil/reservation`, or the application's own. A rental never starts in the
past, but for the five minutes it takes to fill in a form at the counter. It lasts 366 days at most.

`WeeklyAvailability` reads 1,000 days at most.

## What is free

```php
$answer = $availability->answer('microphones', $interval, 3);

$answer->isEnough(); // false
$answer->free;       // 2
$answer->next;       // the first span as long with three microphones, or null
```

The next span is looked for from the start asked for, over 90 days by default and 180 at most, on the starts the shop
proposes: every hour, unless its `step` says otherwise. It follows the counter hours and the rules.

| Method | Gives |
|---|---|
| `free($equipment, $interval)` | The pieces free over the whole span |
| `freeKits($kit, $interval)` | The copies of a kit its scarcest part allows |
| `next($selection, $interval)` | The first span when everything selected is free together |
| `check($selection, $interval)` | A `RentalDecision` with every reason of a refusal |

`answer()` counts the pieces only: `free` may be enough while the counter is closed, and `next` is then another span.

## The calendar

```php
foreach ($availability->occupations('projectors', $month) as $occupation) {
    $occupation->kind;     // Preparation, Rented or Turnaround
    $occupation->interval;
    $occupation->quantity;
}

foreach ($availability->days('projectors', $month) as $day) {
    // $day->date, $day->rented, $day->turnaround, $day->free, $day->missing
}
```

The time to put the equipment back in shape is told apart from the rental: show it in another way than by colour alone,
and do not bill it.

An occupation carries the identifier of its rental: keep it for the staff.

## The days billed

```php
use Phil\EquipmentRental\DayCount;
use Phil\Reservation\Interval;

// From Friday at 18:00 to Monday at 9:00.
$weekend = new Interval(new DateTimeImmutable('2027-03-05 18:00', $zone), new DateTimeImmutable('2027-03-08 09:00', $zone));

new RentalShop($zone)->billedDays($weekend);                                      // 4
new RentalShop($zone, dayCount: DayCount::TwentyFourHours)->billedDays($weekend); // 3
new RentalShop($zone)->calendarDays($weekend); // ['2027-03-05', '2027-03-06', '2027-03-07', '2027-03-08']
```

The shop chooses how its days are counted, for all its equipments:

| `DayCount` | Counts |
|---|---|
| `Calendar`, the default | Each day of the calendar the rental touches, its first and its last included |
| `TwentyFourHours` | Each 24 hours started since the start of the rental |

The gap shows even over one night: from 20:00 to 8:00 the next morning, the calendar counts two days, and the periods of
24 hours one. A rental that ends at midnight does not touch the day that begins.

The 24 hours are elapsed time, as for a late fee. When the clocks go back, from Saturday at 10:00 to Sunday at 10:00 is
25 hours, so two days; when they go forward, it is 23 hours, and one day lasts until 11:00. The calendar counts two days
both times.

The library sets no price: the application multiplies by `billedDays()`, or asks its own price list. When a day has a
price of its own, `calendarDays()` gives the dates, whatever the shop's choice. The library does not keep the number of
days: keep the price agreed with the rental, so that another choice later does not change it.

## Booking

```php
use Phil\EquipmentRental\Exception\RentalRefused;

try {
    $rental = $desk->hold($selection, $interval, 'account-7', 'order-42');
} catch (RentalRefused $refused) {
    foreach ($refused->decision->refusals as $refusal) {
        // $refusal->equipment, null when the whole rental is refused
        // $refusal->violation->code and ->parameters, to translate
    }
}

$desk->confirm($rental->id);
```

`hold()` keeps the pieces for the shop's hold time, 30 minutes by default; `book()` books at once. Every equipment is
booked, or none. A hold that expired is still confirmed when its pieces are free.

The violations are those of `phil/reservation`: `ViolationCode::Full` with the pieces `free`, `Quantity` with the `max`
offered, `Unavailable` when the counter is closed. In a Symfony application, `phil/reservation-bundle` has their
messages in English and in French.

The holder is an identifier the application gives, never a name or an e-mail address. The third argument is checked for
its shape only: whether this person may rent, or see this rental, is for the application to decide before it calls the
library.

## Changing

```php
$desk->reschedule($rental->id, $other);                              // another span
$desk->reschedule($rental->id, $interval, Selection::of('chairs', 30)); // other equipments
$desk->cancel($rental->id);
```

A change is checked as a new rental would be, without counting the one it replaces. New equipments come at their terms
of today. When a deposit is held, release it before changing the equipments.

A hold that expired moves as well, but stays expired until `confirm()`.

Once the rental left, only its end changes. The renter keeps it longer if no other rental waits for the pieces still
out, even when a loss or a breakage has left fewer of them since. The counter hours and the rules apply to the new end,
but for those the rental did not follow already: the accessory of a room open in the evening is extended although the
counter is closed. `$availability->extension($rental, $interval)` answers for the pieces alone, without changing
anything.

## The accessories of a room

With `phil/reservation-bundle`, the room is a `BookableResource` and its reservation gives the reference:

```php
$reservation = $reservations->hold($room->id, $start, $end, holder: 'account-7');

try {
    $desk->bookAccessories($room->id, $reservation->id, $reservation->interval(), 'account-7', ['microphones'], hold: true);
} catch (RentalRefused $refused) {
    $reservations->cancel($reservation->id);

    throw $refused;
}
```

Two listeners then make them follow the room:

```php
use Phil\EquipmentRental\RentalDesk;
use Phil\ReservationBundle\Domain\Event\ReservationCancelled;
use Phil\ReservationBundle\Domain\Event\ReservationConfirmed;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class RoomAccessories
{
    public function __construct(
        private RentalDesk $desk,
    ) {
    }

    #[AsEventListener]
    public function confirm(ReservationConfirmed $event): void
    {
        $this->desk->confirmFor($event->reservationId);
    }

    #[AsEventListener]
    public function cancel(ReservationCancelled $event): void
    {
        $this->desk->cancelFor($event->reservationId);
    }
}
```

An expired room needs no listener: the hold of its accessories expires by itself, and `confirmFor()` takes them again
if the room is still confirmed later. Should their pieces be taken by then, it throws `RentalRefused` once the room is
confirmed, for the application to tell its staff: hold the accessories, by the shop's `holdMinutes`, at least as long
as the room.

To move the room, call `rescheduleFor()` first: it throws when an accessory is not free at the new time, and the room
has not moved yet. If the room is then refused, move the accessories back.

```php
use Phil\Reservation\Exception\ReservationException;

$former = $reservation->interval();
$desk->rescheduleFor($reservation->id, $new);

try {
    $reservations->reschedule($reservation->id, $new->start, $new->end);
} catch (ReservationException $exception) { // refused, or expired in the meantime
    $desk->rescheduleFor($reservation->id, $former);

    throw $exception;
}
```

The accessories follow the room's hours, not the counter's. Asked for twice with the same reservation, span and
choice, they are booked once; asked for again without `hold`, those still held are confirmed. Those already handed over
are neither moved nor cancelled: they stay out until the counter takes them back.

## Forgetting

```php
$forgotten = $desk->forget(new DateTimeImmutable('-1 year'));
```

It removes the rentals closed before that moment, 30 days ago at the latest, once their deposit and their late fee are
settled, and gives them back so that the application deletes their photos. The journal of the stockroom keeps its
movements, with the identifier of the rental and the notes: write no personal information in a note.

The library finds no rental by its holder. To show, export or erase what is kept of one person, the application reads
its own table of rentals by that identifier.
