<!-- phil-dev source-sha256=72715ab304a9502a8a342233dca499392055aaeecd4166a82d2ec4d9195977b7 -->
# Configuration

La configuration du bundle se trouve sous `phil_coupons` :

```yaml
# config/packages/phil_coupons.yaml
phil_coupons:
    enabled: true
    store: doctrine
    connection: default
    link_parameter: coupon
    sender: null
    next_order:
        offer: thank-you
        valid_days: 90
        prefix: MERCI
        length: 10
        send: true
    notifications:
        enabled: true
        route: app_shop
```

| Option | Par défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `store` | `doctrine` | Où sont gardés les offres, les codes et leurs usages : `doctrine`, dans quatre tables, ou `memory`, pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `link_parameter` | `coupon` | Le paramètre de requête d'un lien qui ouvre la boutique avec un code appliqué ; `null` ne lit aucun lien. |
| `sender` | `null` | Le service, un `CouponSender`, qui envoie un code à son destinataire à la place des notifications ; `null` envoie par `phil/notifications-bundle` quand il est inscrit, et n'envoie rien sans lui. |
| `next_order.offer` | `null` | L'offre que donne le coupon de la prochaine commande ; `null` n'en émet aucun. |
| `next_order.valid_days` | `90` | Combien de jours un coupon de prochaine commande reste ouvert, 1 ou plus. |
| `next_order.prefix` | `''` | Lettres et chiffres placés devant son code, jusqu'à 16. |
| `next_order.length` | `10` | Combien de caractères au hasard suivent le préfixe, de 4 à 32, le préfixe et eux 32 au plus. |
| `next_order.send` | `true` | Si le coupon émis à une commande que `phil/commerce-bundle` dit payée est envoyé à son client ; celui d'un invité n'est jamais envoyé. |
| `notifications.enabled` | `true` | Envoie les codes comme notifications de `phil/notifications-bundle`, quand il est inscrit ; `false` le laisse tranquille. |
| `notifications.route` | `null` | La route de la page vers laquelle pointe un code notifié, avec le code dans `link_parameter` ; `null` ne pointe nulle part. |
