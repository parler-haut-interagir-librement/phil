# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\ConventionBundle\PhilConventionBundle` | The bundle: its configuration `phil_convention` and its services. |
| `Application\Programme` | Rooms, slots, sessions, sign-ups, withdrawals, seats, a person's programme and the seats an order paid, under locks when given a `LockFactory`; tells its events to a PSR-14 dispatcher. Public service. |
| `Application\Import\ProgrammeImport` | Merges an imported programme into this one, never overwriting; returns an `ImportReport`. Public service. |
| `Application\Import\ImportedProgramme` | What a reader made of another platform's programme: its prefix, its sessions, those left out. |
| `Application\Import\ImportedSession` | A session as another platform gives it: source, title, start, end, room, tables, seats, language, fee, slot name. |
| `Application\Import\ImportReport` | What an import did: `created`, `unchanged`, `changed`, `missing`, `refused`, `skipped`. |
| `Application\Frab\FrabExport` | The programme as a frab schedule, `xml()` or `json()`. Public service. |
| `Application\Frab\FrabConference` | The acronym, title, time zone, version, address and event type of the schedule. |
| `Application\ProgrammeCalendar` | Publishes, updates and unpublishes the sessions as events of `phil/calendar-bundle`, and marks the event of a session cancelled; `draftOf()`. Public service when `calendar` is on. |
| `Application\SessionSeats` | The tables of a session, its waiting list and its free seats. |
| `Application\TableSeats` | A table: its number, game master, players, free seats, and whether it is playable. |
| `Domain\Contract\ProgrammeStore` | Where the programme is kept. Public alias of the store configured. |
| `Domain\Contract\PublicNames` | The name a person agreed to show in the frab export, implemented by the application. |
| `Domain\Contract\PublishedSessions` | Where the sessions are published, told of one that is cancelled. Alias of `ProgrammeCalendar` when `calendar` is on. |
| `Domain\Event\PaidSeatReleased` | A paid seat given up while its money is held: the sign-up, its order, the fee, the reason. |
| `Domain\Event\ReleaseReason` | `Withdrawn`, `SessionCancelled`, `Refunded`. |
| `Domain\Event\GameMasterWithdrew` | A game master left a table: the session, the table, the game master, its players. |
| `Domain\Role` | `Player` or `GameMaster`. |
| `Domain\ValueObject\Room` | A room, its tables and its venue. |
| `Domain\ValueObject\Slot` | A slot: a name and an `Interval` of `phil/reservation`. |
| `Domain\ValueObject\Session` | A session: its title, slot, room, tables, seats per table, language, calendar event, fee and source. |
| `Domain\ValueObject\SignUp` | A person signed up: role, table seated at or none, table asked for, when, and the order that paid it. |
| `Domain\ValueObject\Fee` | What a seat costs, in minor units of an ISO 4217 currency. |
| `Domain\Exception\ConventionException` | The interface of every exception of the bundle. |
| `Domain\Exception\InvalidProgramme` | A value the programme cannot hold, or a room or slot still in use. |
| `Domain\Exception\InvalidImport` | A programme from another platform refused whole. |
| `Domain\Exception\UnknownItem` | No room, slot, session or sign-up of that identifier. |
| `Domain\Exception\ProgrammeConflict` | A refusal that clashes with the programme: its `reason` and the `sessions` it clashes with. |
| `Domain\Exception\ConflictReason` | `RoomFull`, `PersonBusy`, `AlreadySignedUp`, `NoGameMasterSeat`. |
| `Infrastructure\Commerce\SessionSellables` | Resolves a seat of a paid session for `phil/commerce-bundle`. Registered with that bundle. |
| `Infrastructure\Commerce\SessionPurchases` | Signs the buyer up at `OrderPurchased`. Registered with that bundle. |
| `Infrastructure\Commerce\SessionRefunds` | Withdraws the seats a refund covers at `OrderRefunded`. Registered with that bundle. |
| `Infrastructure\Import\TabletopEventsReader` | Reads the events of the API of Tabletop.Events. |
| `Infrastructure\Doctrine\DbalProgrammeStore` | The store in Doctrine DBAL. |
| `Infrastructure\Doctrine\ProgrammeTables` | The five tables, added to a DBAL schema. |
| `Infrastructure\Doctrine\ProgrammeSchemaListener` | Adds the tables to the schema the ORM generates for their connection. |
| `Infrastructure\Memory\InMemoryProgrammeStore` | The store in memory, reset between requests. |

The namespaces of the table are under `Phil\ConventionBundle\`.
