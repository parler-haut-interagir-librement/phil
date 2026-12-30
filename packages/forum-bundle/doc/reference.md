# Reference

Every public type of the package, with its role. The services marked public can be fetched from the container.

## Services

| Type | Role |
|---|---|
| `Phil\ForumBundle\PhilForumBundle` | The bundle: its configuration `phil_forum` and its services. |
| `Application\Forums` | Public. Creates, renames, moves and deletes forums; their tags, slow mode and archiving delay. |
| `Application\Threads` | Public. Starts, revises and deletes threads; pins, closes, opens, archives, moves, hides, slows down and times them. |
| `Application\Replies` | Public. Posts, revises, deletes, hides and shows replies. |
| `Application\Votes` | Public. Votes and withdraws votes. |
| `Application\Splits` | Public. Merges threads and splits replies off. |
| `Application\ReadMarks` | Public. The read marks: unread threads, unread count, first unread reply. |
| `Application\ForumPages` | Public. Listings of a forum, pages of a thread, former texts of a post, where a reply lives now. |
| `Application\ThreadPage` | A page of a thread: the thread, its replies, the sort, whether a merge redirected. |
| `Application\ForumMaintenance` | Public. Timers, archiving, Hot keys, forgetting an erased member, exporting what a member wrote. |
| `Application\PostingRules` | The limits of new accounts, the slow mode and the blocks, checked before a post. |
| `Application\Board` | Internal. What the services share: lookups, paths, rights, counts, Hot keys. |
| `Infrastructure\Console\MaintainCommand` | The command `phil:forum:maintain`, with symfony/console. |

## Contracts and their defaults

| Type | Role |
|---|---|
| `Application\Contract\ForumPolicyInterface` | Who reads, starts threads, replies, votes and moderates, by forum path. |
| `Infrastructure\Policy\OpenForumPolicy` | The default policy: everyone takes part, the configured members moderate. |
| `Application\Contract\NewcomersInterface` | Which members are new accounts. |
| `Infrastructure\Defaults\NoNewcomers` | The default: no account is new. |
| `Integration\TrustLevels\TrustLevelsNewcomers` | The members whose trust level does not open a privilege, with phil/trust-levels. |
| `Application\Contract\InteractionsInterface` | Whether a member may reply to another. |
| `Infrastructure\Defaults\AllInteractions` | The default: everyone may reply to everyone. |
| `Integration\UserBlocks\UserBlocksInteractions` | The blocks of phil/user-blocks. |
| `Integration\Privacy\ForumPrivacy` | The module `forum` of the requests of phil/privacy-bundle. |
| `Domain\Contract\ForumRepositoryInterface` | Where forums, threads, replies, votes and read marks are kept. |
| `Infrastructure\Doctrine\DoctrineForumRepository` | The Doctrine ORM store, bounded queries on indexed columns. |
| `Infrastructure\Doctrine\BinaryKeysListener` | The identifiers of members and of their subjects in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Infrastructure\Memory\InMemoryForumRepository` | The memory store, for tests. |
| `Integration\Moderation\ForumThreadTarget` | The type `forum.thread` of phil/moderation-bundle. |
| `Integration\Moderation\ForumPostTarget` | The type `forum.post` of phil/moderation-bundle. |

## Domain

| Type | Role |
|---|---|
| `Domain\Model\Forum` | A forum: key, parent, title, description, tags, slow mode, archiving delay. |
| `Domain\Model\Thread` | A thread: link, text or both, tags, counts, Hot key, pin, closing, archiving, visibility, timer, merge target. |
| `Domain\Model\Post` | A reply: its thread, its author, its text, the post it answers, its visibility and votes. |
| `Domain\FormerText` | A text a revision replaced: its number, its author, when it was written and replaced. |
| `Domain\Model\Vote` | One member's vote for a thread or a reply. |
| `Domain\Model\ReadMark` | How far a member read a thread. |
| `Domain\Identifier` | The checks and limits of every value: keys, members, titles, texts, links, tags, pages. |
| `Domain\Enum\ForumAction` | Read, start a thread, reply, vote: what the policy may refuse. |
| `Domain\Enum\ThreadSort` | Latest, New, Top, Hot. |
| `Domain\Enum\PostSort` | Oldest, Newest, Votes. |
| `Domain\Enum\TimerAction` | Close, Open, Archive, Unpin. |
| `Domain\Enum\Visibility` | Visible, Hidden. |

## Events

`ThreadStarted`, `ReplyPosted`, `ThreadDeleted`, `PostDeleted`, `ThreadClosed`, `ThreadOpened`, `ThreadArchived`,
`ThreadMoved`, `VisibilityChanged`, `ThreadsMerged` and `ThreadSplit`, under `Domain\Event`: identifiers only.

## Exceptions

`ForumExceptionInterface`, implemented by `InvalidForum`, `ForumNotFound`, `ThreadNotFound`, `PostNotFound`,
`ActionNotAllowed`, `PostingRefused` (with `retryAfter`) and `ModerationRefused`, under `Domain\Exception`.
