<!-- phil-dev source-sha256=aa85b086f59b454a5c0f79169a22a93ce03204cfbc8ea4a7d7077e97babecdd0 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Décider qui pose des questions, répond, vote et modère | Implémentez `Phil\QaBundle\Application\Contract\QaPolicyInterface` — `refusal()` retourne null pour permettre ou la raison affichée, `moderates()` nomme les modérateurs d'une section — et nommez le service dans `policy`. |
| Envoyer les reconnaissances ailleurs que vers `phil/reputation` | Implémentez `Phil\QaBundle\Application\Contract\RecognitionsInterface` et créez un alias vers votre service. |
| Lire les blocages ailleurs que dans `phil/user-blocks` | Implémentez `Phil\QaBundle\Application\Contract\InteractionsInterface` — `mayAnswer()` et `mayVote()`, entre un membre et l'auteur d'un message — et créez un alias vers votre service. |
| Régler le tri Hot ou le tri des réponses | Construisez un `Phil\Ranking\Ranker` avec votre propre `RankingPolicy` et nommez-le dans `ranker`. |
| Garder les questions ailleurs que dans Doctrine | Créez un alias de `Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface` vers votre propre service. |
| Réagir à un changement | Écoutez `QuestionAsked`, `QuestionClosed`, `QuestionReopened`, `QuestionDeleted`, `AnswerPosted`, `AnswerDeleted`, `AnswerAccepted`, `AnswerUnaccepted` ou `AcceptanceReminderDue` ; chacun ne porte que des identifiants, de sorte qu'un écouteur lit le reste dans les services. |
| Afficher les pages | Rendez `@PhilQa/questions.html.twig` et `question.html.twig` depuis vos contrôleurs, voyez [Gabarits](templates.md), ou lisez `QaPages::questions()`, `page()` et `votedBy()` dans vos propres gabarits, et `QaPageJsonLd` pour les données structurées. |
| Répondre aux demandes d'accès et d'effacement | Installez phil/privacy-bundle ; donnez aussi un alias à `Phil\QaBundle\Domain\Contract\AuthoredPostsInterface` quand les messages sont gardés ailleurs. |

Les valeurs de `CloseReason`, `QuestionSort`, `AnswerSort`, `QaAction` et `RecognitionReason`, les sujets
`qa:question:<id>` et `qa:answer:<id>` des reconnaissances, et les noms des tables font partie du comportement que le
CHANGELOG rapporte.
