<!-- phil-dev source-sha256=77eb363e3c8a22888b8bae822e70e1a601f5cac605678e33251352d1f8534e2c -->
# Installation

```sh
composer require phil/equipment-rental
```

Le paquet exige PHP 8.5 ou une version plus récente, avec `ext-intl` et `ext-mbstring`.

## Les services

| Service | Reçoit |
|---|---|
| `RentalShop` | Le fuseau horaire, les heures du comptoir, les règles, la durée d'une retenue, le pas entre deux débuts, le compte des jours facturés |
| `EquipmentCatalog` | Les magasins des équipements, des lots, des accessoires et des locations, et le stock |
| `RentalAvailability` | Le `RentalShop`, les magasins des équipements et des locations, le stock, une horloge |
| `RentalDesk` | Le `RentalShop`, trois magasins, `RentalAvailability`, une horloge, un répartiteur d'événements s'il y en a un |
| `RentalCounter` | Deux magasins, `RentalAvailability`, le `Stockroom`, une horloge, un répartiteur d'événements s'il y en a un |
| `RentalDeposits` | Les locations, un `DepositHolder`, une horloge, un répartiteur d'événements s'il y en a un |

`EquipmentCatalog` et `RentalAvailability` lisent seulement le stock, par `Phil\Stockroom\Contract\StockReader`,
qu'implémente `Stockroom`. `RentalCounter` le déplace, et reçoit le `Stockroom` lui-même.

Le paquet fournit ses magasins en mémoire, pour les tests, les scripts et les démonstrations. Une application qui
conserve ses locations prend `phil/equipment-rental-bundle`, ou implémente les quatre magasins de
`Phil\EquipmentRental\Contract` sur sa base de données : voyez les [points d'extension](extension-points.md).

## Dans une application Symfony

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

`Stockroom` et `StockReader` viennent de `phil/stockroom-bundle`, ou des services de l'application. Laissez de côté
`RentalDeposits` et `DepositHolder` si rien ne demande de dépôt.

## Deux tâches à lancer régulièrement

- `RentalDesk::expireHolds()`, toutes les quelques minutes : une retenue dépassée libère déjà ses pièces ; cette tâche
  la marque expirée et envoie l'événement.
- `RentalDesk::forget()`, chaque jour : elle retire les locations fermées et réglées depuis assez longtemps, avec ce
  qu'elles disent de leurs locataires.
