# Installation

```sh
composer require phil/booking-bundle
```

The Flex recipe registers the bundle, writes `config/packages/phil_booking.yaml`, which turns the [booking page](page.md)
on without a type, and `config/routes/phil_booking.yaml`. Without Flex, register the bundle after
`phil/reservation-bundle` in `config/bundles.php`:

```php
Phil\ReservationBundle\PhilReservationBundle::class => ['all' => true],
Phil\BookingBundle\PhilBookingBundle::class => ['all' => true],
```

The package needs PHP 8.5 or later and Symfony 8.2 or later. Each appointment type names a resource of
`phil/reservation-bundle`: create it first, with its hours, buffers, grid and reminders, then copy its identifier into the
configuration.

The bundle maps four tables, `phil_booking_appointment`, `phil_booking_link`, `phil_booking_proposal` and
`phil_booking_package`: create them with `bin/console doctrine:migrations:diff`. The booking page also needs
TwigBundle and `twig/extra-bundle`, its routes, its assets and two commands [on a schedule](page.md#setting-it-up).
