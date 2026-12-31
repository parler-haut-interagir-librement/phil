<!-- phil-dev source-sha256=7b39cb5df1b53f5ef489dba0639c697bb536e6d07bab85503b8f87d4aa617a09 -->
# Référence

Les espaces de noms ci-dessous commencent par `Phil\EquipmentRentalBundle\`. Ce qui n'est pas listé ici est interne.

## Services de `phil/equipment-rental`

| Nom | Ce qu'il fait |
|---|---|
| `RentalDesk` | Retient, réserve, confirme, déplace et annule |
| `RentalCounter` | Prépare, remet et reprend |
| `RentalDeposits` | Retient, note, rend et règle |
| `RentalAvailability` | Ce qui est libre, quand, et la prochaine période libre |
| `EquipmentCatalog` | L'équipement, les lots et les accessoires |

## Services du bundle

| Nom | Ce qu'il fait |
|---|---|
| `Application\Contract\RentalDirectory` | Les listes : par personne, par état, à régler, par nom |
| `Application\HolderErasure` | Efface une personne de ses locations |
| `Application\RentalRetention` | Retire les locations gardées assez longtemps |
| `Integration\Reservation\RoomRentals` | Réserve et déplace une salle avec ses accessoires |
| `Infrastructure\Dbal\RentalTables` | Les noms et les définitions des tables, pour une migration |

## Commandes

| Nom | Ce qu'il fait |
|---|---|
| `phil:equipment-rental:schema` | Montre, ou crée avec `--force`, les tables manquantes |
| `phil:equipment-rental:expire-holds` | Marque comme expirées les retenues dont le temps est passé |
| `phil:equipment-rental:forget` | Termine les effacements en attente, et applique la conservation |

## Fonctions Twig

| Nom | Ce qu'il fait |
|---|---|
| `phil_equipment_rental_timezone()` | Le fuseau du comptoir |
| `phil_equipment_rental_renter()` | Le nom d'une personne, ou son identifiant |
| `phil_equipment_rental_errors()` | Les erreurs d'un formulaire, par le champ où chacune mène |

## Routes

- `phil_equipment_rental_counter`
- `phil_equipment_rental_rentals`
- `phil_equipment_rental_new`
- `phil_equipment_rental_rental`
- `phil_equipment_rental_confirm`
- `phil_equipment_rental_cancel`
- `phil_equipment_rental_move`
- `phil_equipment_rental_deposit`
- `phil_equipment_rental_settle`
- `phil_equipment_rental_hand_over`
- `phil_equipment_rental_take_back`
- `phil_equipment_rental_equipments`
- `phil_equipment_rental_new_equipment`
- `phil_equipment_rental_equipment`
- `phil_equipment_rental_set_aside`
- `phil_equipment_rental_calendar`
- `phil_equipment_rental_kits`
- `phil_equipment_rental_new_kit`
- `phil_equipment_rental_kit`
- `phil_equipment_rental_mine`
