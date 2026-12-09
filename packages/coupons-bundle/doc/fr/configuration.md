<!-- phil-dev source-sha256=0b74f8fdc74c61815055db10a79854bc162d31e9a5dc3b1c67b53ccb874f85a6 -->
# Configuration

La configuration du bundle se trouve sous `phil_coupons` :

```yaml
# config/packages/phil_coupons.yaml
phil_coupons:
    enabled: true
    store: doctrine
    connection: default
    link_parameter: coupon
    next_order:
        offer: thank-you
        valid_days: 90
        prefix: MERCI
        length: 10
```

| Option | Par défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `store` | `doctrine` | Où sont gardés les offres, les codes et leurs usages : `doctrine`, dans trois tables, ou `memory`, pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `link_parameter` | `coupon` | Le paramètre de requête d'un lien qui ouvre la boutique avec un code appliqué ; `null` ne lit aucun lien. |
| `next_order.offer` | `null` | L'offre que donne le coupon de la prochaine commande ; `null` n'en émet aucun. |
| `next_order.valid_days` | `90` | Combien de jours un coupon de prochaine commande reste ouvert, 1 ou plus. |
| `next_order.prefix` | `''` | Lettres et chiffres placés devant son code, jusqu'à 16. |
| `next_order.length` | `10` | Combien de caractères au hasard suivent le préfixe, de 4 à 32, le préfixe et eux 32 au plus. |
