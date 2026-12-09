<!-- phil-dev source-sha256=e5f3dac755e00f543eaab6e55e1178b4ca2fa7db24e854ebcd4052f8213ce374 -->
# Configuration

```yaml
# config/packages/phil_preorders.yaml
phil_preorders:
    enabled: true
    store: doctrine
    connection: default
    stock_commitment: on_balance
```

| Option | Défaut | Rôle |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle. |
| `store` | `doctrine` | Où sont gardées les sorties et les précommandes : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `stock_commitment` | `on_balance` | Quand une précommande retient son stock : `on_order`, dès qu'elle est passée, ou `on_balance`, une fois payée en entier. |

L'acompte ne se configure pas : il est donné avec chaque précommande, sous la forme d'un `Deposit` de
phil/commerce-bundle (`Deposit::none()`, `Deposit::share(2_000)` pour 20 %).
