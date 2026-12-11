# Reference

## `Phil\AssessmentBundle\Application`

| Type | Role |
|---|---|
| `Attempts` | Starts or resumes an attempt within the attempts allowed, records the answers, ends it, closes it at its deadline. |
| `AnswerOutcome` | The attempt as kept after answers were sent, and the reason of each answer refused. |
| `Marking` | Marks an attempt, marks an essay by hand, lists the ended attempts and their statistics. |
| `BankAdministration` | Imports a document, reads a CSV file sent within its bound, previews and imports a CSV file of questions. |
| `Contract\CurrentPerson` | The person signed in. |
| `Exception\AssessmentRefused` | An operation refused: no attempt left, busy, untrusted request, plan changed, file too large, file incomplete. |
| `View\AttemptPresenter` | Builds what the screens show of an attempt. |
| `View\AttemptView`, `View\ItemView` | An attempt and a question as a screen shows them. |

## `Phil\AssessmentBundle\Domain`

| Type | Role |
|---|---|
| `Repository\AttemptRepository` | The attempts, written over their revision. |
| `Repository\AssessmentRepository` | The assessments and the accommodations. |
| `Repository\QuestionBankRepository` | The versioned bank, with the latest version of each question and every version of one. |
| `Model\StoredAttempt` | An attempt with its revision. |

## `Phil\AssessmentBundle\Infrastructure`

| Type | Role |
|---|---|
| `Doctrine\AssessmentTables` | The tables; `configure()`. |
| `Doctrine\AssessmentSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Doctrine\DbalQuestionBankRepository`, `DbalAssessmentRepository`, `DbalAttemptRepository` | The repositories through Doctrine DBAL. |
| `Doctrine\Json` | Internal: the JSON and the values the drivers give. |
| `Http\AttemptController`, `GradingController`, `BankController` | The pages. |
| `Http\Pages` | Renders a page inside the layout it extends. |
| `Http\AssessmentGuard` | The CSRF token of the forms. |
| `Http\Access` | The votes and the person of the pages. |
| `Security\AssessmentVoter` | Who takes, answers, sees the results, marks and manages. |
| `Security\TokenCurrentPerson` | The person signed in through Symfony Security. |
| `Privacy\AssessmentPrivacy` | The export and the erasure of phil/privacy-bundle. |
| `Console\ImportDocumentCommand` | `phil:assessment:import`. |
| `DependencyInjection\AssessmentServices` | The services. |
| `DependencyInjection\CsrfProtectionPass` | Refuses the pages without CSRF protection or Security. |

## Routes

| Route | Method and path |
|---|---|
| `phil_assessment_show` | `GET /{assessment}` |
| `phil_assessment_start` | `POST /{assessment}/start` |
| `phil_assessment_attempt` | `GET /attempt/{id}` |
| `phil_assessment_answer` | `POST /attempt/{id}` |
| `phil_assessment_result` | `GET /attempt/{id}/result` |
| `phil_assessment_grading` | `GET /grading/{assessment}` |
| `phil_assessment_grading_attempt` | `GET /grading/attempt/{id}` |
| `phil_assessment_grading_mark` | `POST /grading/attempt/{id}` |
| `phil_assessment_bank` | `GET /admin` |
| `phil_assessment_bank_question` | `GET /admin/question/{id}` |
| `phil_assessment_bank_assessment` | `GET /admin/assessment/{id}` |
| `phil_assessment_bank_accommodation` | `POST /admin/assessment/{id}/accommodation` |
| `phil_assessment_bank_import` | `POST /admin/import` |
| `phil_assessment_bank_confirm` | `POST /admin/import/confirm` |

## Translations

The domain `phil_assessment`, in English and French: the screens, the reasons of the refusals, and the steps of the
explanations of phil/assessment.
