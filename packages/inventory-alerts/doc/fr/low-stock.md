<!-- phil-dev source-sha256=80dfa764b473b21a613d734ff573018d691ade2f75d432505e517c747be6928b -->
# Alertes de stock bas

## Seuils et situations

Chaque UGS (unité de gestion de stock) a un seuil à chaque emplacement où quelqu'un la surveille, donné par
`LowStockThresholds` : le personnel le fixe, ou l'application prend le point de commande. Une UGS que personne ne
surveille à un emplacement n'y est pas lue.

Les unités **disponibles** sont celles en main moins celles réservées. Par rapport au seuil, une UGS est :

| Unités disponibles | Situation |
|---|---|
| au-dessus du seuil | aucune |
| au seuil ou en dessous, au-dessus de 0 | `LowStockSituation::Low` |
| 0 ou moins | `LowStockSituation::Out` |

## Enregistrer les mouvements

L'application remet à `LowStockMonitor::record()` les mouvements qu'elle a écrits — une vente, une réservation, un
décompte, un transfert —, au plus 10 000 par appel. Pour chaque UGS et chaque emplacement, le moniteur lit le niveau
après ces mouvements et compare sa situation à la dernière signalée, que garde `LowStockStateStore`.

```php
use Phil\InventoryAlerts\Stock\StockMovement;

$digests = $monitor->record([
    new StockMovement($movement->id, 'MUG-BLUE', 'store', -3, $movedAt),
]);
```

- Une nouvelle situation — basse, épuisée, ou de nouveau basse — déclenche une alerte. Elle nomme les unités
  disponibles, le seuil et le **mouvement qui l'a déclenchée** : parmi plusieurs mouvements d'une UGS à un
  emplacement dans un même appel, le dernier.
- La même situation n'est **jamais signalée deux fois** : une UGS qui reste basse pendant dix ventes déclenche une
  seule alerte. S'épuiser après avoir été basse est une nouvelle situation.
- Une UGS qui remonte au-dessus de son seuil est oubliée, et elle est donc signalée de nouveau quand elle retombe.

## Sommaires par emplacement

Les alertes sont groupées par emplacement dans un `LowStockDigest`, dans l'ordre des mouvements, et chaque sommaire
est envoyé par `StaffNotifier` : le personnel d'un magasin n'entend parler que du magasin. Si le notificateur lève une
exception, les situations de cet emplacement sont rendues et le mouvement suivant les signale de nouveau.

```php
foreach ($digests as $digest) {
    // $digest->location, $digest->alerts (sku, situation, available, threshold, movement), $digest->movementIds()
}
```

Un notificateur qui confie le sommaire à une file d'attente met l'emplacement et `movementIds()` dans le message ; le
*handler* relit le stock. `$digest->key()` est la même pour les mêmes alertes : une file qui écarte les doublons la prend
comme clé.

## Deux appels en même temps

Deux processus qui enregistrent des mouvements d'une même UGS à un même emplacement envoient un seul sommaire : chaque
situation est changée dans le magasin **avant** l'envoi du sommaire, seulement si elle est encore celle qui a été lue, et
un sommaire ne contient que les alertes changées par son appel. Un appel qui perd un changement relit le stock une fois,
pour qu'une lecture plus ancienne ne cache pas une UGS épuisée depuis.

Un processus tué entre le changement et l'envoi perd ces alertes : l'UGS est signalée de nouveau à son prochain
changement de situation.
