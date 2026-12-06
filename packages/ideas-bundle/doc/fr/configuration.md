<!-- phil-dev source-sha256=d816ab26dba44be6951e967dbd7d46220d6c70bb7b9eb306a373816f587aa053 -->
# Configuration

La configuration du bundle se trouve sous `phil_ideas`. Chaque option a une valeur par défaut ; l'exemple les fixe
toutes :

```yaml
# config/packages/phil_ideas.yaml
phil_ideas:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: ~
    moderators: ['member-1']
    board_moderators:
        product: ['member-2']
    ranker: ~
    board_rules: ~
    support_budget: 10
    response_threshold: 100
    boards:
        course-42: { support_budget: 3 }
        community: { response_threshold: ~ }
    consultations:
        enabled: true
        service: ~
        member_kind: user
    stand_in: deleted-member
```

| Option | Valeur par défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où les idées sont gardées : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `policy` | `null` | Le service, une `IdeasPolicyInterface`, qui décide qui soumet, appuie et modère. À `null`, chaque membre soumet et appuie, et les membres ci-dessous modèrent. |
| `moderators` | `[]` | Les membres qui modèrent tous les tableaux, quand aucune politique n'est nommée. |
| `board_moderators` | `{}` | Les membres qui modèrent un tableau, par clé de tableau, quand aucune politique n'est nommée. |
| `ranker` | `null` | Le service, un `Phil\Ranking\Ranker`, qui calcule la clé Hot ; un classeur avec la politique par défaut de phil/ranking à `null`. |
| `board_rules` | `null` | Le service, un `BoardRulesInterface`, qui donne le budget et le seuil de chaque tableau ; à `null`, les trois options ci-dessous. |
| `support_budget` | `null` | Les appuis qu'un membre peut avoir actifs à la fois sur un tableau, de 1 à 1 000 ; `null` pour aucune limite. |
| `response_threshold` | `null` | Les appuis après lesquels une idée attend une réponse officielle, de 1 à 1 000 000 ; `null` pour aucun. |
| `boards` | `{}` | Le budget et le seuil de certains tableaux, par clé de tableau, à la place des deux options ci-dessus. Une clé omise garde la valeur ci-dessus ; `~` n'en fixe aucune. |
| `consultations.enabled` | `false` | Enregistre le service `Consultations`. |
| `consultations.service` | `null` | Le service, une `ConsultationPollsInterface`, qui tient les sondages ; l'adaptateur de phil/poll-bundle à `null`. |
| `consultations.member_kind` | `user` | Le type de ressource que sont les membres pour phil/poll-bundle : un membre `member-9` vote et crée comme `user:member-9`. |
| `stand_in` | `deleted-member` | Le membre à qui vont les idées, mises à jour et consultations d'un compte effacé. |

Un tableau est toute clé que l'application choisit — de 1 à 191 lettres, chiffres, `.`, `_`, `:`, `/` ou `-` — comme
`product`, `course:42` ou `group/7`. Le bundle ne garde aucune liste de tableaux : une idée soumise à une nouvelle clé
l'ouvre.
