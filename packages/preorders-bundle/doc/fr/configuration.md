<!-- phil-dev source-sha256=2fcdc1e7385fed6c14d82ad15f5081856f45fc621e88e445a1f845d6a071ee8b -->
# Configuration

```yaml
# config/packages/phil_preorders.yaml
phil_preorders:
    enabled: true
    store: doctrine
    connection: default
    stock_commitment: on_balance
    notice_period: PT0S
```

| Option | Défaut | Rôle |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle. |
| `store` | `doctrine` | Où sont gardées les sorties et les précommandes : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `stock_commitment` | `on_balance` | Quand une précommande retient son stock : `on_order`, dès qu'elle est passée, ou `on_balance`, une fois payée en entier. |
| `notice_period` | `PT0S` | Le délai entre l'avis de sortie et l'appel du solde, une durée ISO 8601 : `PT0S` au lot suivant, `P1D` un jour plus tard. |

L'acompte ne se configure pas : il est donné avec chaque précommande, sous la forme d'un `Deposit` de
phil/commerce-bundle (`Deposit::none()`, `Deposit::share(2_000)` pour 20 %).
