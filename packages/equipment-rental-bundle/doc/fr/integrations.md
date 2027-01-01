<!-- phil-dev source-sha256=12fedda41c60a3f827d8167da4a6e39df07a0f063a47b868dee000748edc294a -->
# Intégrations

## Dépôts

Sans `deposit_holder`, le personnel note le dépôt reçu — le numéro d'une enveloppe, d'un chèque — et le rend à la main.
Avec un, un second formulaire retient le montant chez votre fournisseur de paiement :

```php
final readonly class ProviderDeposits implements DepositHolder
{
    public function hold(Rental $rental, Money $amount): string
    {
        // Authorizes the amount without taking it, and gives the reference of the authorization.
    }

    public function charge(Rental $rental, string $reference, Money $amount): void
    {
        // Takes this part of the authorization; the rest goes back to the renter.
    }

    public function release(Rental $rental, string $reference): void
    {
        // Cancels the whole authorization.
    }
}
```

`charge()` et `release()` peuvent être appelées deux fois avec la même référence, après une panne : donnez au fournisseur
une clé d'idempotence. La référence d'un dépôt noté à la main leur parvient aussi.

## Les salles et leurs accessoires

Avec `phil/reservation-bundle`, une salle peut venir avec de l'équipement. Dites lequel :

```php
$catalog->attach('studio', [new Accessory('camera', 2), new Accessory('tripod', 1, required: false)]);
```

Puis réservez les deux, ou rien :

```php
$reservation = $roomRentals->hold('studio', $start, $end, 'card-1042', ['tripod']);
```

Les accessoires sont confirmés et annulés avec la réservation. Déplacez les deux avec `RoomRentals::reschedule()` :
déplacée par `Reservations::reschedule()`, la salle bouge seule. Quand une salle se retrouve sans ses accessoires — sa
retenue a expiré et quelqu'un les a pris —, `AccessoriesMissing` est envoyé et un avertissement est journalisé ; la
réservation tient.
