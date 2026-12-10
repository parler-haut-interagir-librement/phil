<!-- phil-dev source-sha256=b96fa875496fd1e58852db24931d5d0dbdc4d91b884b80f4f05e3c3487512a51 -->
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
        paste: phil_commerce_quick_order.paste
        scan: phil_commerce_quick_order.scan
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
| `rate_limits.paste` | `phil_commerce_quick_order.paste` | Le limiteur de `phil/rate-limit-bundle` que chaque collage, aperçu ou appliqué, consomme, un par ligne ; par défaut celui du bundle, 30 collages de 500 lignes par minute ; `null` ne compte rien. |
| `rate_limits.scan` | `phil_commerce_quick_order.scan` | Le limiteur que chaque lecture consomme ; par défaut celui du bundle, 120 lectures par minute ; `null` ne compte rien. |

Un limiteur nommé dans `rate_limits` demande que `PhilRateLimitBundle` soit enregistré, et doit être l'un de ceux qu'il
déclare : sinon, la construction du conteneur s'arrête. La page d'[installation](installation.md#limites-de-débit) dit
comment régler les limiteurs du bundle.
