# Deposits and fees

## Terms

```php
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\LateFee;
use Phil\Money\Currency;
use Phil\Money\Money;

$cad = Currency::of('CAD');
$catalog->save(new Equipment(
    'projectors',
    'Projector',
    ['projector-1', 'projector-2'],
    deposit: Money::of(20_000, $cad),
    lateFee: new LateFee(Money::of(2_500, $cad), everyMinutes: 1440, graceMinutes: 60, maximum: Money::of(10_000, $cad)),
));
```

Both are for one piece. The late fee counts each period started since the end of the rental: with an hour of grace, a
projector 50 minutes late costs nothing, and one 26 hours late costs two days. The maximum is per piece.

A rental keeps the terms of the day it was booked. All its amounts are in one currency.

## Holding the deposit

```php
$rental->deposit();             // what its equipments ask for, or null
$deposits->hold($rental->id);   // through the application's DepositHolder
$deposits->record($rental->id, 'cash-2027-118'); // or taken by hand
```

A rental that asks for a deposit does not leave before it is held. Card networks end an authorization after some days:
hold it shortly before the handover rather than when the rental is booked weeks ahead.

A rental cancelled or expired still has its deposit. Listen to `RentalCancelled` and `RentalExpired`, and call
`$deposits->release($event->rental)`, which does nothing when there is none.

## Settling

```php
$rental = $deposits->settle($rental->id, Money::of(4_000, $cad)); // the damages someone decided

$rental->settlement->lateFee;
$rental->settlement->charged;  // taken from the deposit
$rental->settlement->released; // the rest of it
$rental->settlement->due;      // what the deposit does not cover, for the application to bill
```

Settling comes once every piece is back or written off. The amounts are saved before the provider is called: if it
fails, the exception goes through, and calling `settle()` again charges the same amounts, whatever damages are given
the second time.

A lost piece costs its late fee up to the moment it is written off. The library sets no price for a loss or a breakage:
someone looks at the photos and decides.
