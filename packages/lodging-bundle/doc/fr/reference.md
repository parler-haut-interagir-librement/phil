<!-- phil-dev source-sha256=ba9b2d51c85666cf5ebcf718e764a92b0d8f5b3b4a60818c28fa1865bc2a8d8d -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\LodgingBundle\PhilLodgingBundle` | Le bundle : sa configuration `phil_lodging` et ses services. |
| `Phil\LodgingBundle\Application\Lodging` | Le service public : ouvrir un événement, inscrire et retirer des séjours, donner des lits à la main ou par un plan, les deux vues, les chambres libérées, la purge. |
| `Phil\LodgingBundle\Application\Contract\LodgingStore` | Où sont gardés les événements, les séjours et les lits. |
| `Phil\LodgingBundle\Application\Contract\RoomInventory` | Les chambres et les blocs d'un événement, donnés par l'application. |
| `Phil\LodgingBundle\Application\Message\PurgeEndedEvents` | Le message de la purge, qui ne porte rien. |
| `Phil\LodgingBundle\Application\Exception\StoredLodgingUnreadable` | Une ligne du stockage que le bundle n'a pas écrite. |
| `Phil\LodgingBundle\Domain\Identifier` | La règle de chaque identifiant. |
| `Phil\LodgingBundle\Domain\BedKind` | Le type d'un lit et combien il en couche. |
| `Phil\LodgingBundle\Domain\RoomFeature` | Ce qu'offre une chambre. |
| `Phil\LodgingBundle\Domain\LodgingNeed` | Un besoin de la liste fermée, et la caractéristique qui y répond. |
| `Phil\LodgingBundle\Domain\BedRefusal` | Pourquoi un lit est refusé. |
| `Phil\LodgingBundle\Domain\UnplacedReason` | Pourquoi un plan a laissé un invité de côté. |
| `Phil\LodgingBundle\Domain\Exception\LodgingException` | Chaque exception que le bundle lance exprès. |
| `Phil\LodgingBundle\Domain\Exception\InvalidLodging` | Une chambre, un séjour ou une demande refusés tels quels. |
| `Phil\LodgingBundle\Domain\Exception\BedUnavailable` | Un lit refusé, avec son `BedCheck`. |
| `Phil\LodgingBundle\Domain\Service\BedBoard` | Vérifie un lit pour un invité, sur phil/reservation. |
| `Phil\LodgingBundle\Domain\Service\LodgingPlanner` | Planifie les lits des invités qui n'en ont pas, sur phil/assignment. |
| `Phil\LodgingBundle\Domain\Service\RoommateGroups` | Les groupes d'invités qui se sont demandés. |
| `Phil\LodgingBundle\Domain\Service\RoomingList` | La liste d'hébergement et la liste du responsable. |
| `Phil\LodgingBundle\Domain\ValueObject\StayDates` | Les nuits d'un séjour, en dates sans heure. |
| `Phil\LodgingBundle\Domain\ValueObject\Stay` | La demande d'hébergement d'un invité pour un événement. |
| `Phil\LodgingBundle\Domain\ValueObject\IntakePolicy` | Les besoins demandés et les colocataires permis. |
| `Phil\LodgingBundle\Domain\ValueObject\LodgingEvent` | Un événement ouvert à l'hébergement et son dernier jour. |
| `Phil\LodgingBundle\Domain\ValueObject\Room` | Une chambre, ses lits et ses caractéristiques. |
| `Phil\LodgingBundle\Domain\ValueObject\Bed` | Un lit, comme ressource de phil/reservation. |
| `Phil\LodgingBundle\Domain\ValueObject\RoomBlock` | Des chambres qu'un hôtel réserve jusqu'à une date de libération. |
| `Phil\LodgingBundle\Domain\ValueObject\BedAssignment` | Le lit où dort un invité pour ses nuits. |
| `Phil\LodgingBundle\Domain\ValueObject\BedCheck` | Les raisons de refuser un lit et les invités qui y sont. |
| `Phil\LodgingBundle\Domain\ValueObject\LodgingPlan` | Les lits qu'un plan a donnés, les invités laissés de côté, sa graine. |
| `Phil\LodgingBundle\Domain\ValueObject\UnplacedGuest` | Un invité qu'un plan a laissé de côté, et pourquoi. |
| `Phil\LodgingBundle\Domain\ValueObject\RoomingRow` | Une ligne de la liste d'hébergement. |
| `Phil\LodgingBundle\Domain\ValueObject\CoordinatorRow` | Une ligne de la liste du responsable. |
| `Phil\LodgingBundle\Infrastructure\Doctrine\DbalLodgingStore` | Le stockage dans trois tables Doctrine DBAL. |
| `Phil\LodgingBundle\Infrastructure\Doctrine\LodgingTables` | Les tables, leurs colonnes et leurs index. |
| `Phil\LodgingBundle\Infrastructure\Doctrine\LodgingSchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore` | Le stockage en mémoire, pour les tests. |
| `Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory` | Chambres et blocs donnés par événement ; par défaut, vide. |
| `Phil\LodgingBundle\Infrastructure\Privacy\LodgingPrivacy` | L'export et l'effacement de phil/privacy-bundle. |
| `Phil\LodgingBundle\Infrastructure\Console\PurgeCommand` | La commande `phil:lodging:purge`. |
| `Phil\LodgingBundle\Infrastructure\Messenger\PurgeEndedEventsHandler` | Le gestionnaire de `PurgeEndedEvents`. |
| `Phil\LodgingBundle\Infrastructure\Scheduler\LodgingSchedule` | L'horaire `phil_lodging`. |

## Services

| Service | Public | Classe |
|---|---|---|
| `Phil\LodgingBundle\Application\Lodging` | oui | `Lodging` |
| `Phil\LodgingBundle\Application\Contract\LodgingStore` | oui | alias de `DbalLodgingStore` ou de `InMemoryLodgingStore` |
| `Phil\LodgingBundle\Application\Contract\RoomInventory` | oui | alias du service de `phil_lodging.inventory` |
| `phil_lodging.intake_policy` | non | `IntakePolicy` |
| `phil_lodging.clock` | non | l'horloge de Symfony |
