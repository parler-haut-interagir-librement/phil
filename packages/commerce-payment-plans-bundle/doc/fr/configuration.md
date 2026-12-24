<!-- phil-dev source-sha256=51a888a73d153a70173338f652fa0f569efffe4a4c89f186eef7d66e66190c2c -->
# Configuration

La configuration du bundle se trouve sous `phil_commerce_payment_plans` :

```yaml
# config/packages/phil_commerce_payment_plans.yaml
phil_commerce_payment_plans:
    enabled: true
    store: doctrine
    connection: default
    plans:
        three_months:
            instalments: 3
            interval: P1M
            currency: CAD
            minimum: '150.00'
            deadline: '2027-06-30'
            grace_days: 7
        fortnightly:
            instalments: 4
            interval: P2W
            currency: CAD
            minimum: '60.00'
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les plans sont gardés : `doctrine`, dans deux tables par DBAL, ou `memory`, pour les tests. |
| `connection` | `default` | La connexion DBAL des tables. |
| `plans` | aucune | Les conditions offertes à la caisse, par nom : lettres minuscules, chiffres, `_` et `-`. |

Chaque condition :

| Option | Valeur par défaut | Effet |
|---|---|---|
| `instalments` | requise | Combien de versements, de 2 à 24, le premier payé à la caisse. |
| `interval` | `P1M` | Le temps entre deux versements : une seule unité ISO 8601 de jours, de semaines, de mois ou d'années, comme `P1M` ou `P2W`. Un plan s'étend sur dix ans au plus. |
| `currency` | requise | Le code ISO 4217 des commandes auxquelles le plan est offert. |
| `minimum` | `0` | Le plus petit total de commande auquel le plan est offert, taxes et livraison comprises, en décimal. |
| `deadline` | aucune | Le plus tard qu'un versement puisse tomber. Une date seule est la fin de ce jour. À son approche, moins de versements sont offerts ; quand moins de deux y tiennent, le plan n'est plus offert. |
| `grace_days` | `7` | Combien de jours, de 0 à 60, après son échéance un versement refusé peut encore être payé avant que le plan tombe en défaut. |

Des conditions mal configurées — un intervalle en heures, un minimum qui n'est pas un montant, une date butoir qui
n'est pas une date — empêchent le conteneur de se construire. Un changement des conditions ne touche que les commandes
passées après lui : un plan garde l'échéancier et le délai de correction de son ouverture.
