# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\RoadmapBundle\PhilRoadmapBundle` | The bundle: its configuration `phil_roadmap` and its services. |
| `Application\Roadmap` | Plans, revises, moves, ships, drops, reopens and deletes items. |
| `Application\Links` | Links ideas to items, reads the ideas of an item and the item of an idea, keeps the counts in step. |
| `Application\RoadmapPages` | The columns, the shipped and dropped items, one item, whether a member edits. |
| `Application\RoadmapMaintenance` | Reads the counts of a board again, forgets an erased member. |
| `Application\RoadmapDesk` | What the services share: the store, the policy, the ideas, the synchronization. |
| `Application\IdeaStatusSync` | Gives the linked ideas the status of their item, when `sync_idea_statuses` is on. |
| `Application\Contract\RoadmapPolicyInterface` | Who edits the roadmap of a board. |
| `Domain\Model\RoadmapItem` | An item: board, title, summary, column, state, count, release, reason. |
| `Domain\Model\IdeaLink` | An idea linked to an item, keyed by the idea. |
| `Domain\Enum\Horizon` | The columns `now`, `next` and `later`. |
| `Domain\Enum\ItemState` | `open`, `shipped` or `dropped`. |
| `Domain\Identifier` | The rules of the values kept: members, identifiers, boards, titles, texts, releases, addresses, pages. |
| `Domain\Contract\RoadmapRepositoryInterface` | Where the items and links are kept. |
| `Domain\Event\*` | `ItemPlanned`, `ItemRevised`, `ItemMoved`, `ItemShipped`, `ItemDropped`, `ItemReopened`, `ItemDeleted`, `IdeaLinked`, `IdeaUnlinked`. |
| `Domain\Exception\RoadmapExceptionInterface` | Every exception of the package: `InvalidRoadmapItem`, `ActionNotAllowed`, `RoadmapItemNotFound`. |
| `Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Infrastructure\Doctrine\DoctrineRoadmapRepository` | The Doctrine store, two tables. |
| `Infrastructure\Memory\InMemoryRoadmapRepository` | The memory store, for tests. |
| `Infrastructure\Policy\ConfiguredRoadmapPolicy` | The editors named in the configuration. |
| `Infrastructure\Listener\IdeaEventsListener` | Follows the supports, merges and deletions of phil/ideas-bundle. |
| `Integration\Notifications\NotifyIdeaAuthors` | Tells the authors of the linked ideas through phil/notifications-bundle. Registered when that bundle is. |
| `Integration\Notifications\RoadmapItemSubjects` | Names the item of a notification, with the address of its page. Registered with `NotifyIdeaAuthors`. |

## Services

| Service | Public |
|---|---|
| `Phil\RoadmapBundle\Application\Roadmap` | yes |
| `Phil\RoadmapBundle\Application\Links` | yes |
| `Phil\RoadmapBundle\Application\RoadmapPages` | yes |
| `Phil\RoadmapBundle\Application\RoadmapMaintenance` | yes |
| `Phil\RoadmapBundle\Domain\Contract\RoadmapRepositoryInterface` | yes, an alias of the store |
| `Phil\RoadmapBundle\Application\Contract\RoadmapPolicyInterface` | yes, an alias of the policy |
| `phil_roadmap.clock` | no |

| Template | Role |
|---|---|
| `@PhilRoadmap/roadmap.html.twig` | The three columns of a board. |
| `@PhilRoadmap/item.html.twig` | An item's page, with the ideas behind it. |
| `@PhilRoadmap/changelog.html.twig` | The items shipped, or dropped, the latest first. |
| `@PhilRoadmap/layout.html.twig` | The bundle's own layout. |
