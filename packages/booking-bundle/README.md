# phil/booking-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/booking-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/booking-bundle)

**Appointments on phil/reservation-bundle: lengths, cancellation policies, no-show fees and room plans.**

phil/booking-bundle is a Symfony bundle. Its API may still change before 1.0.

An appointment is a reservation of one unit of a resource — a person's time, an office, a game table — kept by
`phil/reservation-bundle`, which checks it against the resource's hours, buffers, notice and grid, locks the resource
while it books, and sends the reminders. This bundle adds what makes it an appointment: the types an application
offers, each with the lengths it allows (a 30- or 60-minute consultation) and a cancellation policy declared, shown
and applied — a notice, a fee for a cancellation that comes later, a fee for a no-show, whether a booked appointment
may be moved. The fees go to the application's commerce side through a port, with an idempotency key, and never when
the organiser cancels. A [booking page](doc/page.md), which other sites may frame, can be turned on.

For whoever plans a convention, two calculations read a plan of sessions: where the interchangeable rooms planned are
not enough, and for how long each room is taken, each minute counted once however many engagements share it.

## Status

| Part | State |
|---|---|
| Appointment types: lengths offered, step of the starts, cancellation policy, read from `phil_booking.appointment_types` | Implemented and tested |
| `Appointments`: free starts, booking, holding, moving before the notice, cancelling, no-shows | Implemented and tested |
| Late-cancellation and no-show fees sent through the `AppointmentCharges` port, never for the organiser | Implemented and tested |
| `RoomShortage`: the stretches when the sessions need more rooms than planned, with the sessions in cause | Implemented and tested |
| `RoomOccupancy`: the time each room is taken, overlaps counted once, with each engagement's own length | Implemented and tested |
| Starts off the type's step refused, and absences through the `AwayPeriods` port | Implemented and tested |
| The booking page, embeddable, with its confirmation, `.ics` file, move and cancellation, without JavaScript, in English and French | Implemented and tested |
| Private links, proposed times, deposits, prepaid sessions, questions of `phil/forms-bundle` | Implemented and tested |
| The storage on MySQL 8.4 and PostgreSQL 17 | Implemented and tested |
| The Flex recipe: the bundle, its configuration with the page on, its routes | Implemented and tested |
| Teams and round robin, bridge to date polls | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Configuration](doc/configuration.md) | Every option, with an example. |
| [Usage](doc/usage.md) | Booking, moving, cancelling and missing an appointment; the fees; room plans. |
| [The booking page](doc/page.md) | The page, its embedding, private links, proposed times, deposits, packages and questions. |
| [Extension points](doc/extension-points.md) | The services to replace, the tags to add to, and when they are stable. |
| [Testing](doc/testing.md) | The bundle's tests, its fuzz target and its mutation bar. |
| [Reference](doc/reference.md) | Every class and service of the bundle. |

## Quick start

```php
// config/bundles.php
Phil\ReservationBundle\PhilReservationBundle::class => ['all' => true],
Phil\BookingBundle\PhilBookingBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_booking.yaml
phil_booking:
    appointment_types:
        consultation:
            resource: '%env(COACH_RESOURCE_ID)%'
            durations: [30, 60]
            cancellation:
                notice: 1440
                late_fee: '25.00'
                no_show_fee: '40.00'
```

```php
use Phil\BookingBundle\Application\Appointments;

$slots = $appointments->slots('consultation', new DateTimeImmutable('2026-12-10 09:00'), new DateTimeImmutable('2026-12-10 17:00'));
$appointment = $appointments->book('consultation', $slots[0]->start, holder: $user->id());
$charge = $appointments->cancel('consultation', $appointment->id); // the late fee, past the notice
```

## Requirements

PHP 8.5 or later and Symfony 8.2 or later, with `phil/reservation-bundle` configured.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
