<!-- phil-dev source-sha256=381532d6314654eb2089d8aea4e804cb0f9cbe129c42e1b2e1ac8cc5f988ef5d -->
# Seuils de production

`ProductionThreshold` est un article fabriqué seulement si assez de commandes arrivent avant une échéance : un tirage à
la demande, une session qui ouvre avec assez d'apprenants, une commande groupée.

```php
use Phil\Milestones\ProductionStatus;
use Phil\Milestones\ProductionThreshold;

$run = new ProductionThreshold('hardcover-run', 100, new DateTimeImmutable('2027-05-01 00:00', $zone));

$run->counts($order->placedAt);           // whether an order counts: strictly before the deadline
$run->status($orders, $clock->now());     // Open, Confirmed or Cancelled
$run->remaining($orders);                 // the orders still missing, 0 once confirmed
```

- L'identifiant de l'article est une lettre ou un chiffre, puis jusqu'à 127 lettres, chiffres, `_`, `.`, `:` ou `-`, ce
  qui convient à une UGS (unité de gestion de stock), à un numéro ou à un UUID.
- Le minimum est de 1 ou plus ; un nombre de commandes négatif est refusé avec `InvalidMilestone`.
- L'échéance est exclue : une commande passée à l'échéance ne compte pas.
- `status()` est `Confirmed` dès que le minimum est atteint, même après l'échéance ; `Open` avant l'échéance sous le
  minimum ; `Cancelled` à partir de l'échéance sous le minimum.

L'application compte les commandes qui comptent, les facture une fois la production confirmée, et les annule ou les
rembourse une fois la production annulée. Les valeurs de `ProductionStatus` sont stables, pour une colonne ou une clé de
traduction.
