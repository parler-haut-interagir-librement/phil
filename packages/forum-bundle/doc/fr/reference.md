<!-- phil-dev source-sha256=22f0b13ec5434a6533add3a501747471fe5bdd97590c59e6e69cf1e0dd39e862 -->
# Référence

Chaque type public du paquet, avec son rôle. Les services marqués publics peuvent être obtenus du conteneur.

## Services

| Type | Rôle |
|---|---|
| `Phil\ForumBundle\PhilForumBundle` | Le bundle : sa configuration `phil_forum` et ses services. |
| `Application\Forums` | Public. Crée, renomme, déplace et supprime des forums ; leurs étiquettes, leur mode lent et leur délai d'archivage. |
| `Application\Threads` | Public. Lance, révise et supprime des fils ; les épingle, les ferme, les ouvre, les archive, les déplace, les masque, les ralentit et les minute. |
| `Application\Replies` | Public. Publie, révise, supprime, masque et montre des réponses. |
| `Application\Votes` | Public. Vote et retire des votes. |
| `Application\Splits` | Public. Fusionne des fils et scinde des réponses. |
| `Application\ReadMarks` | Public. Les marques de lecture : fils non lus, nombre de non-lus, première réponse non lue. |
| `Application\ForumPages` | Public. Les listes d'un forum, les pages d'un fil, les anciens textes d'un message, l'endroit où vit maintenant une réponse. |
| `Application\ThreadPage` | Une page d'un fil : le fil, ses réponses, le tri, et si une fusion a redirigé. |
| `Application\ForumMaintenance` | Public. Minuteries, archivage, clés Hot, oubli d'un membre effacé, export de ce qu'un membre a écrit. |
| `Application\PostingRules` | Les limites des nouveaux comptes, le mode lent et les blocages, vérifiés avant une publication. |
| `Application\Board` | Interne. Ce que les services partagent : recherches, chemins, droits, comptes, clés Hot. |
| `Infrastructure\Console\MaintainCommand` | La commande `phil:forum:maintain`, avec symfony/console. |

## Contrats et leurs valeurs par défaut

| Type | Rôle |
|---|---|
| `Application\Contract\ForumPolicyInterface` | Qui lit, lance des fils, répond, vote et modère, selon le chemin du forum. |
| `Infrastructure\Policy\OpenForumPolicy` | La politique par défaut : tous participent, les membres configurés modèrent. |
| `Application\Contract\NewcomersInterface` | Quels membres sont de nouveaux comptes. |
| `Infrastructure\Defaults\NoNewcomers` | La valeur par défaut : aucun compte n'est nouveau. |
| `Integration\TrustLevels\TrustLevelsNewcomers` | Les membres dont le niveau de confiance n'ouvre pas un privilège, avec phil/trust-levels. |
| `Application\Contract\InteractionsInterface` | Si un membre peut répondre à un autre. |
| `Infrastructure\Defaults\AllInteractions` | La valeur par défaut : chacun peut répondre à chacun. |
| `Integration\UserBlocks\UserBlocksInteractions` | Les blocages de phil/user-blocks. |
| `Integration\Privacy\ForumPrivacy` | Le module `forum` des demandes de phil/privacy-bundle. |
| `Domain\Contract\ForumRepositoryInterface` | Où sont gardés les forums, les fils, les réponses, les votes et les marques de lecture. |
| `Infrastructure\Doctrine\DoctrineForumRepository` | Le magasin Doctrine ORM, des requêtes bornées sur des colonnes indexées. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants des membres et de leurs sujets en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Infrastructure\Memory\InMemoryForumRepository` | Le magasin en mémoire, pour les tests. |
| `Integration\Moderation\ForumThreadTarget` | Le type `forum.thread` de phil/moderation-bundle. |
| `Integration\Moderation\ForumPostTarget` | Le type `forum.post` de phil/moderation-bundle. |

## Domaine

| Type | Rôle |
|---|---|
| `Domain\Model\Forum` | Un forum : clé, parent, titre, description, étiquettes, mode lent, délai d'archivage. |
| `Domain\Model\Thread` | Un fil : lien, texte ou les deux, étiquettes, comptes, clé Hot, épinglage, fermeture, archivage, visibilité, minuterie, cible de fusion. |
| `Domain\Model\Post` | Une réponse : son fil, son auteur, son texte, le message auquel elle répond, sa visibilité et ses votes. |
| `Domain\FormerText` | Un texte qu'une révision a remplacé : son numéro, son auteur, quand il a été écrit et remplacé. |
| `Domain\Model\Vote` | Le vote d'un membre pour un fil ou une réponse. |
| `Domain\Model\ReadMark` | Jusqu'où un membre a lu un fil. |
| `Domain\Identifier` | Les vérifications et les limites de chaque valeur : clés, membres, titres, textes, liens, étiquettes, pages. |
| `Domain\Enum\ForumAction` | Lire, lancer un fil, répondre, voter : ce que la politique peut refuser. |
| `Domain\Enum\ThreadSort` | Latest, New, Top, Hot. |
| `Domain\Enum\PostSort` | Oldest, Newest, Votes. |
| `Domain\Enum\TimerAction` | Close, Open, Archive, Unpin. |
| `Domain\Enum\Visibility` | Visible, Hidden. |

## Événements

`ThreadStarted`, `ReplyPosted`, `ThreadDeleted`, `PostDeleted`, `ThreadClosed`, `ThreadOpened`, `ThreadArchived`,
`ThreadMoved`, `VisibilityChanged`, `ThreadsMerged` et `ThreadSplit`, sous `Domain\Event` : des identifiants seulement.

## Exceptions

`ForumExceptionInterface`, implémentée par `InvalidForum`, `ForumNotFound`, `ThreadNotFound`, `PostNotFound`,
`ActionNotAllowed`, `PostingRefused` (avec `retryAfter`) et `ModerationRefused`, sous `Domain\Exception`.
