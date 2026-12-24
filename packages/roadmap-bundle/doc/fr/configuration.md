<!-- phil-dev source-sha256=113e87756b33dae8d7e425317a1c0a2acfe091700d05b56d52cad7227e6f7dc7 -->
# Configuration

La configuration du bundle se trouve sous `phil_roadmap` :

```yaml
# config/packages/phil_roadmap.yaml
phil_roadmap:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: null
    editors: ['member-1']
    board_editors:
        product: ['member-7']
    sync_idea_statuses: false
    listen_to_ideas: true
    stand_in: deleted-member
    notifications:
        enabled: true
        item_route: app_roadmap_item
```

| Option | Par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les éléments sont gardés : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `policy` | `null` | Le service, un `RoadmapPolicyInterface`, qui décide qui modifie une feuille de route ; à null, les éditeurs ci-dessous. |
| `editors` | `[]` | Les membres qui modifient toutes les feuilles de route quand aucune politique n'est nommée. |
| `board_editors` | `{}` | Les membres qui modifient une feuille de route, par clé de tableau, quand aucune politique n'est nommée. |
| `sync_idea_statuses` | `false` | Donne aux idées liées le statut de leur élément : en cours pour « maintenant », prévue pour « bientôt » et « plus tard », faite une fois livrée. L'éditeur doit modérer les idées du tableau. |
| `listen_to_ideas` | `true` | Recompte un élément quand les appuis de ses idées changent, et suit leurs fusions et suppressions. |
| `stand_in` | `deleted-member` | Le membre à qui reviennent les éléments et les liens d'un compte effacé. |
| `notifications.enabled` | `true` | Avise les auteurs des idées liées de l'état de l'élément, par phil/notifications-bundle, quand ce bundle est enregistré ; voir [Notifications](notifications.md). |
| `notifications.item_route` | `null` | La route de la page d'un élément, avec son `id`, pour le lien des notifications ; aucun lien quand elle est nulle. |

Tout le monde lit une feuille de route ; la politique décide seulement qui la modifie.
