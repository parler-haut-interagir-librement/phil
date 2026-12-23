<!-- phil-dev source-sha256=a9c85788ac6e55ee4890a8248d2ef67f4446f55bcc8b02dd6ae89695112990e8 -->
# Configuration

La configuration du bundle se trouve sous `phil_qa` :

```yaml
# config/packages/phil_qa.yaml
phil_qa:
    enabled: true
    store: doctrine
    entity_manager: default
    policy: ~
    moderators: [member-1, member-2]
    ranker: ~
    reputation:
        service: Phil\Reputation\Reputation
        kinds:
            question_upvoted: helpful
            answer_upvoted: helpful
            answer_accepted: accepted
    user_blocks: Phil\UserBlocks\UserBlocks
    one_answer_per_member: true
    reminder_days: 7
    stand_in: deleted-member
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `store` | `doctrine` | Où sont gardés les questions, les réponses et les votes : `doctrine`, ou `memory` pour les tests. |
| `entity_manager` | `default` | Le gestionnaire d'entités Doctrine des tables. |
| `policy` | `null` | Le service, un `QaPolicyInterface`, qui décide qui pose des questions, répond, vote et modère. Quand elle est nulle, chaque membre pose des questions, répond et vote, et les membres de `moderators` modèrent. |
| `moderators` | `[]` | Les membres qui modèrent chaque section quand `policy` est nulle. |
| `ranker` | `null` | Le service, un `Phil\Ranking\Ranker`, qui calcule la clé Hot et trie les réponses par votes ; un classeur avec la politique par défaut de `phil/ranking` quand elle est nulle. |
| `reputation.service` | `null` | Le service, un `Phil\Reputation\Reputation`, dans lequel les votes et les réponses acceptées reconnaissent leurs auteurs ; aucune réputation quand elle est nulle. Il demande `phil/reputation`. |
| `reputation.kinds` | voir plus haut | Le genre de reconnaissance des règles de `phil/reputation` pour chaque motif ; un motif mis à null ne donne aucune réputation. Un genre est une lettre minuscule, puis jusqu'à 63 lettres minuscules, chiffres ou `_`. |
| `user_blocks` | `null` | Le service, un `Phil\UserBlocks\UserBlocks`, dont les [blocages](questions-and-answers.md#les-blocages) refusent les réponses et les votes entre deux membres ; aucun quand la valeur est nulle. Il demande `phil/user-blocks`. |
| `one_answer_per_member` | `true` | Si un membre répond une seule fois à une question, et révise ensuite cette réponse. |
| `reminder_days` | `null` | Les jours, de 1 à 365, après lesquels une question répondue sans réponse acceptée le rappelle à son auteur, une seule fois ; jamais quand elle est nulle. |
| `stand_in` | `deleted-member` | Le membre à qui sont confiés les questions et les réponses d'un compte effacé. |
