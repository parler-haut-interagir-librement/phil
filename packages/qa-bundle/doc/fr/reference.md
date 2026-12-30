<!-- phil-dev source-sha256=054a707313bf869e6eb995c931d527ec7a7749ae165219b7a1555abcbb61d3b8 -->
# Référence

Chaque type public du paquet, avec son rôle.

## Services

| Type | Rôle |
|---|---|
| `Phil\QaBundle\PhilQaBundle` | Le bundle : sa configuration `phil_qa`, ses services, et le mapping Doctrine ajouté à l'ORM. |
| `Phil\QaBundle\Application\Questions` | Poser, réviser, fermer, rouvrir et supprimer des questions. |
| `Phil\QaBundle\Application\Answers` | Répondre, réviser et supprimer des réponses ; accepter la meilleure et retirer l'acceptation. `MAX_PER_QUESTION` vaut 1 000. |
| `Phil\QaBundle\Application\Votes` | Les votes pour les questions et les réponses, et leur retrait. |
| `Phil\QaBundle\Application\QaPages` | Les questions d'une section dans un ordre, la page d'une question, les messages pour lesquels un membre a voté. |
| `Phil\QaBundle\Application\QaMaintenance` | Les tâches planifiées : `refreshKeys()`, `remindAcceptance()`, `forgetMember()`. |
| `Phil\QaBundle\Application\QaPageJsonLd` | Le `QAPage` de schema.org d'une page, et son encodage pour un élément `<script>`. |
| `Phil\QaBundle\Application\Posts` | Interne : ce que les services partagent. |
| `Phil\QaBundle\Integration\Privacy\QaPrivacy` | L'export et l'effacement des messages et des votes d'un membre, enregistré quand phil/privacy-bundle est installé. |

## Valeurs

| Type | Rôle |
|---|---|
| `Phil\QaBundle\Application\QuestionPage` | Une question, sa réponse acceptée à part, et les autres réponses dans l'ordre ; `all()` et `postIds()`. |
| `Phil\QaBundle\Application\ForgottenMember` | Ce que `forgetMember()` a changé : les votes retirés et les messages confiés au remplaçant. |
| `Phil\QaBundle\Domain\Model\Question` | Une question, ses comptes, sa réponse acceptée, sa fermeture et sa clé Hot stockée. |
| `Phil\QaBundle\Domain\Model\Answer` | Une réponse et ses votes. |
| `Phil\QaBundle\Domain\Model\Vote` | Le vote d'un membre pour un message. |
| `Phil\QaBundle\Domain\Identifier` | Les règles et les bornes des valeurs que le paquet garde. |
| `Phil\QaBundle\Domain\Enum\CloseReason` | `duplicate`, `off_topic`, `needs_details`, `opinion_based`. |
| `Phil\QaBundle\Domain\Enum\QuestionSort` | `newest`, `active`, `unanswered`, `top`, `hot`. |
| `Phil\QaBundle\Domain\Enum\AnswerSort` | `votes`, `newest`, `oldest`. |
| `Phil\QaBundle\Domain\Enum\QaAction` | `ask`, `answer`, `vote` : ce que la politique peut refuser. |
| `Phil\QaBundle\Domain\Enum\RecognitionReason` | `question_upvoted`, `answer_upvoted`, `answer_accepted`. |
| `Phil\QaBundle\Domain\Enum\PostKind` | `question`, `answer` : le message sur lequel un vote est donné. |

## Points d'extension

| Type | Rôle |
|---|---|
| `Phil\QaBundle\Application\Contract\QaPolicyInterface` | Qui pose des questions, répond et vote dans une section, et qui la modère. |
| `Phil\QaBundle\Application\Contract\RecognitionsInterface` | Où vont les reconnaissances entre pairs. |
| `Phil\QaBundle\Application\Contract\InteractionsInterface` | Si un membre peut répondre à un autre et voter pour ses messages. |
| `Phil\QaBundle\Domain\Contract\QuestionRepositoryInterface` | Où sont gardés les questions, les réponses et les votes. |
| `Phil\QaBundle\Infrastructure\Policy\OpenQaPolicy` | Tous posent des questions, répondent et votent ; les membres listés modèrent. |
| `Phil\QaBundle\Infrastructure\Recognition\NoRecognitions` | Les reconnaissances ne vont nulle part. |
| `Phil\QaBundle\Integration\Reputation\ReputationRecognitions` | Les reconnaissances comme réputation de `phil/reputation`. |
| `Phil\QaBundle\Application\AllInteractions` | Tout passe, sans blocages. |
| `Phil\QaBundle\Integration\UserBlocks\UserBlocksInteractions` | Les blocages de `phil/user-blocks`. |
| `Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository` | Le magasin Doctrine. |
| `Phil\QaBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\QaBundle\Infrastructure\Memory\InMemoryQuestionRepository` | Le magasin mémoire, pour les tests et les scripts. |
| `Phil\QaBundle\Domain\Contract\AuthoredPostsInterface` | Toutes les questions et les réponses d'un membre, pour ses demandes. |

## Événements

Chacun ne porte que des identifiants.

| Type | Envoyé quand |
|---|---|
| `Phil\QaBundle\Domain\Event\QuestionAsked` | Une question est posée. |
| `Phil\QaBundle\Domain\Event\QuestionClosed` | Une question est fermée ; avec le motif et la question canonique d'un doublon. |
| `Phil\QaBundle\Domain\Event\QuestionReopened` | Une question fermée est rouverte. |
| `Phil\QaBundle\Domain\Event\QuestionDeleted` | Une question est supprimée avec ses réponses et ses votes. |
| `Phil\QaBundle\Domain\Event\AnswerPosted` | Une question reçoit une réponse. |
| `Phil\QaBundle\Domain\Event\AnswerDeleted` | Une réponse est supprimée avec ses votes. |
| `Phil\QaBundle\Domain\Event\AnswerAccepted` | Une réponse est acceptée. |
| `Phil\QaBundle\Domain\Event\AnswerUnaccepted` | Une réponse acceptée est retirée ou remplacée. |
| `Phil\QaBundle\Domain\Event\AcceptanceReminderDue` | Une question répondue a attendu `reminder_days` sans réponse acceptée. |

## Exceptions

Chaque exception implémente `Phil\QaBundle\Domain\Exception\QaExceptionInterface`.

| Type | Lancée quand |
|---|---|
| `InvalidQa` | Une valeur enfreint ses règles : un membre, une section, un titre, un corps, un identifiant, une borne. |
| `ActionNotAllowed` | Le membre n'est ni l'auteur ni un modérateur, ou la politique le refuse. |
| `AnswerRefused` | La question est fermée ou pleine, ou le membre y a déjà répondu. |
| `VoteRefused` | Un membre vote pour son propre message. |
| `CloseRefused` | Une question est fermée deux fois, rouverte alors qu'elle est ouverte, ou un doublon ne nomme aucune autre question de sa section. |
| `QuestionNotFound`, `AnswerNotFound`, `PostNotFound` | Aucune question, aucune réponse, ou aucune des deux, ne porte l'identifiant. |
