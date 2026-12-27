# Reference

Every public type of the package, with its role. The names are under `Phil\CarpoolBundle`.

| Type | Role |
|---|---|
| `PhilCarpoolBundle` | The bundle: its configuration `phil_carpool`, its services and its Doctrine mapping. |
| `Application\CarpoolEvents` | Opens, changes and removes the carpool of an event; purges those that ended. |
| `Application\Rides` | Offers, changes and cancels rides. |
| `Application\Seats` | Asks for seats, accepts, declines, gives them back. |
| `Application\WaitingList` | Joins and leaves the waiting list; proposes places. |
| `Application\CarpoolBoard` | What each reader sees of the carpool of an event. |
| `Application\CostSharing` | The ceiling of what the passengers of a car pay together. |
| `Application\AreaLocator` | Finds the rounded coordinates of an area by its name. |
| `Application\Contract\MemberIdentity` | Port: who reads. |
| `Application\Contract\EventAccess` | Port: who takes part in an event, who is of its team. |
| `Application\Contract\MemberDirectory` | Port: the names shown. |
| `Application\Contract\MemberMeetings` | Port: who is not to share a car. |
| `Application\Contract\MessageLinks` | Port: the page to write to a member. |
| `Application\Message\PurgeEndedEvents` | Messenger message: purge the events that ended. |
| `Application\View\RideCard` | A ride as every participant reads it. |
| `Application\View\RidePage` | A page of the rides found. |
| `Application\View\RideView` | A ride as one member reads it. |
| `Application\View\RequestLine` | A request as the driver reads it. |
| `Application\View\MyCarpool` | What a member drives, asked for and waits for. |
| `Application\View\MySeat` | Seats a member asked for, or was proposed. |
| `Application\View\WaitingLine` | Someone who waits for a ride. |
| `Application\View\TeamView` | The carpool as the team of the event reads it. |
| `Domain\Model\CarpoolEvent` | An event, in `phil_carpool_event`. |
| `Domain\Model\Ride` | A ride, in `phil_carpool_ride`. |
| `Domain\Model\SeatRequest` | A request for seats, in `phil_carpool_request`. |
| `Domain\Model\WaitingPassenger` | Someone who waits, in `phil_carpool_waiting`. |
| `Domain\Model\Area` | A neighbourhood or a town, with rounded coordinates. |
| `Domain\ValueObject\RideOffer` | What a driver says of a ride. |
| `Domain\Enum\Direction` | To the event, or from it. |
| `Domain\Enum\RideFeature` | What a car offers. |
| `Domain\Enum\RequestStatus` | Proposed, pending, accepted or declined. |
| `Domain\Enum\Refusal` | Why something is refused, and its translation. |
| `Domain\Contract\CarpoolRepository` | Where everything is kept, and the lock of an event. |
| `Domain\Event\RideOffered` | A ride is offered. |
| `Domain\Event\RideChanged` | A ride changed. |
| `Domain\Event\RideCancelled` | A ride no longer takes place. |
| `Domain\Event\SeatRequested` | A passenger asks for seats. |
| `Domain\Event\SeatProposed` | The team proposes a place. |
| `Domain\Event\SeatAccepted` | The driver gave the seats. |
| `Domain\Event\SeatDeclined` | The driver said no, or took the seats back. |
| `Domain\Event\SeatWithdrawn` | A passenger no longer comes. |
| `Domain\Event\PassengerWaiting` | Someone joined the waiting list. |
| `Domain\Exception\CarpoolException` | Every exception of the package. |
| `Domain\Exception\InputRefused` | A rule is broken; `refusal` says which. |
| `Domain\Exception\NotFound` | Nothing there, or nothing for who asks. |
| `Infrastructure\Doctrine\DoctrineCarpoolRepository` | The storage in Doctrine ORM. |
| `Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Infrastructure\Security\SignedInMember` | The user signed in, as the member. |
| `Infrastructure\Security\VotedEventAccess` | The access by the voters: `PHIL_CARPOOL_JOIN`, `PHIL_CARPOOL_TEAM`. |
| `Infrastructure\UserBlocks\BlockedMembers` | The blocks of `phil/user-blocks`. |
| `Infrastructure\Conversation\ConversationLinks` | The page to write to a member of `phil/conversation-bundle`. |
| `Infrastructure\Notifications\CarpoolNotifier` | Sends the notifications. |
| `Infrastructure\Notifications\CarpoolSubjects` | Gives their label and their page. |
| `Infrastructure\Privacy\CarpoolPrivacy` | The export and the erasure with `phil/privacy-bundle`. |
| `Infrastructure\Http\BoardController` | The pages of the rides, of a member and of the waiting list. |
| `Infrastructure\Http\RideController` | The pages of a ride and its forms. |
| `Infrastructure\Http\TeamController` | The page of the team. |
| `Infrastructure\Console\PurgeCommand` | The command `phil:carpool:purge`. |
| `Infrastructure\Messenger\PurgeEndedEventsHandler` | Handles `PurgeEndedEvents`. |
| `Infrastructure\Scheduler\CarpoolSchedule` | The schedule `phil_carpool`. |
