<!-- phil-dev source-sha256=452a75deb451276761a4c13dd39a242ba54f1e9b15666ee9b46889c198630455 -->
# Configuration

```yaml
# config/packages/phil_elections.yaml
phil_elections:
    enabled: true
    store: doctrine
    connection: default
    policy: null
    managers: ['member-1']
    scope_managers:
        forum: ['member-4']
    scrutineers: ['member-2', 'member-3']
    member_kind: member
    max_candidacies: 100
    decorate_poll_policy: true
    stand_in: deleted-member
    stand_in_name: 'Former member'
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle. |
| `store` | `doctrine` | Où les élections sont gardées : `doctrine`, sur une connexion DBAL, ou `memory`, pour les tests. |
| `connection` | `default` | La connexion Doctrine DBAL des tables. |
| `policy` | `null` | Le service, un `ElectionPolicyInterface`, qui décide qui gère, se porte candidat, vote et scrute ; à `null`, les membres ci-dessous. |
| `managers` | `[]` | Les membres qui gèrent les élections de toutes les portées, quand aucune politique n'est nommée. |
| `scope_managers` | `{}` | Les membres qui gèrent les élections d'une portée, par portée, quand aucune politique n'est nommée. |
| `scrutineers` | `[]` | Les membres qui scrutent toutes les élections, quand aucune politique n'est nommée ; vide, ce sont les gestionnaires de sa portée. |
| `member_kind` | `member` | Le type de ressource d'un membre, tel que phil/poll-bundle nomme un électeur : `member:<identifiant>`. |
| `max_candidacies` | `100` | Les candidatures qu'une élection garde au plus, en lice ou non, de 2 à 100 : un bulletin nomme au plus 100 options. |
| `decorate_poll_policy` | `true` | Décore la politique de phil/poll-bundle, pour que les sondages des élections ne soient gérés que par leur élection et qu'on y vote selon la politique des élections. |
| `stand_in` | `deleted-member` | Le membre à qui passent les élections et les candidatures d'un compte effacé ; une candidature y ajoute son propre identifiant. |
| `stand_in_name` | `Former member` | Le nom sous lequel un candidat effacé est montré. |

Sans politique, chaque membre peut se porter candidat et voter : une application avec des seuils — une réputation, une
ancienneté, une adhésion — nomme sa propre politique, voir [Points d'extension](extension-points.md).

Les services prennent leur horloge du service `phil_elections.clock`, l'horloge globale de Symfony, et tirent l'ordre du
bulletin avec le service `phil_elections.randomizer`, un `Random\Randomizer` sur le moteur sûr.
