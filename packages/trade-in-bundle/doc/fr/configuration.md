<!-- phil-dev source-sha256=096c7f991fa3de8e11c285fb3996b37375f171bdcfc698bff428193a64e41590 -->
# Configuration

La configuration du bundle se trouve sous `phil_trade_in` :

```yaml
# config/packages/phil_trade_in.yaml
phil_trade_in:
    store: doctrine
    connection: default
    credit_bonus_percent: '25'
    quote_validity_days: 14
    identity_required: cash
    stock: App\TradeIn\UsedStock
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `store` | `doctrine` | Où les reprises et la liste de rachat sont gardées : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables ; sur celle de phil/commerce-stored-value-bundle, le crédit et le paiement sont validés ensemble. |
| `credit_bonus_percent` | `'0'` | La part ajoutée au prix en argent quand le vendeur prend un crédit en magasin, un pourcentage décimal de `'0'` à `'100'` d'au plus deux décimales. La majoration est arrondie vers le bas à l'unité mineure. Une valeur hors limites est refusée à la construction du conteneur. |
| `quote_validity_days` | `14` | Les jours, de 0 à 365, pendant lesquels une inspection garde les prix offerts. |
| `identity_required` | `cash` | Quand l'identité du vendeur est vérifiée : `cash`, avant un paiement en argent seulement, ou `always`, avant tout paiement, comme certaines lois sur les commerçants de biens d'occasion l'exigent. L'argent n'est jamais payé sans elle. |
| `stock` | `null` | Le service, un `TradedInStock`, qui entre en stock les articles d'une reprise payée ; aucun n'est appelé tant qu'il n'est pas nommé. |
