<!-- phil-dev source-sha256=0b55b947cef33ebf82940a6fbe2c2f4364ee8928d5405307dfeff24dc6ce9e05 -->
# Référence

## `Phil\AssessmentBundle\Application`

| Type | Rôle |
|---|---|
| `Attempts` | Démarre ou reprend une tentative dans les tentatives permises, enregistre les réponses, y met fin, la ferme à son échéance. |
| `AnswerOutcome` | La tentative telle que gardée après l'envoi des réponses, et la raison de chaque réponse refusée. |
| `Marking` | Note une tentative, note une dissertation à la main, liste les tentatives terminées et leurs statistiques. |
| `BankAdministration` | Importe un document, lit un fichier CSV envoyé dans sa borne, simule et importe un fichier CSV de questions. |
| `Contract\CurrentPerson` | La personne connectée. |
| `Exception\AssessmentRefused` | Une opération refusée : plus de tentative, occupé, requête non fiable, plan changé, fichier trop gros, fichier incomplet. |
| `View\AttemptPresenter` | Construit ce que les écrans montrent d'une tentative. |
| `View\AttemptView`, `View\ItemView` | Une tentative et une question telles qu'un écran les montre. |

## `Phil\AssessmentBundle\Domain`

| Type | Rôle |
|---|---|
| `Repository\AttemptRepository` | Les tentatives, écrites sur leur révision. |
| `Repository\AssessmentRepository` | Les évaluations et les adaptations. |
| `Repository\QuestionBankRepository` | La banque versionnée, avec la dernière version de chaque question et chaque version de l'une d'elles. |
| `Model\StoredAttempt` | Une tentative avec sa révision. |

## `Phil\AssessmentBundle\Infrastructure`

| Type | Rôle |
|---|---|
| `Doctrine\AssessmentTables` | Les tables ; `configure()`. |
| `Doctrine\AssessmentSchemaListener` | Ajoute les tables au schéma que l'ORM génère. |
| `Doctrine\DbalQuestionBankRepository`, `DbalAssessmentRepository`, `DbalAttemptRepository` | Les dépôts par Doctrine DBAL. |
| `Doctrine\Json` | Interne : le JSON et les valeurs que donnent les pilotes. |
| `Http\AttemptController`, `GradingController`, `BankController` | Les pages. |
| `Http\Pages` | Rend une page dans le gabarit qu'elle étend. |
| `Http\AssessmentGuard` | Le jeton CSRF des formulaires. |
| `Http\Access` | Les votes et la personne des pages. |
| `Security\AssessmentVoter` | Qui passe, répond, voit les résultats, note et gère. |
| `Security\TokenCurrentPerson` | La personne connectée par Symfony Security. |
| `Privacy\AssessmentPrivacy` | L'export et l'effacement de phil/privacy-bundle. |
| `Console\ImportDocumentCommand` | `phil:assessment:import`. |
| `DependencyInjection\AssessmentServices` | Les services. |
| `DependencyInjection\CsrfProtectionPass` | Refuse les pages sans protection CSRF ni Security. |

## Routes

| Route | Méthode et chemin |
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

## Traductions

Le domaine `phil_assessment`, en anglais et en français : les écrans, les raisons des refus et les étapes des
explications de phil/assessment.
