<!-- phil-dev source-sha256=f3d55016e7ca28d3f4bf4cdca1ba4448272618873b61bcc5e9ce1e59e04a10a7 -->
# Configuration

La configuration du bundle vit sous `phil_commerce_quick_order` :

```yaml
# config/packages/phil_commerce_quick_order.yaml
phil_commerce_quick_order:
    store: doctrine
    connection: default
    gtin_index: App\Catalogue\GtinIndex
    max_lines: 500
    max_bytes: 65536
    max_lists: 100
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les listes d'achat sont gardées : `doctrine`, ou `memory` pour les tests, vidé entre les requêtes. |
| `connection` | `default` | La connexion Doctrine DBAL de la table. |
| `code_lookup` | `null` | Un service qui implémente `CodeLookup`, à la place des produits du catalogue. |
| `gtin_index` | `null` | Un service qui implémente `GtinIndex`, par lequel la recherche du catalogue trouve les GTIN et les ISBN ; sans lui, seuls les SKU sont trouvés. |
| `max_lines` | `500` | Le plus de lignes qu'un collage contient, de 1 à 500 ; un collage plus long est refusé en entier. |
| `max_bytes` | `65536` | Le collage le plus long, de 1 024 à 1 048 576 octets ; un collage plus long est refusé en entier. |
| `max_lists` | `100` | Le plus de listes d'achat qu'un propriétaire garde, de 1 à 1 000. |
