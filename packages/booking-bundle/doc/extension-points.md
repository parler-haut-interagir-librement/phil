# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Charge the fees | Implement `Phil\BookingBundle\Application\Contract\AppointmentCharges` and name the service in `phil_booking.charges` |
| Offer types from somewhere else than the configuration | Register your own `Phil\BookingBundle\Application\AppointmentTypes` service, built with `new AppointmentTypes(...$types)` |
| Plan rooms from your own data | Give `RoomShortage` and `RoomOccupancy` any `Phil\Reservation\Booking` objects: they read nothing else |
| Refuse absences and holidays | Implement `Phil\BookingBundle\Application\Contract\AwayPeriods` and name the service in `phil_booking.away_periods` |
| Take the deposits | Implement `Phil\BookingBundle\Application\Contract\AppointmentDeposits` and name the service in `phil_booking.page.deposits` |
| Know who is signed in on the page | Implement `Phil\BookingBundle\Application\Contract\CurrentHolder` and name the service in `phil_booking.page.holder` |
| React to a booking or a cancellation | Listen to `Phil\BookingBundle\Domain\Event\AppointmentBooked` and `AppointmentCancelled`: identifiers, no personal data |

An `AppointmentCharges` implementation passes `Charge::idempotencyKey()` to its payment provider: a cancellation or a
no-show retried after a failure is charged once. It runs after the reservation is saved: a charge that fails leaves
the cancellation done, and the caller decides whether to retry it or to record the debt.
