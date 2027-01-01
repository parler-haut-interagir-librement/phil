# Reference

Every public type of the package, with its role. The services marked public can be fetched from the container.

## Services

| Type | Role |
|---|---|
| `Phil\IdeasBundle\PhilIdeasBundle` | The bundle: its configuration `phil_ideas` and its services. |
| `Application\Ideas` | Public. Submits, revises, deletes, gets and shows ideas. |
| `Application\Supports` | Public. Supports and withdraws supports; the ideas a member supports among some; the supports left. |
| `Application\Statuses` | Public. Changes statuses, responds; the history of an idea; the ideas awaiting a response. |
| `Application\Merges` | Public. Merges a duplicate into the idea it repeats. |
| `Application\IdeaPages` | Public. The lists of a board and its roadmap. |
| `Application\Consultations` | Public, when consultations are on. Opens, closes and closes when due the consultations. |
| `Application\IdeasMaintenance` | Public. Hot keys, the export of a member, forgetting an erased member. |
| `Application\IdeaBox` | Internal. What the services share: lookups, rights, counts, threshold, Hot keys. |
| `Infrastructure\Console\MaintainCommand` | The command `phil:ideas:maintain`, with symfony/console. |

## Contracts and their defaults

| Type | Role |
|---|---|
| `Application\Contract\IdeasPolicyInterface` | Who submits and supports on a board, and who moderates it. |
| `Infrastructure\Policy\OpenIdeasPolicy` | The default policy: everyone takes part, the configured members moderate. |
| `Integration\Privacy\IdeasPrivacy` | The module `ideas` of phil/privacy-bundle: the export and the erasure of a member through `IdeasMaintenance`. Registered when that bundle is installed. |
| `Application\Contract\BoardRulesInterface` | The budget of supports and the response threshold of a board. |
| `Infrastructure\Defaults\ConfiguredBoardRules` | The default: the numbers of `phil_ideas`, replaced board by board. |
| `Application\Contract\ConsultationPollsInterface` | The polls a consultation is put to. |
| `Integration\Poll\PollBundleConsultations` | The polls of phil/poll-bundle. |
| `Domain\Contract\IdeaRepositoryInterface` | Where ideas, supports, updates and consultations are kept. |
| `Infrastructure\Doctrine\DoctrineIdeaRepository` | The Doctrine ORM store: bounded queries on indexed columns, bulk updates of the supports, a conditional update to close a consultation. |
| `Infrastructure\Doctrine\BinaryKeysListener` | The identifiers of members and of their subjects in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Infrastructure\Memory\InMemoryIdeaRepository` | The memory store, for tests. |

## Model

| Type | Role |
|---|---|
| `Domain\Model\Idea` | An idea: board, author, title, text, status, count of supports, response, threshold, merge target, Hot key. |
| `Domain\Model\Support` | One member's support of an idea, active or not. |
| `Domain\Model\IdeaUpdate` | One entry of the history of an idea: a change of status with its reason, or a response. |
| `Domain\Model\Consultation` | A consultation: board, poll, question, ideas, kind of ballot, opening, closing, result. |
| `Domain\ValueObject\ConsultationResult` | The ballots counted and each idea's score and place; its winners. |
| `Domain\Enum\IdeaStatus` | The public statuses, which are considered, and those of the roadmap. |
| `Domain\Enum\IdeaSort` | Hot, Top, New, Active. |
| `Domain\Enum\IdeaAction` | Submit, Support: what the policy may refuse. |
| `Domain\Enum\ConsultationBallot` | Single, Multiple, Ranked. |
| `Domain\Identifier` | The rules of the values: members, boards, identifiers, titles, texts, responses, questions, pages. |

## Events

All in `Domain\Event`, carrying identifiers only: `IdeaSubmitted`, `IdeaRevised`, `IdeaDeleted`, `IdeaSupported`,
`SupportWithdrawn`, `IdeaStatusChanged`, `IdeaResponded`, `ResponseThresholdReached`, `IdeaMerged`,
`ConsultationOpened`, `ConsultationClosed`.

## Exceptions

All in `Domain\Exception`, implementing `IdeasExceptionInterface`: `InvalidIdea`, `IdeaNotFound`,
`ConsultationNotFound`, `ActionNotAllowed`, `SupportRefused`.

| Template | Role |
|---|---|
| `@PhilIdeas/ideas.html.twig` | The ideas of a board, with their orders, statuses and pages. |
| `@PhilIdeas/idea.html.twig` | An idea's page: its response and its history. |
| `@PhilIdeas/support.html.twig` | The button that supports an idea or withdraws the support. |
| `@PhilIdeas/layout.html.twig` | The bundle's own layout. |
