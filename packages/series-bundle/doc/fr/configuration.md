<!-- phil-dev source-sha256=9f3e9da1405757205efb4ed5daae10396e2650600d9910d0f794685ae335f62a -->
# Configuration

La configuration du bundle se trouve sous `phil_series` :

```yaml
# config/packages/phil_series.yaml
phil_series:
    enabled: true
    store: doctrine
    entity_manager: default
    target_types: [article, lesson, episode]
```

| Option | Défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les séries sont gardées : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `target_types` | `[]` | Les types de cibles mis en série, chacun de 1 à 64 lettres ASCII minuscules, chiffres, `.`, `_` ou `-`, commençant par une lettre ; tous les types si vide. |

Les bornes d'une série sont fixes : 10 000 entrées et 100 saisons au plus, un rythme et un intervalle de compte-gouttes
d'une heure à 366 jours. Le rythme et la façon d'ouvrir les entrées se fixent sur chaque série, comme l'explique
[Séries et entrées](series-and-entries.md).
