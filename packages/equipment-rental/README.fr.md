<!-- phil-dev source-sha256=d29240f20068fdc1639ee03b379f1fed074bd100f7302faf903d886b0d708365 -->
# phil/equipment-rental

**Location d'équipement sur des ressources de réservation, lisant l'inventaire de la réserve pour louer ce qui est en stock.**

phil/equipment-rental loue ce que contient une réserve : des micros à la douzaine, des projecteurs avec leur numéro de
série, une sonorisation complète en un seul lot. Il dit combien de pièces sont libres pour une période, et quand la
quantité demandée le sera. Il réserve plusieurs équipements tous ensemble ou pas du tout, les remet, les reprend en
partie ou au complet, et garde les pièces abîmées jusqu'à leur réparation. Le temps de nettoyer et de vérifier
l'équipement est retenu après chaque location, et distingué des jours facturés.

Le projecteur d'une salle peut être réservé avec la salle : les accessoires suivent sa réservation quand elle est
déplacée ou annulée. Un dépôt de garantie est retenu par le fournisseur de paiement de l'application, puis paie les
frais de retard et les dommages.

C'est une simple bibliothèque PHP, bâtie sur
[phil/reservation](https://github.com/parler-haut-interagir-librement/reservation), qui compare les réservations, et sur
[phil/stockroom](https://github.com/parler-haut-interagir-librement/stockroom), qui garde les pièces et le journal de
leurs mouvements. Ses magasins sont des ports, avec des adaptateurs en mémoire ; dans une application Symfony,
[phil/equipment-rental-bundle](https://github.com/parler-haut-interagir-librement/equipment-rental-bundle)
les garde dans la base de données et ajoute les pages du comptoir.

## État

| Partie | État |
|---|---|
| `Equipment`, `Kit`, `Accessory`, `EquipmentCatalog` : ce qui est offert | Implémenté et testé |
| `RentalAvailability` : quantités, prochaine période, occupations, calendrier jour par jour | Implémenté et testé |
| `RentalDesk` : retenues, réservations, changements, prolongations, accessoires d'une réservation | Implémenté et testé |
| `RentalCounter` : préparation, remise, retours, bris et pertes | Implémenté et testé |
| `RentalDeposits` : dépôt, frais de retard, dommages | Implémenté et testé |
| Les ports et leurs adaptateurs en mémoire | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, le câblage des services. |
| [Équipement](doc/fr/equipment.md) | Les équipements, les lots, les accessoires, et le nombre de pièces offertes. |
| [Louer](doc/fr/renting.md) | La disponibilité, les retenues, les réservations, les changements, les accessoires d'une salle. |
| [Le comptoir](doc/fr/counter.md) | Préparer, remettre, reprendre, les bris, les pertes, les locations en retard. |
| [Dépôts et frais](doc/fr/deposits.md) | Retenir un dépôt, les frais de retard, les dommages, le règlement. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports qu'une application implémente, les événements, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du paquet, et ceux d'une application qui l'emploie. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/equipment-rental
```

L'exemple emploie aussi `symfony/clock`, pour une horloge arrêtée ; toute horloge PSR-20 convient.

```php
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Memory\{InMemoryAccessories, InMemoryEquipments, InMemoryKits, InMemoryRentals};
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\Selection;
use Phil\Reservation\Interval;
use Phil\Stockroom\Memory\{InMemoryBalances, InMemoryContainers, InMemoryItems, InMemoryJournal};
use Phil\Stockroom\Stockroom;
use Symfony\Component\Clock\MockClock;

$zone = new DateTimeZone('America/Toronto');
$clock = new MockClock('2027-03-01 10:00', $zone);
$stockroom = new Stockroom(new InMemoryContainers(), new InMemoryItems(), new InMemoryBalances(), new InMemoryJournal(), $clock);
$stockroom->addContainer('Shelf A', id: 'shelf-a');
$stockroom->addItem('MIC', 'Microphone', home: 'shelf-a', id: 'mic');
$stockroom->receive('mic', 'shelf-a', 4);

$shop = new RentalShop($zone);
[$equipments, $accessories, $rentals] = [new InMemoryEquipments(), new InMemoryAccessories(), new InMemoryRentals()];
$catalog = new EquipmentCatalog($equipments, new InMemoryKits(), $accessories, $rentals, $stockroom);
$availability = new RentalAvailability($shop, $equipments, $rentals, $stockroom, $clock);
$desk = new RentalDesk($shop, $equipments, $accessories, $rentals, $availability, $clock);
$counter = new RentalCounter($equipments, $rentals, $availability, $stockroom, $clock);

// Two hours to check the microphones after each rental.
$catalog->save(new Equipment('microphones', 'Microphone', ['mic'], turnaroundMinutes: 120));

$evening = new Interval(new DateTimeImmutable('2027-03-05 18:00', $zone), new DateTimeImmutable('2027-03-05 22:00', $zone));
$desk->book(Selection::of('microphones', 2), $evening, 'account-7');

$answer = $availability->answer('microphones', $evening, 3);
$answer->free;        // 2
$answer->next->start; // 2027-03-06 00:00: the rental ends at 22:00, the turnaround at midnight
```

## Prérequis

PHP 8.5 ou une version plus récente, avec `ext-intl` et `ext-mbstring`, qu'exigent `phil/money` et `phil/stockroom`,
`psr/clock`, `psr/event-dispatcher`, `symfony/service-contracts` et `symfony/uid`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
