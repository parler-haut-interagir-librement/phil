# Reference

Every public type of the package, with its role. The names are under `Phil\EditorialCalendarBundle`.

| Type | Role |
|---|---|
| `PhilEditorialCalendarBundle` | The bundle: its configuration `phil_editorial_calendar`, its services and its Doctrine mapping. |
| `Application\EditorialPlanner` | Plans the items, their states, their moments and their batches. |
| `Application\ItemInput` | What a person says of an item. |
| `Application\Publications` | Publishes by hand, or what is due. |
| `Application\RunReport` | What a run published. |
| `Application\DispatchedEvents` | Hands the events to the dispatcher, and logs the listeners that fail. Internal. |
| `Application\EditorialRights` | What the answers of `CalendarAccess` allow. |
| `Application\EditorialFeeds` | The secret addresses and their stream. |
| `Application\CalendarPages` | What the pages show. |
| `Application\CalendarQuery` | The period and the filter asked for. |
| `Application\LocalTime` | The moments in the time zone of the calendar. |
| `Application\View\CalendarPage` | A period of the calendar. |
| `Application\Contract\ContentPublisher` | Port: publishes a content. |
| `Application\Contract\ContentLibrary` | Port: the titles and the addresses of the contents. |
| `Application\Contract\AuthorDirectory` | Port: the names of the authors. |
| `Application\Contract\CalendarAccess` | Port: the rights. |
| `Domain\Contract\CalendarRepository` | Port: where the items and the batches are kept. |
| `Domain\Contract\FeedTokenRepository` | Port: where the digests of the addresses are kept. |
| `Domain\Model\EditorialItem` | An item, in `phil_editorial_item`. |
| `Domain\Model\EditorialBatch` | A batch, in `phil_editorial_batch`. |
| `Domain\Model\FeedToken` | A secret address, in `phil_editorial_feed_token`. |
| `Domain\IdeaContent` | What stands for a content that does not exist yet. |
| `Domain\CalendarWindow` | The calendar between two moments. |
| `Domain\DueEntry` | An item or a batch whose moment has come. |
| `Domain\Enum\Refusal` | Why a request is refused, and its translation key. |
| `Domain\Exception\EditorialCalendarBundleException` | Every exception of the bundle. |
| `Domain\Exception\InputRefused` | A refusal, with its `Refusal`. |
| `Domain\Exception\NotFound` | The item or the batch does not exist. |
| `Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Infrastructure\Doctrine\DoctrineCalendarRepository` | The items and the batches in their tables. |
| `Infrastructure\Doctrine\DoctrineFeedTokenRepository` | The addresses in their table. |
| `Infrastructure\ScheduledTransitions\ScheduledTransitions` | Shows the transitions of `phil/scheduled-transitions-bundle`. |
| `Infrastructure\ScheduledTransitions\TransitionHandlerPublisher` | Publishes through the handlers of that bundle. |
| `Infrastructure\Security\VotersAccess` | Asks the voters. |
| `Infrastructure\Security\NoAccess` | Nobody sees the calendar, without `symfony/security-core`. |
| `Infrastructure\Console\PublishCommand` | The command `phil:editorial-calendar:publish`. |
| `Infrastructure\Http\CalendarController` | The calendar, the items without a date, the move of an item. |
| `Infrastructure\Http\ItemController` | The pages of an item. |
| `Infrastructure\Http\BatchController` | The pages of the batches. |
| `Infrastructure\Http\FeedController` | The page of the secret address. |
| `Infrastructure\Http\FeedFileController` | The iCalendar stream. |
| `Infrastructure\Privacy\EditorialCalendarPrivacy` | Export and erasure for `phil/privacy-bundle`, module `editorial_calendar`. |

The events of `Domain\Event` are listed in [Extension points](extension-points.md).

## Services

`EditorialPlanner`, `EditorialRights`, `Publications`, `CalendarPages`, `EditorialFeeds` and `LocalTime` are public, under
`Phil\EditorialCalendarBundle\Application`, and can be injected by their class. So can the ports `CalendarAccess`,
`CalendarRepository` and `FeedTokenRepository`.
