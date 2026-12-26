<!-- phil-dev source-sha256=bac8f537677608fcce3a0bba6788cd5be1d66f7454f1c146a9b831ec9bb491be -->
# Configuration

```yaml
# config/packages/phil_preorders.yaml
phil_preorders:
    enabled: true
    store: doctrine
    connection: default
    stock_commitment: on_balance
    notice_period: P7D
    reminder_interval: P7D
    reminder_lead: P14D
    notice_retry: PT1H
```

| Option | Défaut | Rôle |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle. |
| `store` | `doctrine` | Où sont gardées les sorties et les précommandes : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. C'est celle du gestionnaire d'entités par défaut, qui garde les ventes différées : sur une autre, une précommande et sa vente ne s'écrivent pas ensemble. |
| `stock_commitment` | `on_balance` | Quand une précommande retient son stock : `on_order`, dès qu'elle est passée, ou `on_balance`, une fois payée en entier. |
| `notice_period` | `P7D` | Le délai entre la confirmation de l'avis de sortie et l'appel du solde, une durée ISO 8601 : une semaine par défaut, pour que l'acheteur puisse se retirer avant d'être débité ; `PT0S` au lot suivant. |
| `reminder_interval` | `P7D` | Le temps minimal entre deux rappels du verrouillage à un acheteur, compté depuis la commande, une durée ISO 8601 ; il est positif. |
| `reminder_lead` | `P14D` | Combien de temps avant le verrouillage les rappels commencent, une durée ISO 8601. |
| `notice_retry` | `PT1H` | Combien de temps un avis de sortie, ou une précommande facturée, expirée ou annulée, attend d'être confirmé avant que l'application ne soit avertie de nouveau, une durée ISO 8601 ; elle est positive. |

L'acompte ne se configure pas : il est donné avec chaque précommande, sous la forme d'un `Deposit` de
phil/commerce-bundle (`Deposit::none()`, `Deposit::share(2_000)` pour 20 %).
