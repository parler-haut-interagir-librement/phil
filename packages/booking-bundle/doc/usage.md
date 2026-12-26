# Usage

## Appointment types

A type names the `phil/reservation-bundle` resource its appointments take, the lengths it offers, the step of the
starts it lists and its cancellation policy. The resource keeps its hours, its buffers, the notice a new booking
needs and its grid of starts; the type keeps what the person booking chooses and what a cancellation costs.

```php
use Phil\BookingBundle\Application\AppointmentTypes;
use Phil\BookingBundle\Domain\ValueObject\{AppointmentType, CancellationPolicy};
use Phil\Money\{Currency, Money};

$cad = Currency::of('CAD');
$types = new AppointmentTypes(
    new AppointmentType('consultation', $coach->id, [30, 60], new CancellationPolicy(
        noticeMinutes: 1440,
        lateCancellationFee: Money::of(2500, $cad),
        noShowFee: Money::of(4000, $cad),
    )),
    new AppointmentType('visite', $room->id, [60], new CancellationPolicy(60, reschedulable: false)),
    new AppointmentType('atelier', $room->id, [60], step: 15),
);
```

In a Symfony application the types come from `phil_booking.appointment_types`; see the [configuration](configuration.md).

## Booking

`slots()` lists the free starts of a period for a length the type offers, the first one when none is asked. The
starts go by the type's step from midnight on the resource's clock, or by the length asked when the type has none: a
workshop of 60 minutes on a step of 15 starts at 9:00, 9:15 and 9:30, a consultation of 30 minutes without one at 9:00
and 9:30. A start of the step that is off the resource's own grid is still left out.
`book()` books an appointment at once; `hold()` keeps it for the resource's hold time while it is paid or confirmed,
and `Reservations::confirm()` of `phil/reservation-bundle` books it. Both go through `Reservations`: the resource's
lock, its rules and its conflicts apply, and a start already taken throws `ReservationRefused` with its reasons.

```php
$slots = $appointments->slots('consultation', $from, $until, minutes: 60);
$appointment = $appointments->book('consultation', $slots[0]->start, 60, holder: $user->id());
```

A length the type does not offer, or a start off the type's step, throws `AppointmentRefused` before the resource is
asked anything. The step counts from midnight and need not divide the day.

## Absences and holidays

The service named in `phil_booking.away_periods` implements `AwayPeriods` and returns the periods when a resource is
away. Their starts are not listed, and `book()`, `hold()` and `reschedule()` refuse them; the exception's `away` holds the
period, whose `publicNote`, if any, may be shown.

```php
use Phil\BookingBundle\Application\Contract\AwayPeriods;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\Reservation\Interval;

final readonly class Holidays implements AwayPeriods
{
    public function during(string $resourceId, Interval $period): array
    {
        $closed = new Interval(new DateTimeImmutable('2027-01-01 00:00'), new DateTimeImmutable('2027-01-02 00:00'));

        return $closed->overlaps($period) ? [new AwayPeriod($closed, 'Closed for New Year')] : [];
    }
}
```

## Moving

`reschedule()` moves an appointment to another start, its length kept, while its notice allows: past it, or for a
type that is not moved once booked, it throws `AppointmentRefused`. The resource checks the new start as a new
request, without the appointment itself.

## Cancelling and no-shows

The policy is declared with the type, so that it can be shown before booking, and applied as declared: no fee is
charged that it does not name.

| Event | Fee |
|---|---|
| Cancelled by the holder on time — up to the notice's last second | None |
| Cancelled by the holder past the notice | `lateCancellationFee`, if declared |
| Cancelled by the organiser (`byOrganiser: true`), at any time | None |
| A hold cancelled, at any time | None: nothing was booked |
| `noShow()` once the appointment has started | `noShowFee`, if declared |

`cancel()` and `noShow()` return the `Charge` owed, or `null`, and send it to the `AppointmentCharges` service when
one is configured. A no-show keeps the appointment's units: the time it held is gone. `noShow()` refuses a hold and
an appointment that has not started.

## Room plans

Two calculations read a plan of sessions given as `Phil\Reservation\Booking` objects: an identifier, a span and the
rooms it holds. A session that ends at 14:00 frees its room at 14:00, and a room is taken as ready again at once.

`RoomShortage` compares the interchangeable rooms planned with the sessions held at once. With two rooms, a workshop
from 13:00 to 14:00, another from 13:30 to 14:30 and a third from 13:50 to 14:10, one room is missing from 13:50 to
14:00, and the three workshops are in cause; moved to 14:00, the third one leaves two rooms enough.

```php
use Phil\BookingBundle\Domain\Planning\RoomShortage;

RoomShortage::needed($sessions);           // 3
new RoomShortage(2)->find($sessions);      // [Shortage(13:50–14:00, missing: 1, sessions: [a, b, c])]
```

`RoomOccupancy` gives the time each room is taken, each minute counted once however many engagements share it, with
each engagement's own length beside it. A workshop from 10:00 to 11:00 and a technician from 10:45 to 11:15 in the
same room take it 75 minutes; moved to another room, the technician's 30 minutes count there.

```php
use Phil\BookingBundle\Domain\Planning\RoomOccupancy;

$times = RoomOccupancy::of(['salle-a' => [$workshop, $technician]]);
$times[0]->minutes();     // 75
$times[0]->engagements;   // ['atelier' => 3600, 'technique' => 1800], in seconds
```
