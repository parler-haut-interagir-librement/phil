<!-- phil-dev source-sha256=95849ad00bcd94cc77c1509b60ac7162184e9e4833f615e89005d2ff2b71eba7 -->
# Équipement

## Un équipement et ses articles

Un équipement est ce que l'on offre sous un même nom. Il est fait d'articles de la réserve qui se remplacent l'un
l'autre :

```php
use Phil\EquipmentRental\Equipment;

$catalog->save(new Equipment('chairs', 'Folding chair', ['chair']));
$catalog->save(new Equipment(
    'projectors',
    'Projector',
    ['projector-1', 'projector-2', 'projector-3'],
    preparationMinutes: 30,
    turnaroundMinutes: 1440,
));
```

`chair` est un article compté en quantité : quarante chaises, sans distinction. Les trois projecteurs sont des unités,
chacune avec son étiquette. La personne qui loue demande un projecteur ; le comptoir choisit lequel à la remise.

Un article appartient à un seul équipement : `EquipmentCatalog::save()` refuse un article qu'un autre équipement a
déjà, ou que la réserve ne connaît pas. Une pièce offerte deux fois serait louée deux fois.

`save()` remplace l'équipement en entier, ses pièces mises de côté comprises. Pour en changer un qui est déjà offert,
prenez `change()` : il relit l'équipement une fois verrouillé, pour qu'une pièce abîmée entre-temps reste de côté.

```php
$catalog->change('chairs', static fn (Equipment $current): Equipment => new Equipment(
    $current->id,
    'Folding chair, black',
    $current->items,
    setAside: $current->setAside,
));
```

## Préparation et remise en état

`preparationMinutes` et `turnaroundMinutes` sont retenues avant et après chaque location : le chargement, le transport,
le nettoyage, une vérification. Elles s'additionnent entre deux locations, comme les marges de `phil/reservation`.
Chacune dure 30 jours au plus. Elles ne sont jamais facturées : voyez [Louer](renting.md#le-calendrier).

## Combien de pièces sont offertes

| Pièces | Offertes |
|---|---|
| Dans les contenants de la réserve | Oui |
| Sorties avec une location | Oui, après leur retour : elles comptent, et la location les retient |
| À un événement, ou prêtées à quelqu'un d'autre | Non |
| D'un article à réparer ou retiré | Non |
| Mises de côté | Non |

Ce compte est celui d'aujourd'hui, pour toutes les dates. Après une perte, il peut manquer une pièce à une location
prévue le mois prochain : le [calendrier](renting.md#le-calendrier) l'indique dans `missing`.

Les pièces mises de côté restent dans la réserve sans être offertes : des pièces de rechange, ou à réparer. Quand des
pièces comptées en quantité reviennent abîmées, le comptoir les met de côté lui-même.

```php
$catalog->setAside('chairs', 2);  // two spare chairs
$catalog->repaired('chairs');     // one is offered again
```

Une unité est plutôt marquée dans la réserve, par `ItemCondition::NeedsRepair` ; une fois réparée,
`$stockroom->setCondition('projector-2', ItemCondition::Usable)` l'offre de nouveau.

## Lots

```php
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\Selection;

$catalog->saveKit(new Kit('sound-system', 'Sound system', [
    new RentalLine('speakers', 2),
    new RentalLine('stands', 2),
    new RentalLine('cables', 4),
]));

$selection = Selection::ofKit($catalog->kit('sound-system'))->with(Selection::of('microphones', 3));
```

Un lot n'a pas de stock à lui. Ses parties sont des équipements comme les autres : une paire de haut-parleurs louée
seule lui manque. Une location garde ce dont le lot était fait à la réservation, pas le lot.

## Accessoires

Un accessoire est un équipement réservé avec quelque chose qui se réserve ailleurs : le projecteur d'une salle, la boîte
d'une table de jeu.

```php
use Phil\EquipmentRental\Accessory;

$catalog->attach($room->id, [
    new Accessory('projectors'),
    new Accessory('microphones', 2, required: false),
]);
```

Un accessoire obligatoire est réservé avec la salle à chaque fois ; les autres sont offerts au choix. Voyez
[Louer](renting.md#les-accessoires-dune-salle).
