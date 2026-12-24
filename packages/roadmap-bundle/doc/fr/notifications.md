<!-- phil-dev source-sha256=c5de2b91baa95d9d84dd0f6bf6efc3f237c5a8e04e7e40e7195d36cb7be828e9 -->
# Notifications

Avec phil/notifications-bundle enregistré, le bundle avise les auteurs des idées liées à un élément de l'état de
celui-ci. `NotifyIdeaAuthors` écoute les événements de la feuille de route et envoie une notification par changement,
à chaque auteur une fois, quel que soit le nombre de ses idées que l'élément porte :

| Type | Envoyé quand | Données | Canaux |
|---|---|---|---|
| `phil_roadmap.idea_linked` | Un éditeur lie l'idée de l'auteur à un élément. | `idea` | site, courriel |
| `phil_roadmap.item_moved` | L'élément passe à une autre colonne. | `from`, `to` : `now`, `next` ou `later` | site, importance basse |
| `phil_roadmap.item_shipped` | L'élément est livré. | aucune | site, courriel |
| `phil_roadmap.item_dropped` | L'élément est abandonné. | aucune | site, courriel |

Le bundle déclare les quatre types à phil/notifications-bundle et fournit leurs titres et leurs corps en anglais et en
français dans son domaine `phil_notifications` ; l'application les remplace, ou les canaux de chaque type, dans sa
propre configuration. Chaque membre garde les choix que lui donne phil/notifications-bundle.

La notification porte sur l'élément : son sujet est `phil_roadmap.item`, que `RoadmapItemSubjects` nomme par le titre
de l'élément, avec l'adresse absolue de sa page quand `notifications.item_route` nomme la route de cette page, qui
prend l'`id` de l'élément.

Personne n'est avisé :

- pour un élément sans idée ;
- pour une idée que le magasin ne garde plus ;
- quand l'auteur est le remplaçant des comptes effacés de phil/ideas-bundle, `deleted-member` ;
- quand l'identifiant de l'auteur est de ceux qu'une notification ne peut porter : plus de 190 caractères, ou autre
  chose qu'une lettre ASCII, un chiffre, `_`, `.`, `:` ou `-`. Les autres auteurs sont avisés, et la feuille de route
  change tout de même.

L'éditeur qui a fait le changement n'est pas nommé : les événements de la feuille de route ne portent que des
identifiants d'éléments et d'idées.

## Les désactiver

```yaml
phil_roadmap:
    notifications:
        enabled: false
```

Les événements restent : une application qui avise les auteurs à sa façon écoute `IdeaLinked`, `ItemMoved`,
`ItemShipped` et `ItemDropped`. Les partisans des idées ne sont pas avisés par le bundle, puisque phil/ideas-bundle ne
liste pas qui appuie une idée ; `ItemShipped` nomme les idées pour que l'application le fasse.
