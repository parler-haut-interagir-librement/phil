<!-- phil-dev source-sha256=27d04e6e0d5eb211ada79d2b984242c57501b4f658f638a3738f1abbedaaa842 -->
# Configuration

Chaque option a une valeur par défaut.

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Éteint tout le bundle. |
| `rules` | `null` | Les règles, au format de `ReputationRules::fromArray()` ; les règles par défaut si null. |
| `store` | `doctrine` | `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL de la table. |
| `table_prefix` | `phil_reputation_` | Le préfixe de la table, `<préfixe>entry`. |
| `subjects` | `null` | Le service `SubjectDirectoryInterface` ; toutes les contributions sont cachées si null. |
| `lock.factory` | `lock.factory` | Le service `LockFactory` ; aucun verrou si null, ou si celui par défaut manque. |
| `lock.ttl` | `30.0` | Secondes que dure un verrou quand son processus meurt. |
| `cache.pool` | `cache.app` | Le cache des totaux ; aucun cache si null, ou si celui par défaut manque. |
| `cache.ttl` | `300` | Secondes qu'un total est gardé au plus, de 1 à 86 400. |
| `pages.enabled` | `false` | Enregistre les contrôleurs et le voteur des pages. |
| `pages.layout` | `@PhilReputation/layout.html.twig` | Le gabarit que les pages prolongent. |
| `pages.current_member` | `null` | Le service `CurrentMemberInterface` ; l'identifiant d'utilisateur si null. |
| `pages.moderator_role` | `ROLE_MODERATOR` | Le rôle qui lit et corrige la réputation des membres. |
| `pages.history` | `50` | Lignes d'historique par page, de 1 à 500. |
| `trust_levels.enabled` | `true` | Relie phil/trust-levels-bundle, s'il est installé. |
| `trust_levels.metric` | `reputation` | Le nom de la mesure dans l'échelle. |
| `moderation.target_type` | `null` | Le type de cible des membres dans phil/moderation-bundle ; aucun signalement si null. |
| `moderation.reason` | `other` | Le motif de ces signalements. |
| `privacy.enabled` | `true` | Répond à phil/privacy-bundle, s'il est installé, pour le stockage Doctrine. |

## Les règles

```yaml
# config/packages/phil_reputation.yaml
phil_reputation:
    rules:
        starting_points: 1
        floor: 1
        daily_cap: 200
        serial_threshold: 5
        timezone: America/Toronto
        kinds:
            helpful: { points: 10 }
            accepted: { points: 15, capped: false }
            translation_reviewed: { points: 5 }
```

Une règle fautive arrête la construction du conteneur. Les points se lisent du grand livre : une limite quotidienne
changée aujourd'hui vaut aussi pour les jours passés ; les points d'une sorte ne valent que pour les nouvelles
reconnaissances. Gardez le fuseau horaire dès que le grand livre a des lignes : chacune est gardée avec son jour.

Nommez une sorte à vous dans le domaine de traduction `phil_reputation`, sous `kind.translation_reviewed` ; sinon la
page montre le nom de la sorte.
