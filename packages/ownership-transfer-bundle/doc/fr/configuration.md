<!-- phil-dev source-sha256=255f9288c3fded94a91a8ae771e9c202697770b9495e29ed7d6ecf8e9f18e0f4 -->
# Configuration

Chaque option de `phil_ownership_transfer`, avec sa valeur par défaut :

```yaml
# config/packages/phil_ownership_transfer.yaml
phil_ownership_transfer:
    store: doctrine                 # or "memory" for tests
    connection: default
    owners: ~                       # the service implementing OwnerRegistryInterface
    policy: ~                       # a TransferPolicyInterface; the two options below when null
    administrators: []
    kept_roles: [editor, viewer]
    lifetime: P7D
    members: ~                      # a MemberDirectoryInterface; the Symfony user when null
    reauthentication: IS_AUTHENTICATED_RECENTLY
    pages: true
    layout: '@PhilOwnershipTransfer/layout.html.twig'
    expire:
        schedule:
            enabled: false
            every: 1 hour
            time: '00:00'
    privacy:
        enabled: true
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `store` | `doctrine` | Où les transferts sont gardés : la table Doctrine DBAL, ou `memory` pour les tests d'une application. |
| `connection` | `default` | La connexion Doctrine DBAL de la table. |
| `owners` | `null` | Le service qui dit qui possède une ressource et la déplace. Sans lui, l'application fait elle-même l'alias de `OwnerRegistryInterface` ; le conteneur refuse de se construire quand aucun des deux n'est fait. |
| `policy` | `null` | Le service qui dit qui peut recevoir une ressource, quels rôles un ancien propriétaire peut garder et qui peut imposer un transfert. S'il est nul, `NamedAdministrators` sur les deux options suivantes. |
| `administrators` | `[]` | Les membres qui peuvent déplacer une ressource sans offre, par leur identifiant. Personne s'il est vide : chaque transfert est alors une offre que le destinataire accepte. |
| `kept_roles` | `[editor, viewer]` | Les rôles qu'un ancien propriétaire peut garder, dans l'ordre où les formulaires les listent. Chacun compte de 1 à 32 lettres minuscules, chiffres, `_` ou `-`. |
| `lifetime` | `P7D` | Combien de temps une offre attend sa réponse, une durée ISO 8601 de `PT1H` à `P30D`. |
| `members` | `null` | Le service qui nomme le membre connecté et le destinataire qu'un propriétaire tape. S'il est nul, l'identifiant de l'utilisateur Symfony, et le destinataire tel que tapé. |
| `reauthentication` | `IS_AUTHENTICATED_RECENTLY` | À quel point la connexion doit être récente pour offrir et imposer : `IS_AUTHENTICATED_RECENTLY` ou `IS_AUTHENTICATED_VERY_RECENTLY`. |
| `pages` | `true` | Inscrit les pages, quand TwigBundle est installé. |
| `layout` | `@PhilOwnershipTransfer/layout.html.twig` | Le gabarit qu'étendent les pages ; il définit les blocs `title` et `content`. |
| `expire.schedule.enabled` | `false` | Termine les offres dont le temps est écoulé sur un horaire de Symfony Scheduler. La recette Flex l'active. |
| `expire.schedule.every` | `1 hour` | La période de l'expiration, un temps relatif positif. |
| `expire.schedule.time` | `00:00` | L'heure UTC, `HH:MM`, où commence la première exécution. |
| `privacy.enabled` | `true` | Répond à l'export et à l'effacement de phil/privacy-bundle, quand il est installé. |

Une valeur que le bundle ne prend pas arrête la construction du conteneur avec un message qui la nomme : un
administrateur donné par son adresse courriel, un rôle en majuscules, une durée de trente minutes, un attribut autre que
les deux ci-dessus.

Une application dont les utilisateurs se connectent par adresse courriel donne son propre service `members` : la
bibliothèque refuse une adresse courriel comme membre, et l'annuaire par défaut nommerait le membre par elle.
