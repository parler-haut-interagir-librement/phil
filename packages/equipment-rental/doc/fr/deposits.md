<!-- phil-dev source-sha256=78914ed31542548020b97b016ed8accf97c6793f4f97a14baf01c58a71f94b11 -->
# Dépôts et frais

## Les conditions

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

Les deux valent pour une pièce. Les frais de retard comptent chaque période commencée depuis la fin de la location :
avec une heure de grâce, un projecteur en retard de 50 minutes ne coûte rien, et un autre en retard de 26 heures coûte
deux jours. Le maximum vaut pour une pièce.

Une location garde les conditions du jour où elle a été réservée. Tous ses montants sont dans une seule devise.

## Retenir le dépôt

```php
$rental->deposit();             // what its equipments ask for, or null
$deposits->hold($rental->id);   // through the application's DepositHolder
$deposits->record($rental->id, 'cash-2027-118'); // or taken by hand
```

Une location qui demande un dépôt ne part pas avant qu'il soit retenu. Les réseaux de cartes mettent fin à une
autorisation après quelques jours : retenez le dépôt peu avant la remise, plutôt qu'à la réservation des semaines
d'avance.

Une location annulée ou expirée a encore son dépôt. Écoutez `RentalCancelled` et `RentalExpired`, et appelez
`$deposits->release($event->rental)`, qui ne fait rien s'il n'y en a pas.

## Régler

```php
$rental = $deposits->settle($rental->id, Money::of(4_000, $cad)); // the damages someone decided

$rental->settlement->lateFee;
$rental->settlement->charged;  // taken from the deposit
$rental->settlement->released; // the rest of it
$rental->settlement->due;      // what the deposit does not cover, for the application to bill
```

Le règlement vient quand chaque pièce est de retour ou radiée. Les montants sont enregistrés avant l'appel au
fournisseur : s'il échoue, l'exception remonte, et un nouvel appel à `settle()` débite les mêmes montants, quels que
soient les dommages donnés la seconde fois.

Une pièce perdue coûte ses frais de retard jusqu'au moment où elle est radiée. La bibliothèque ne fixe aucun prix pour
une perte ou un bris : une personne regarde les photos et décide.
