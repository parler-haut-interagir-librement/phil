<!-- phil-dev source-sha256=4145795a56c4a2e7d9951eb8b638529d707f8887bdbcba9ab8aa4e0ca51fe97b -->
# Installation

```sh
composer require phil/lodging-bundle
```

La recette Flex inscrit le bundle et écrit `config/packages/phil_lodging.yaml`, son inventaire et ses besoins en
commentaire. Sans Flex, inscrivez le bundle dans `config/bundles.php` :

```php
Phil\LodgingBundle\PhilLodgingBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente et
Doctrine DBAL 4.6 ou une version plus récente.

## Les tables

Le stockage `doctrine`, par défaut, garde tout dans trois tables de la connexion `default`, sous le préfixe
`phil_lodging_` :

| Table | Une ligne par | Colonnes |
|---|---|---|
| `phil_lodging_event` | événement ouvert à l'hébergement | `id`, `ends_on` |
| `phil_lodging_stay` | invité et événement | `event`, `guest`, `arrival`, `departure`, `needs`, `roommates`, `preferences` |
| `phil_lodging_bed` | invité et événement avec un lit | `event`, `guest`, `room`, `bed`, `arrival`, `departure` |

Les dates sont gardées en dates, sans heure. Les besoins sont leurs codes joints par des virgules ; les colocataires
et les chambres préférées, des listes en JSON. Un séjour et un lit ont pour clé l'événement et l'invité, et sont
indexés par invité pour les demandes de phil/privacy-bundle. Sur MySQL et MariaDB, les identifiants prennent la
collation `utf8mb4_bin`, pour que `Guest-7` et `guest-7` restent deux invités.

Avec doctrine/orm installé, `LodgingSchemaListener` ajoute les tables au schéma que l'ORM génère pour leur connexion :
`doctrine:migrations:diff` écrit la migration qui les crée. Sans lui, créez-les à partir de `LodgingTables::configure()`.
Le rôle de l'application a besoin de `SELECT`, `INSERT`, `UPDATE` et `DELETE` sur les trois tables.

## L'inventaire des chambres

Les chambres et leurs lits appartiennent à l'application : implémentez `RoomInventory` et nommez le service dans
`phil_lodging.inventory`. Une chambre a un identifiant, un libellé, ses lits et les caractéristiques qu'elle offre ; un
bloc liste les chambres qu'un hôtel réserve pour l'événement jusqu'à une date de libération.

```php
use Phil\LodgingBundle\Application\Contract\RoomInventory;
use Phil\LodgingBundle\Domain\BedKind;
use Phil\LodgingBundle\Domain\RoomFeature;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomBlock;

final readonly class CampRooms implements RoomInventory
{
    public function rooms(string $event): array
    {
        return [
            new Room('cabin-1', 'Cabin 1', [new Bed('low', BedKind::LowerBunk), new Bed('up', BedKind::UpperBunk)], [RoomFeature::GroundFloor]),
            new Room('hotel-12', 'Hotel, room 12', [new Bed('b1', BedKind::Double)], [RoomFeature::PrivateBathroom, RoomFeature::StepFree]),
        ];
    }

    public function blocks(string $event): array
    {
        return [new RoomBlock('hotel', ['hotel-12'], releaseOn: '2027-05-01')];
    }
}
```

L'ordre des chambres est celui dans lequel le planificateur les préfère quand un invité n'en a nommé aucune.
