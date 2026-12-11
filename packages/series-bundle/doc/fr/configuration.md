<!-- phil-dev source-sha256=37c7c3c35f9142cfa2c3ca2ab0915a564a631b5a9166ee77af430358fce5f4c9 -->
# Configuration

La configuration du bundle se trouve sous `phil_series` :

```yaml
# config/packages/phil_series.yaml
phil_series:
    enabled: true
    store: doctrine
    entity_manager: default
    target_types: [article, lesson, episode]
    followers:
        enabled: true
        subject_type: phil_series.series
```

| Option | Défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les séries sont gardées : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `target_types` | `[]` | Les types de cibles mis en série, chacun de 1 à 64 lettres ASCII minuscules, chiffres, `.`, `_` ou `-`, commençant par une lettre ; tous les types si vide. |
| `followers.enabled` | `true` | Publie une activité sur la série à chaque nouvelle entrée, par phil/follow-bundle, quand ce bundle est enregistré. |
| `followers.subject_type` | `phil_series.series` | Le type de sujet par lequel les membres suivent une série, de 1 à 64 lettres ASCII minuscules, chiffres, `.`, `_` ou `-`, commençant par une lettre. |

Les bornes d'une série sont fixes : 10 000 entrées et 100 saisons au plus, un rythme et un intervalle de compte-gouttes
d'une heure à 366 jours. Le rythme et la façon d'ouvrir les entrées se fixent sur chaque série, comme l'explique
[Séries et entrées](series-and-entries.md).
