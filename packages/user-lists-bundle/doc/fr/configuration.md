<!-- phil-dev source-sha256=ef1a58a4d41a447fd229101c7ead79e348119c85f0e5e22a0073bc68d5f77aaf -->
# Configuration

La configuration du bundle vit sous `phil_user_lists` :

```yaml
# config/packages/phil_user_lists.yaml
phil_user_lists:
    store: doctrine
    connection: default
    table: phil_user_list
    membership:
        rules: [default]
        followed_members: null
        policy: null
    pages:
        enabled: true
        layout: 'base.html.twig'
        current_member: null
        directory: App\Lists\Members
        feed: App\Lists\PostsOfLists
        per_page: 50
    privacy: true
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Inscrit les services du bundle ; `false` n'en inscrit aucun. |
| `store` | `doctrine` | Où les listes sont gardées : `doctrine`, ou `memory` pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `table` | `phil_user_list` | La table des listes ; les autres prennent son nom suivi de `_member` et `_owner`. Jusqu'à 40 lettres minuscules, chiffres ou `_`, sans chiffre en tête. |
| `membership.rules` | `[default]` | Ce qu'un nouveau membre doit passer, chaque règle : `default` (`not_blocked` quand phil/user-blocks-bundle est installé, rien sinon), `not_blocked` (personne qui bloque le propriétaire ou qu'il bloque ; une sourdine ou un « ignorer » ne refuse rien), `followed` (seulement les membres que le propriétaire suit). N'importe qui si vide. |
| `membership.followed_members` | `null` | Le service, un `FollowedMembersInterface`, que lit la règle `followed` ; sans lui, la règle arrête la construction. |
| `membership.policy` | `null` | Un service de l'application, un `MembershipPolicyInterface`, qui remplace les règles. |
| `pages.enabled` | `false` | Inscrit [les pages](pages.md) ; leurs routes s'importent à part. |
| `pages.layout` | `@PhilUserLists/layout.html.twig` | Le gabarit qu'étendent les pages, en remplissant ses blocs `title` et `main`. |
| `pages.current_member` | `null` | Le service, un `CurrentMemberInterface`, qui nomme le membre connecté ; si nul, l'identifiant d'utilisateur du jeton de sécurité. |
| `pages.directory` | `null` | Le service, un `MemberDirectoryInterface`, qui donne les noms et les profils ; si nul, les pages montrent des identifiants. |
| `pages.feed` | `null` | Le service, un `ListFeedInterface`, qui lit ce que les membres d'une liste ont publié ; si nul, une liste n'a pas de fil. |
| `pages.per_page` | `50` | Combien de membres, ou d'éléments d'un fil, montre une page : de 1 à 200. |
| `privacy` | `true` | Répond à l'export et à l'effacement de phil/privacy-bundle, s'il est installé, pour le magasin Doctrine. |

Une valeur fautive arrête la construction du conteneur en disant quoi changer.
