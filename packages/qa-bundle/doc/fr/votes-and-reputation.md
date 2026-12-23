<!-- phil-dev source-sha256=cf9724e2c95831abe42204bc713c0b608671b45a4db9bfe1e25d37729d3d412e -->
# Votes et réputation

## Les votes

Un membre vote une seule fois pour une question ou une réponse, et reprend ensuite son vote :

```php
$votes->vote($postId, 'member-9');     // true; false when member-9 had voted for it already
$votes->unvote($postId, 'member-9');   // true; false when there was no vote
```

Il n'y a pas de votes contre : un message que personne ne trouve utile reste en bas. Un membre ne vote jamais pour son
propre message, ce qui lance `VoteRefused`, et la politique peut refuser un vote dans une section, comme un
[blocage](questions-and-answers.md#les-blocages) entre deux membres. Un vote pour une question change sa clé Hot ; un
vote pour une réponse change sa place sur la page.

Le compte d'un message est relu à partir des votes après chaque changement, plutôt qu'incrémenté, de sorte que deux
votes au même instant n'en perdent jamais un.

## Les reconnaissances

Un vote et une réponse acceptée **reconnaissent** l'auteur du message, par `RecognitionsInterface` :

| Motif | Quand | Pair | Membre |
|---|---|---|---|
| `question_upvoted` | Un vote pour une question | Le votant | L'auteur de la question |
| `answer_upvoted` | Un vote pour une réponse | Le votant | L'auteur de la réponse |
| `answer_accepted` | Une réponse acceptée | Qui l'a acceptée | L'auteur de la réponse |

Le sujet d'une reconnaissance est `qa:question:<id>` ou `qa:answer:<id>`. Un membre n'est jamais reconnu pour son
propre message — accepter sa propre réponse ne reconnaît personne. Reprendre un vote, retirer ou remplacer la réponse
acceptée, supprimer un message et oublier un votant retirent chacun exactement ce qui avait été accordé : le même
motif, le même pair, le même membre et le même sujet.

Par défaut, les reconnaissances ne vont nulle part. Avec `reputation.service`, elles deviennent la réputation de
`phil/reputation` : chaque motif un genre de ses règles, `helpful` pour un vote et `accepted` pour une réponse
acceptée, sous son plafond quotidien, son plancher et sa détection des votes en série. Un motif mis à null dans
`reputation.kinds` ne donne aucune réputation.

```yaml
phil_qa:
    reputation:
        service: Phil\Reputation\Reputation
        kinds:
            question_upvoted: ~
            answer_accepted: solved
```

La réputation alimente à son tour `phil/trust-levels` comme une métrique de plus, de sorte qu'un niveau de l'échelle
peut demander des réponses que la communauté a trouvées utiles. Quand un compte est effacé, l'application appelle aussi
`Reputation::forgetVoter()` et `forgetMember()` : le registre de la réputation est le sien.
