<!-- phil-dev source-sha256=cff686ba229092e3019da25a1dc74f58665d499ab313bf9d142e4427ba144ee1 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Décider qui pose des questions, répond, vote et modère | Implémentez `Phil\QaBundle\Application\Contract\QaPolicyInterface` — `refusal()` retourne null pour permettre ou la raison affichée, `moderates()` nomme les modérateurs d'une section — et nommez le service dans `policy`. |
| Envoyer les reconnaissances ailleurs que vers `phil/reputation` | Implémentez `Phil\QaBundle\Application\Contract\RecognitionsInterface` et créez un alias vers votre service. |
| Régler le tri Hot ou le tri des réponses | Construisez un `Phil\Ranking\Ranker` avec votre propre `RankingPolicy` et nommez-le dans `ranker`. |
| Garder les questions ailleurs que dans Doctrine | Créez un alias de `Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface` vers votre propre service. |
| Réagir à un changement | Écoutez `QuestionAsked`, `QuestionClosed`, `QuestionReopened`, `QuestionDeleted`, `AnswerPosted`, `AnswerDeleted`, `AnswerAccepted`, `AnswerUnaccepted` ou `AcceptanceReminderDue` ; chacun ne porte que des identifiants, de sorte qu'un écouteur lit le reste dans les services. |
| Afficher les pages | Rendez `@PhilQa/questions.html.twig` et `question.html.twig` depuis vos contrôleurs, voyez [Gabarits](templates.md), ou lisez `QaPages::questions()`, `page()` et `votedBy()` dans vos propres gabarits, et `QaPageJsonLd` pour les données structurées. |

Les valeurs de `CloseReason`, `QuestionSort`, `AnswerSort`, `QaAction` et `RecognitionReason`, les sujets
`qa:question:<id>` et `qa:answer:<id>` des reconnaissances, et les noms des tables font partie du comportement que le
CHANGELOG rapporte.
