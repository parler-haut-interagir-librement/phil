<!-- phil-dev source-sha256=9020d1d4a03f399a11de89ebfa3675fcef0c8e224c64ee472dc43f439252c790 -->
# Configuration

La configuration du bundle vit sous `phil_commerce_quick_order` :

```yaml
# config/packages/phil_commerce_quick_order.yaml
phil_commerce_quick_order:
    store: doctrine
    connection: default
    max_lines: 500
    max_bytes: 65536
    max_lists: 100
    rate_limits:
        paste: quick_order_paste
        scan: quick_order_scan
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les listes d'achat sont gardées : `doctrine`, ou `memory` pour les tests, vidé entre les requêtes. |
| `connection` | `default` | La connexion Doctrine DBAL de la table. |
| `code_lookup` | `null` | Un service qui implémente `CodeLookup`, à la place des produits du catalogue. |
| `gtin_index` | `null` | Un service qui implémente `GtinIndex`, par lequel la recherche du catalogue trouve les GTIN et les ISBN ; par défaut le service `GtinIndex`, que déclare `phil/commerce-catalog-bundle` ; sans l'un ni l'autre, seuls les SKU sont trouvés. |
| `max_lines` | `500` | Le plus de lignes qu'un collage contient, de 1 à 500 ; un collage plus long est refusé en entier. |
| `max_bytes` | `65536` | Le collage le plus long, de 1 024 à 1 048 576 octets ; un collage plus long est refusé en entier. |
| `max_lists` | `100` | Le plus de listes d'achat qu'un propriétaire garde, de 1 à 1 000. |
| `rate_limits.paste` | `null` | Le limiteur de `phil/rate-limit-bundle` que chaque collage, aperçu ou appliqué, consomme ; `null` ne compte rien. |
| `rate_limits.scan` | `null` | Le limiteur que chaque lecture consomme ; `null` ne compte rien. |

Un limiteur nommé dans `rate_limits` demande que `PhilRateLimitBundle` soit enregistré, et doit être l'un de ceux qu'il
déclare : sinon, la construction du conteneur s'arrête.
