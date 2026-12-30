# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Decide who asks, answers, votes and moderates | Implement `Phil\QaBundle\Application\Contract\QaPolicyInterface` — `refusal()` returns null to allow or the reason shown, `moderates()` names the moderators of a section — and name the service in `policy`. |
| Send the recognitions elsewhere than `phil/reputation` | Implement `Phil\QaBundle\Application\Contract\RecognitionsInterface` and alias it to your service. |
| Read the blocks elsewhere than in `phil/user-blocks` | Implement `Phil\QaBundle\Application\Contract\InteractionsInterface` — `mayAnswer()` and `mayVote()`, between a member and the author of a post — and alias it to your service. |
| Tune the Hot sort or the sort of the answers | Build a `Phil\Ranking\Ranker` with your own `RankingPolicy` and name it in `ranker`. |
| Keep the questions elsewhere than Doctrine | Alias `Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface` to your own service. |
| React to a change | Listen to `QuestionAsked`, `QuestionClosed`, `QuestionReopened`, `QuestionDeleted`, `AnswerPosted`, `AnswerDeleted`, `AnswerAccepted`, `AnswerUnaccepted` or `AcceptanceReminderDue`; each carries identifiers only, so a listener reads the rest from the services. |
| Render the pages | Render `@PhilQa/questions.html.twig` and `question.html.twig` from your controllers, see [Templates](templates.md), or read `QaPages::questions()`, `page()` and `votedBy()` in your own templates, and `QaPageJsonLd` for the structured data. |
| Answer the access and erasure requests | Install phil/privacy-bundle; alias `Phil\QaBundle\Domain\Contract\AuthoredPostsInterface` too when the posts are kept elsewhere. |

The values of `CloseReason`, `QuestionSort`, `AnswerSort`, `QaAction` and `RecognitionReason`, the subjects
`qa:question:<id>` and `qa:answer:<id>` of the recognitions, and the names of the tables are part of the behaviour the
CHANGELOG reports.
