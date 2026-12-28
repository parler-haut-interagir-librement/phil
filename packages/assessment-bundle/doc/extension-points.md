# Extension points

The bundle is in its `0.x` releases: its services, contracts and templates may change in a minor release, said in the
changelog. They are meant to be stable from `1.0`.

| To | Do |
|---|---|
| Name the person otherwise than by the user of Symfony Security | Implement `Application\Contract\CurrentPerson` and name the service in `phil_assessment.person` |
| Store the bank, the assessments or the attempts elsewhere | Alias `Domain\Repository\QuestionBankRepository`, `AssessmentRepository` or `AttemptRepository` to the application's service |
| Give the screens another look | Override the templates in `templates/bundles/PhilAssessmentBundle/` |
| Use the services without the pages | Set `pages` to false and call `Attempts`, `Marking`, `BankAdministration` and `AttemptPresenter` |
| Decide who takes, marks or manages | Set the roles, or add a voter of the application on the bundle's attributes |
| Import questions from elsewhere | Call `BankAdministration::importDocument()` with a document of the exchange format |

## The repositories

An `AttemptRepository` writes an attempt over the revision read and says when another write came first, and refuses a
new attempt whose number the person already has at the assessment; a `QuestionBankRepository` refuses a version that
exists. An implementation keeps these promises, on which the bundle relies to never lose an answer or a correction, nor
give a person more attempts than allowed.

## The templates

The templates receive an `AttemptView` and its `ItemView`s, which hold the expected answers and the feedback of a
question only once its answer is final. An overriding template keeps the CSRF field `_token`, the controls named
`answers[position]` and `certainty[position]`, the hidden `shown[]` with the position of each question, the button values `save`, `submit` and `check:position`, and the targets
of the timer controller.

## The attributes of the voter

| Attribute | Subject |
|---|---|
| `phil_assessment.take` | an `Assessment` |
| `phil_assessment.answer` | an `Attempt` |
| `phil_assessment.view_results` | an `Attempt` |
| `phil_assessment.grade` | an `Assessment`, or nothing |
| `phil_assessment.manage` | nothing |
