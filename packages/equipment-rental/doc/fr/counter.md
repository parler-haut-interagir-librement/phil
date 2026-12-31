<!-- phil-dev source-sha256=c3d4ee512e3c2ed2f91e43c5628ac8576dcbdf1e3aa1a39b48194490725e05ab -->
# Le comptoir

## Préparer

```php
foreach ($counter->toPrepare($tomorrow) as $rental) {
    foreach ($counter->preparation($rental->id) as $line) {
        // $line->name, $line->quantity, $line->available, $line->isShort()
        foreach ($line->sources as $holding) {
            // $stockroom->path($holding->place->reference): Warehouse, Shelf B, Crate 3
        }
    }
}
```

Les contenants sont lus dans la réserve tels qu'ils sont maintenant, le lieu d'origine de chaque article en premier.

## Remettre

```php
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\PickedPiece;

$counter->handOver($rental->id, [
    new PickedPiece('projector-2', evidence: new Evidence('Scratch on the lid.', ['photo-118'])),
]);
```

`$picked` nomme les unités lues. Pour un équipement, choisissez toutes ses pièces ou aucune : celles qui ne sont pas
choisies sont prises dans l'ordre des articles de l'équipement, celles encore en remise en état en dernier, jamais
parmi les pièces mises de côté. Chaque pièce
quitte la réserve pour le détenteur que nomme l'identifiant de la location, qui est aussi la référence du mouvement :
`$stockroom->movementsOf($rental->id)` raconte toute l'histoire.

La location doit être confirmée, sa période non terminée, et son dépôt retenu si elle en demande un. Elle peut partir
avant son début si personne d'autre n'a les pièces d'ici là ; dès le début de la préparation, ce n'est plus vérifié.

### Une remise en état pas finie

Des pièces revenues en retard peuvent être dans la réserve avant d'être nettoyées et vérifiées. La remise est alors
refusée, sauf si quelqu'un l'accepte. Prévenez avant le geste :

```php
foreach ($counter->turnaroundPending($rental->id) as $refusal) {
    // $refusal->equipment, $refusal->violation->parameters['free'] pieces ready, all of them at $refusal->readyAt
}

$counter->handOver($rental->id, turnaroundAccepted: true);
```

Donnez aussi à `turnaroundPending()` les pièces choisies à la main : une unité en remise en état est signalée même
quand une autre est prête. Accepter ne lève que la remise en état : des pièces absentes, ou promises à quelqu'un d'autre
avant le début de la location, ne partent toujours pas.

Les photos sont des identifiants que donne l'application, 20 au plus chaque fois : la bibliothèque ne garde aucun
fichier.

## Reprendre

```php
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\PieceCondition;

$counter->takeBack($rental->id, [
    new CountedPiece('chair', 38),
    new CountedPiece('chair', 1, PieceCondition::Damaged, new Evidence('Broken hinge.', ['photo-119'])),
]);
```

Quarante chaises sont parties ; une est encore sortie, et la location avec elle. Comptez-la à son retour, ou radiez-la.

| État | Ce qui se passe |
|---|---|
| `Good` | De retour au lieu d'origine de l'article, ou dans le contenant nommé ; offerte de nouveau après la remise en état |
| `Damaged` | De retour aussi, mais pas offerte : une unité est à réparer, des pièces comptées en quantité sont mises de côté |
| `Lost` | Radiée dans la réserve |

Donnez `seen:`, le nombre de `Rental::$returned` au début du compte, et le même formulaire envoyé deux fois est refusé
plutôt que pris pour le reste.

Un retour hâtif libère les pièces plus tôt, après leur remise en état. Tout ce qui est compté est vérifié avant que la
première pièce bouge.

```php
$counter->writeOff($rental->id, new Evidence('Never came back.')); // all that is still out
```

## En retard

```php
foreach ($counter->overdue() as $rental) {
    // $rental->holder, $rental->interval->end, $rental->outstanding(), $rental->lateFee($clock->now())
}
```

Une location en retard retient ses pièces jusqu'à maintenant : personne ne les loue à cette minute. Pour plus tard, la
bibliothèque compte sur leur retour, puisqu'elle ne peut pas savoir quand il aura lieu ; surveillez les locations en
retard avant de promettre les mêmes pièces pour demain.

Pour rappeler la fin aux locataires, `Phil\Reservation\ReminderSchedule` donne les moments à partir d'un intervalle qui
commence à la fin de la location.
