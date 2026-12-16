# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\LodgingBundle\PhilLodgingBundle` | The bundle: its configuration `phil_lodging` and its services. |
| `Phil\LodgingBundle\Application\Lodging` | The public service: open an event, register and withdraw stays, give beds by hand or by a plan, the two views, the rooms released, the purge. |
| `Phil\LodgingBundle\Application\Contract\LodgingStore` | Where events, stays and beds are kept. |
| `Phil\LodgingBundle\Application\Contract\RoomInventory` | The rooms and blocks of an event, given by the application. |
| `Phil\LodgingBundle\Application\Message\PurgeEndedEvents` | The message of the purge, carrying nothing. |
| `Phil\LodgingBundle\Application\Exception\StoredLodgingUnreadable` | A row of the store the bundle did not write. |
| `Phil\LodgingBundle\Domain\Identifier` | The rule of every identifier. |
| `Phil\LodgingBundle\Domain\BedKind` | The kind of a bed and how many it sleeps. |
| `Phil\LodgingBundle\Domain\RoomFeature` | What a room offers. |
| `Phil\LodgingBundle\Domain\LodgingNeed` | A need from the closed list, and the feature that meets it. |
| `Phil\LodgingBundle\Domain\BedRefusal` | Why a bed is refused. |
| `Phil\LodgingBundle\Domain\UnplacedReason` | Why a plan left a guest out. |
| `Phil\LodgingBundle\Domain\Exception\LodgingException` | Every exception the bundle throws on purpose. |
| `Phil\LodgingBundle\Domain\Exception\InvalidLodging` | A room, a stay or a request refused as given. |
| `Phil\LodgingBundle\Domain\Exception\BedUnavailable` | A bed refused, with its `BedCheck`. |
| `Phil\LodgingBundle\Domain\Service\BedBoard` | Checks a bed for a guest, on phil/reservation. |
| `Phil\LodgingBundle\Domain\Service\LodgingPlanner` | Plans the beds of the guests without one, on phil/assignment. |
| `Phil\LodgingBundle\Domain\Service\RoommateGroups` | The groups of guests who asked each other. |
| `Phil\LodgingBundle\Domain\Service\RoomingList` | The rooming list and the coordinator's list. |
| `Phil\LodgingBundle\Domain\ValueObject\StayDates` | The nights of a stay, as dates without an hour. |
| `Phil\LodgingBundle\Domain\ValueObject\Stay` | A guest's lodging request for an event. |
| `Phil\LodgingBundle\Domain\ValueObject\IntakePolicy` | The needs asked and the roommates allowed. |
| `Phil\LodgingBundle\Domain\ValueObject\LodgingEvent` | An event open to lodging and its last day. |
| `Phil\LodgingBundle\Domain\ValueObject\Room` | A room, its beds and features. |
| `Phil\LodgingBundle\Domain\ValueObject\Bed` | A bed, as a phil/reservation resource. |
| `Phil\LodgingBundle\Domain\ValueObject\RoomBlock` | Rooms a hotel holds until a release date. |
| `Phil\LodgingBundle\Domain\ValueObject\BedAssignment` | The bed a guest sleeps in for their nights. |
| `Phil\LodgingBundle\Domain\ValueObject\BedCheck` | The reasons a bed is refused and the guests in it. |
| `Phil\LodgingBundle\Domain\ValueObject\LodgingPlan` | The beds a plan gave, the guests it left out, its seed. |
| `Phil\LodgingBundle\Domain\ValueObject\UnplacedGuest` | A guest a plan left out, and why. |
| `Phil\LodgingBundle\Domain\ValueObject\RoomingRow` | A line of the rooming list. |
| `Phil\LodgingBundle\Domain\ValueObject\CoordinatorRow` | A line of the coordinator's list. |
| `Phil\LodgingBundle\Infrastructure\Doctrine\DbalLodgingStore` | The store in three Doctrine DBAL tables. |
| `Phil\LodgingBundle\Infrastructure\Doctrine\LodgingTables` | The tables, their columns and indexes. |
| `Phil\LodgingBundle\Infrastructure\Doctrine\LodgingSchemaListener` | Adds the tables to the schema the ORM generates. |
| `Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore` | The store in memory, for tests. |
| `Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory` | Rooms and blocks given by event; the default, empty. |
| `Phil\LodgingBundle\Infrastructure\Privacy\LodgingPrivacy` | The export and erasure of phil/privacy-bundle. |
| `Phil\LodgingBundle\Infrastructure\Console\PurgeCommand` | The command `phil:lodging:purge`. |
| `Phil\LodgingBundle\Infrastructure\Messenger\PurgeEndedEventsHandler` | The handler of `PurgeEndedEvents`. |
| `Phil\LodgingBundle\Infrastructure\Scheduler\LodgingSchedule` | The schedule `phil_lodging`. |

## Services

| Service | Public | Class |
|---|---|---|
| `Phil\LodgingBundle\Application\Lodging` | yes | `Lodging` |
| `Phil\LodgingBundle\Application\Contract\LodgingStore` | yes | alias of `DbalLodgingStore` or `InMemoryLodgingStore` |
| `Phil\LodgingBundle\Application\Contract\RoomInventory` | yes | alias of the service in `phil_lodging.inventory` |
| `phil_lodging.intake_policy` | no | `IntakePolicy` |
| `phil_lodging.clock` | no | the Symfony clock |
