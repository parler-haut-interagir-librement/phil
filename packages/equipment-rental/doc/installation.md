# Installation

```sh
composer require phil/equipment-rental
```

The package needs PHP 8.5 or later with `ext-intl` and `ext-mbstring`.

## The services

| Service | Takes |
|---|---|
| `RentalShop` | The time zone, the hours of the counter, the rules, the hold time, the step between two starts, how the days are billed |
| `EquipmentCatalog` | The stores of the equipments, the kits, the accessories and the rentals, and the stock |
| `RentalAvailability` | The shop, the stores of the equipments and the rentals, the stock, a clock |
| `RentalDesk` | The shop, three stores, `RentalAvailability`, a clock, an event dispatcher if there is one |
| `RentalCounter` | Two stores, `RentalAvailability`, the `Stockroom`, a clock, an event dispatcher if there is one |
| `RentalDeposits` | The rentals, a `DepositHolder`, a clock, an event dispatcher if there is one |

`EquipmentCatalog` and `RentalAvailability` only read the stock, through `Phil\Stockroom\Contract\StockReader`, which
`Stockroom` implements. `RentalCounter` moves it, and takes the `Stockroom` itself.

The package ships its stores in memory, for tests, scripts and demonstrations. An application that keeps its rentals
takes `phil/equipment-rental-bundle`, or implements the four stores of `Phil\EquipmentRental\Contract` on its database:
see [Extension points](extension-points.md).

## In a Symfony application

```yaml
# config/services.yaml
services:
    _defaults:
        autowire: true

    # The application's own stores and payment provider.
    Phil\EquipmentRental\Contract\Equipments: '@App\Rental\Equipments'
    Phil\EquipmentRental\Contract\Kits: '@App\Rental\Kits'
    Phil\EquipmentRental\Contract\Accessories: '@App\Rental\Accessories'
    Phil\EquipmentRental\Contract\Rentals: '@App\Rental\Rentals'
    Phil\EquipmentRental\Contract\DepositHolder: '@App\Rental\DepositHolder'

    app.rental.timezone:
        class: DateTimeZone
        arguments: ['America/Toronto']

    Phil\EquipmentRental\RentalShop:
        arguments:
            $timezone: '@app.rental.timezone'
            $holdMinutes: 30
            $dayCount: !php/enum Phil\EquipmentRental\DayCount::Calendar

    Phil\EquipmentRental\EquipmentCatalog: ~
    Phil\EquipmentRental\RentalAvailability: ~
    Phil\EquipmentRental\RentalDesk: ~
    Phil\EquipmentRental\RentalCounter: ~
    Phil\EquipmentRental\RentalDeposits: ~
```

`Stockroom` and `StockReader` come from `phil/stockroom-bundle`, or from the application's own services. Leave
`RentalDeposits` and `DepositHolder` out when nothing asks for a deposit.

## Two tasks to run regularly

- `RentalDesk::expireHolds()`, every few minutes: a hold past its time already frees its pieces, and this marks it
  expired and sends the event.
- `RentalDesk::forget()`, every day: it removes the rentals closed and settled long enough ago, with what they say of
  their renters.
