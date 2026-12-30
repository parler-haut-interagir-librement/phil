# Reference

Every public type of the package, with its role.

## Services

| Type | Role |
|---|---|
| `Phil\QaBundle\PhilQaBundle` | The bundle: its configuration `phil_qa`, its services, and the Doctrine mapping added to the ORM. |
| `Phil\QaBundle\Application\Questions` | Asking, revising, closing, reopening and deleting questions. |
| `Phil\QaBundle\Application\Answers` | Answering, revising and deleting answers; accepting the best one and withdrawing the acceptance. `MAX_PER_QUESTION` is 1,000. |
| `Phil\QaBundle\Application\Votes` | Votes for questions and answers, and taking them back. |
| `Phil\QaBundle\Application\QaPages` | The questions of a section in an order, the page of a question, the posts a member voted for. |
| `Phil\QaBundle\Application\QaMaintenance` | The scheduled work: `refreshKeys()`, `remindAcceptance()`, `forgetMember()`. |
| `Phil\QaBundle\Application\QaPageJsonLd` | The schema.org `QAPage` of a page, and its encoding for a `<script>` element. |
| `Phil\QaBundle\Application\Posts` | Internal: what the services share. |
| `Phil\QaBundle\Integration\Privacy\QaPrivacy` | The export and the erasure of a member's posts and votes, registered when phil/privacy-bundle is installed. |

## Values

| Type | Role |
|---|---|
| `Phil\QaBundle\Application\QuestionPage` | A question, its accepted answer apart, and the other answers in order; `all()` and `postIds()`. |
| `Phil\QaBundle\Application\ForgottenMember` | What `forgetMember()` changed: the votes removed and the posts given to the stand-in. |
| `Phil\QaBundle\Domain\Model\Question` | A question, its counts, its accepted answer, its closing and its stored Hot key. |
| `Phil\QaBundle\Domain\Model\Answer` | An answer and its votes. |
| `Phil\QaBundle\Domain\Model\Vote` | One member's vote for a post. |
| `Phil\QaBundle\Domain\Identifier` | The rules and bounds of the values the package keeps. |
| `Phil\QaBundle\Domain\Enum\CloseReason` | `duplicate`, `off_topic`, `needs_details`, `opinion_based`. |
| `Phil\QaBundle\Domain\Enum\QuestionSort` | `newest`, `active`, `unanswered`, `top`, `hot`. |
| `Phil\QaBundle\Domain\Enum\AnswerSort` | `votes`, `newest`, `oldest`. |
| `Phil\QaBundle\Domain\Enum\QaAction` | `ask`, `answer`, `vote`: what the policy may refuse. |
| `Phil\QaBundle\Domain\Enum\RecognitionReason` | `question_upvoted`, `answer_upvoted`, `answer_accepted`. |
| `Phil\QaBundle\Domain\Enum\PostKind` | `question`, `answer`: what a vote is cast on. |

## Extension points

| Type | Role |
|---|---|
| `Phil\QaBundle\Application\Contract\QaPolicyInterface` | Who asks, answers and votes in a section, and who moderates it. |
| `Phil\QaBundle\Application\Contract\RecognitionsInterface` | Where the recognitions between peers go. |
| `Phil\QaBundle\Application\Contract\InteractionsInterface` | Whether a member may answer and vote for the posts of another. |
| `Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface` | Where the questions, answers and votes are kept. |
| `Phil\QaBundle\Infrastructure\Policy\OpenQaPolicy` | Everyone asks, answers and votes; the members listed moderate. |
| `Phil\QaBundle\Infrastructure\Recognition\NoRecognitions` | Recognitions go nowhere. |
| `Phil\QaBundle\Integration\Reputation\ReputationRecognitions` | Recognitions as the reputation of `phil/reputation`. |
| `Phil\QaBundle\Application\AllInteractions` | Everything goes through, without blocks. |
| `Phil\QaBundle\Integration\UserBlocks\UserBlocksInteractions` | The blocks of `phil/user-blocks`. |
| `Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository` | The Doctrine store. |
| `Phil\QaBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Phil\QaBundle\Infrastructure\Memory\InMemoryQuestionRepository` | The memory store, for tests and scripts. |
| `Phil\QaBundle\Domain\Contract\AuthoredPostsInterface` | Every question and answer of a member, for their requests. |

## Events

Each carries identifiers only.

| Type | Dispatched when |
|---|---|
| `Phil\QaBundle\Domain\Event\QuestionAsked` | A question is asked. |
| `Phil\QaBundle\Domain\Event\QuestionClosed` | A question is closed; with the reason and the canonical question of a duplicate. |
| `Phil\QaBundle\Domain\Event\QuestionReopened` | A closed question is reopened. |
| `Phil\QaBundle\Domain\Event\QuestionDeleted` | A question is deleted with its answers and votes. |
| `Phil\QaBundle\Domain\Event\AnswerPosted` | A question is answered. |
| `Phil\QaBundle\Domain\Event\AnswerDeleted` | An answer is deleted with its votes. |
| `Phil\QaBundle\Domain\Event\AnswerAccepted` | An answer is accepted. |
| `Phil\QaBundle\Domain\Event\AnswerUnaccepted` | An accepted answer is unaccepted or replaced. |
| `Phil\QaBundle\Domain\Event\AcceptanceReminderDue` | An answered question waited `reminder_days` without an accepted answer. |

## Exceptions

Every exception implements `Phil\QaBundle\Domain\Exception\QaExceptionInterface`.

| Type | Thrown when |
|---|---|
| `InvalidQa` | A value breaks its rules: a member, a section, a title, a body, an identifier, a bound. |
| `ActionNotAllowed` | The member is not the author, not a moderator, or is refused by the policy. |
| `AnswerRefused` | The question is closed or full, or the member answered it already. |
| `VoteRefused` | A member votes for their own post. |
| `CloseRefused` | A question is closed twice, reopened while open, or a duplicate names no other question of its section. |
| `QuestionNotFound`, `AnswerNotFound`, `PostNotFound` | No question, answer, or either, goes by the identifier. |
