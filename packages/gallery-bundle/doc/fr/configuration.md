<!-- phil-dev source-sha256=921d98d1741fde1efa26ef972b8ff3c314ca4ce38049394aae97e2411f191264 -->
# Configuration

La configuration du bundle se trouve sous `phil_gallery` :

```yaml
# config/packages/phil_gallery.yaml
phil_gallery:
    store: doctrine
    entity_manager: default
    editors: [photo-team]
    members_create_albums: false
    max_photos: 2000
    max_pending: 20
    calendar_member_kind: member
    moderation: true
    stand_in: former-member
```

| Option | Valeur par défaut | Effet |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où sont gardés albums et photos : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `policy` | `null` | Le service, une `GalleryPolicy`, qui décide qui crée, voit et modifie les albums ; `null` pour les éditeurs ci-dessous. |
| `editors` | `[]` | Les membres qui créent et modifient tous les albums, quand aucune politique n'est nommée. |
| `members_create_albums` | `false` | Laisse chaque membre créer des albums, qu'il modifie ensuite, quand aucune politique n'est nommée. |
| `max_photos` | `2000` | Le plus de photos que tient un album, contributions en attente comprises ; 10 000 au plus. |
| `max_pending` | `20` | Le plus de contributions d'un même membre en attente dans un même album. |
| `participants` | `null` | Le service, un `EventParticipants`, qui dit qui a pris part à un événement ; `null` pour les présences de phil/calendar-bundle quand il est activé. |
| `calendar_member_kind` | `member` | Le genre des membres du calendrier que sont les membres de la galerie, pour ces présences. |
| `moderation` | `true` | Confie chaque contribution à phil/moderation-bundle quand il est activé, et ses photos à la file de modération. |
| `stand_in` | `former-member` | Le membre à qui vont les albums d'un compte effacé. |

## La politique de la configuration

Sans `policy`, `ConfiguredGalleryPolicy` décide : les `editors` créent et modifient tous les albums ; le propriétaire
d'un album le modifie ; avec `members_create_albums`, chaque membre crée des albums. Un album `public` est vu de tout le
monde, un album `members` de chaque membre connecté, un album `private` de ses seuls éditeurs. Les albums listés, et
ceux où puise un album intelligent, sont les `public`, et les `members` pour un membre.

Un membre est l'identifiant stable que lui donne l'application — un UUID, un `sub` OIDC —, jamais une adresse courriel.
