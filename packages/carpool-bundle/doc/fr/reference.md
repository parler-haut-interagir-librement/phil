<!-- phil-dev source-sha256=01fa651bbf5771213ac642898c72483db4c9ca2133bafeb9b631da7cdb037cf9 -->
# Référence

Chaque type public du paquet, avec son rôle. Les noms sont sous `Phil\CarpoolBundle`.

| Type | Rôle |
|---|---|
| `PhilCarpoolBundle` | Le bundle : sa configuration `phil_carpool`, ses services et son mappage Doctrine. |
| `Application\CarpoolEvents` | Ouvre, modifie et supprime le covoiturage d'un événement ; purge ceux qui sont finis. |
| `Application\Rides` | Offre, modifie et annule des trajets. |
| `Application\Seats` | Demande des places, accepte, refuse, les rend. |
| `Application\WaitingList` | Inscrit à la liste d'attente et en retire ; propose des places. |
| `Application\CarpoolBoard` | Ce que chaque lecteur voit du covoiturage d'un événement. |
| `Application\CostSharing` | Le plafond de ce que paient ensemble les passagers d'une voiture. |
| `Application\AreaLocator` | Trouve les coordonnées arrondies d'un endroit par son nom. |
| `Application\Contract\MemberIdentity` | Port : qui lit. |
| `Application\Contract\EventAccess` | Port : qui participe à un événement, qui est de son équipe. |
| `Application\Contract\MemberDirectory` | Port : les noms affichés. |
| `Application\Contract\MemberMeetings` | Port : qui ne partage pas une voiture. |
| `Application\Contract\MessageLinks` | Port : la page pour écrire à un membre. |
| `Application\Message\PurgeEndedEvents` | Message Messenger : purger les événements finis. |
| `Application\View\RideCard` | Un trajet comme le lit chaque participant. |
| `Application\View\RidePage` | Une page des trajets trouvés. |
| `Application\View\RideView` | Un trajet comme le lit un membre précis. |
| `Application\View\RequestLine` | Une demande comme la lit la personne au volant. |
| `Application\View\MyCarpool` | Ce qu'un membre conduit, a demandé et attend. |
| `Application\View\MySeat` | Des places qu'un membre a demandées, ou qu'on lui propose. |
| `Application\View\WaitingLine` | Une personne qui attend un trajet. |
| `Application\View\TeamView` | Le covoiturage comme le lit l'équipe de l'événement. |
| `Domain\Model\CarpoolEvent` | Un événement, dans `phil_carpool_event`. |
| `Domain\Model\Ride` | Un trajet, dans `phil_carpool_ride`. |
| `Domain\Model\SeatRequest` | Une demande de places, dans `phil_carpool_request`. |
| `Domain\Model\WaitingPassenger` | Une personne qui attend, dans `phil_carpool_waiting`. |
| `Domain\Model\Area` | Un quartier ou une ville, avec des coordonnées arrondies. |
| `Domain\ValueObject\RideOffer` | Ce qu'une personne au volant dit d'un trajet. |
| `Domain\Enum\Direction` | Vers l'événement, ou au retour. |
| `Domain\Enum\RideFeature` | Ce qu'offre une voiture. |
| `Domain\Enum\RequestStatus` | Proposée, en attente, acceptée ou refusée. |
| `Domain\Enum\Refusal` | Pourquoi une chose est refusée, et sa traduction. |
| `Domain\Contract\CarpoolRepository` | Où tout est gardé, et le verrou d'un événement. |
| `Domain\Event\RideOffered` | Un trajet est offert. |
| `Domain\Event\RideChanged` | Un trajet a changé. |
| `Domain\Event\RideCancelled` | Un trajet n'a plus lieu. |
| `Domain\Event\SeatRequested` | Un passager demande des places. |
| `Domain\Event\SeatProposed` | L'équipe propose une place. |
| `Domain\Event\SeatAccepted` | Les places sont données. |
| `Domain\Event\SeatDeclined` | Les places sont refusées, ou reprises. |
| `Domain\Event\SeatWithdrawn` | Un passager ne vient plus. |
| `Domain\Event\PassengerWaiting` | Une personne s'est inscrite à la liste d'attente. |
| `Domain\Exception\CarpoolException` | Toute exception du paquet. |
| `Domain\Exception\InputRefused` | Une règle n'est pas respectée ; `refusal` dit laquelle. |
| `Domain\Exception\NotFound` | Rien là, ou rien pour qui le demande. |
| `Infrastructure\Doctrine\DoctrineCarpoolRepository` | Le stockage dans Doctrine ORM. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Infrastructure\Security\SignedInMember` | L'utilisateur connecté, comme membre. |
| `Infrastructure\Security\VotedEventAccess` | L'accès par les voteurs : `PHIL_CARPOOL_JOIN`, `PHIL_CARPOOL_TEAM`. |
| `Infrastructure\UserBlocks\BlockedMembers` | Les blocages de `phil/user-blocks`. |
| `Infrastructure\Conversation\ConversationLinks` | La page de `phil/conversation-bundle` pour écrire à un membre. |
| `Infrastructure\Notifications\CarpoolNotifier` | Envoie les notifications. |
| `Infrastructure\Notifications\CarpoolSubjects` | Donne leur libellé et leur page. |
| `Infrastructure\Privacy\CarpoolPrivacy` | L'export et l'effacement avec `phil/privacy-bundle`. |
| `Infrastructure\Http\BoardController` | Les pages des trajets, d'un membre et de la liste d'attente. |
| `Infrastructure\Http\RideController` | Les pages d'un trajet et ses formulaires. |
| `Infrastructure\Http\TeamController` | La page de l'équipe. |
| `Infrastructure\Console\PurgeCommand` | La commande `phil:carpool:purge`. |
| `Infrastructure\Messenger\PurgeEndedEventsHandler` | Traite `PurgeEndedEvents`. |
| `Infrastructure\Scheduler\CarpoolSchedule` | L'horaire `phil_carpool`. |
