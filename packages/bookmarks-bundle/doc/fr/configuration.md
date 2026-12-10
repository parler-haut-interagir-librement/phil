<!-- phil-dev source-sha256=4da2a572b448133ca608dd0b46a648165b20dd193795be9ecf8c5f0d38fbf70f -->
# Configuration

La configuration du bundle se trouve sous `phil_bookmarks` :

```yaml
# config/packages/phil_bookmarks.yaml
phil_bookmarks:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: App\Bookmarks\CoursePolicy
    links: App\Bookmarks\CourseLinks
    target_types: [lesson, forum.thread, wiki.page]
    max_bookmarks_per_member: 5000
    max_lists_per_member: 100
```

| Option | Défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les signets sont gardés : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `policy` | `null` | Le service, une `TargetPolicyInterface`, qui dit qui met une cible en signet et qui la voit dans une liste partagée ; à null, `OpenTargetPolicy` ouvre toute cible à tout le monde. |
| `links` | `null` | Le service, une `TargetLinksInterface`, qui mène les adresses d'un fichier de signets aux cibles et inversement ; à null, `LinkTargets` fait d'une adresse `http` ou `https` sa propre cible, du type `link`. |
| `target_types` | `[]` | Les types de cibles que les membres mettent en signet, chacun de 1 à 64 lettres ASCII minuscules, chiffres, `.`, `_` ou `-`, commençant par une lettre ; tous les types si vide. |
| `max_bookmarks_per_member` | `5000` | Le plus de signets qu'un membre garde, de 1 à 100 000. |
| `max_lists_per_member` | `100` | Le plus de listes qu'un membre garde, de 1 à 1 000. |

Remplacez la politique ouverte dès qu'une cible n'est pas publique : sinon, un membre pourrait mettre en signet une cible
qu'il ne peut pas lire, et son libellé paraîtrait dans une liste partagée.

Avec `target_types` et les liens par défaut, ajoutez `link` aux types pour que l'import d'un fichier de signets garde
quelque chose : toute autre adresse est laissée de côté, faute de cible.
