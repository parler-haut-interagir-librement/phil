<!-- phil-dev source-sha256=68a25659c65140e3b7b60d6372248598b702fdd6de72e0f5ab4eb97888809d1c -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\BookingBundle\PhilBookingBundle` | Le bundle : sa configuration `phil_booking` et ses services. |
| `Phil\BookingBundle\Application\Appointments` | Le service : départs libres, réservation, retenue, déplacement, annulation et absences, sur `Reservations`. |
| `Phil\BookingBundle\Application\AppointmentTypes` | Les types offerts, par identifiant, lus dans la configuration. |
| `Phil\BookingBundle\Application\Contract\AppointmentCharges` | Le port par lequel les frais sont prélevés. |
| `Phil\BookingBundle\Application\Exception\AppointmentRefused` | Une demande que le type refuse : type inconnu, durée non offerte, réservation d'un autre type, déplacement refusé, absence trop tôt. |
| `Phil\BookingBundle\Domain\ValueObject\AppointmentType` | Un type : sa ressource, ses durées, le pas de ses départs et sa politique. |
| `Phil\BookingBundle\Domain\ValueObject\CancellationPolicy` | Le préavis, les frais tardifs, les frais d'absence et si un déplacement est permis. |
| `Phil\BookingBundle\Domain\ValueObject\Charge` | Des frais dus : leur motif, leur réservation, leur titulaire, leur montant et leur clé d'idempotence. |
| `Phil\BookingBundle\Domain\ChargeReason` | `LateCancellation` ou `NoShow`. |
| `Phil\BookingBundle\Domain\Planning\RoomShortage` | Les salles qu'un programme de séances demande, et les plages où il en a trop peu. |
| `Phil\BookingBundle\Domain\Planning\Shortage` | Une de ces plages : son intervalle, les salles qui manquent à son sommet, les séances qui la touchent. |
| `Phil\BookingBundle\Domain\Planning\RoomOccupancy` | Le temps où chaque salle est prise, les chevauchements comptés une fois. |
| `Phil\BookingBundle\Domain\Planning\RoomTime` | Le temps d'une salle, en secondes et en minutes entières, avec la durée propre de chaque engagement. |
| `Phil\BookingBundle\Domain\Exception\BookingException` | L'interface que toute exception du bundle implémente. |
| `Phil\BookingBundle\Domain\Exception\InvalidDefinition` | Un type, une politique ou un programme de salles défini avec une valeur qu'il ne peut pas prendre. |
| `Phil\BookingBundle\Application\Contract\AwayPeriods` | Le port des absences. |
| `Phil\BookingBundle\Domain\ValueObject\AwayPeriod` | Une absence, avec sa note publique. |
| `Phil\BookingBundle\Application\GuestBookings` | Les rendez-vous de la page : réservation, dépôt, déplacement, annulation, absence. |
| `Phil\BookingBundle\Application\Invitations` | Les liens privés et les heures proposées. |
| `Phil\BookingBundle\Application\GuestLinks` | Les adresses signées. |
| `Phil\BookingBundle\Application\PageTypes` | Les types qui ont une page. |
| `Phil\BookingBundle\Application\SessionPackages` | Les forfaits de séances : vente, solde, usage. |
| `Phil\BookingBundle\Application\SlotWeeks` | Les départs libres d'une semaine. |
| `Phil\BookingBundle\Application\View\SlotWeek` | Une de ces semaines, avec ses voisines. |
| `Phil\BookingBundle\Application\View\SlotDay` | Les départs libres d'un jour. |
| `Phil\BookingBundle\Application\AppointmentCalendar` | Un rendez-vous en fichier iCalendar. |
| `Phil\BookingBundle\Application\Contract\AppointmentDeposits` | Le port des dépôts. |
| `Phil\BookingBundle\Application\Contract\AppointmentQuestions` | Le port des questions, sur `phil/forms-bundle`. |
| `Phil\BookingBundle\Application\Contract\CurrentHolder` | Le port de la personne connectée. |
| `Phil\BookingBundle\Application\Contract\SessionLedger` | Le port des soldes, sur `phil/commerce-stored-value-bundle`. |
| `Phil\BookingBundle\Application\Exception\GuestRefused` | Une demande de la page refusée, avec sa `reason`. |
| `Phil\BookingBundle\Domain\Event\AppointmentBooked` | Un rendez-vous de la page est réservé. |
| `Phil\BookingBundle\Domain\Event\AppointmentCancelled` | Un rendez-vous de la page est annulé, avec son motif. |
| `Phil\BookingBundle\Domain\CancellationReason` | Les motifs qu'un visiteur peut donner. |
| `Phil\BookingBundle\Domain\DepositState` | Les états d'un dépôt. |
| `Phil\BookingBundle\Domain\ProposalStatus` | Les états d'une proposition. |
| `Phil\BookingBundle\Domain\ValueObject\GuestDetails` | Le nom, l'adresse, la note et la langue d'un visiteur. |
| `Phil\BookingBundle\Domain\ValueObject\PageType` | Les options d'un type sur la page. |
| `Phil\BookingBundle\Domain\ValueObject\Deposit` | Un dépôt à prendre ou à rendre, avec ses clés d'idempotence. |
| `Phil\BookingBundle\Domain\Model\GuestAppointment` | Ce qui est gardé à côté d'une réservation ; table `phil_booking_appointment`. |
| `Phil\BookingBundle\Domain\Model\BookingLink` | Un lien privé ; table `phil_booking_link`. |
| `Phil\BookingBundle\Domain\Model\TimeProposal` | Des heures proposées ; table `phil_booking_proposal`. |
| `Phil\BookingBundle\Domain\Model\SessionPackage` | Un forfait ; table `phil_booking_package`. |
| `Phil\BookingBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |

| Service | Public | Rôle |
|---|---|---|
| `Phil\BookingBundle\Application\Appointments` | oui | Les rendez-vous, sur `Phil\ReservationBundle\Application\Reservations`. |
| `Phil\BookingBundle\Application\AppointmentTypes` | oui | Les types de `phil_booking.appointment_types`. |
| `Phil\BookingBundle\Application\GuestBookings` | oui | Avec la page. |
| `Phil\BookingBundle\Application\Invitations` | oui | Avec la page. |
| `Phil\BookingBundle\Application\GuestLinks` | oui | Avec la page. |
| `Phil\BookingBundle\Application\PageTypes` | oui | Avec la page. |
| `Phil\BookingBundle\Application\SlotWeeks` | oui | Avec la page. |
| `Phil\BookingBundle\Application\SessionPackages` | oui | Avec `packages: true`. |
