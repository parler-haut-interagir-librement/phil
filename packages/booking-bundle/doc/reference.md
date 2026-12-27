# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\BookingBundle\PhilBookingBundle` | The bundle: its configuration `phil_booking` and its services. |
| `Phil\BookingBundle\Application\Appointments` | The service: free starts, booking, holding, moving, cancelling and no-shows, on `Reservations`. |
| `Phil\BookingBundle\Application\AppointmentTypes` | The types offered, by identifier, read from the configuration. |
| `Phil\BookingBundle\Application\Contract\AppointmentCharges` | The port the fees are charged through. |
| `Phil\BookingBundle\Application\Exception\AppointmentRefused` | A request the type refuses: unknown type, length not offered, another type's reservation, a move refused, a no-show too early. |
| `Phil\BookingBundle\Domain\ValueObject\AppointmentType` | A type: its resource, its lengths, the step of its starts and its policy. |
| `Phil\BookingBundle\Domain\ValueObject\CancellationPolicy` | The notice, the late fee, the no-show fee and whether a move is allowed. |
| `Phil\BookingBundle\Domain\ValueObject\Charge` | A fee owed: its reason, its reservation, its holder, its amount and its idempotency key. |
| `Phil\BookingBundle\Domain\ChargeReason` | `LateCancellation` or `NoShow`. |
| `Phil\BookingBundle\Domain\Planning\RoomShortage` | The rooms a plan of sessions needs, and the stretches when it has too few. |
| `Phil\BookingBundle\Domain\Planning\Shortage` | One such stretch: its span, the rooms missing at its peak, the sessions that meet it. |
| `Phil\BookingBundle\Domain\Planning\RoomOccupancy` | The time each room is taken, overlaps counted once. |
| `Phil\BookingBundle\Domain\Planning\RoomTime` | One room's time, in seconds and whole minutes, with each engagement's own length. |
| `Phil\BookingBundle\Domain\Exception\BookingException` | The interface every exception of the bundle implements. |
| `Phil\BookingBundle\Domain\Exception\InvalidDefinition` | A type, a policy or a room plan defined with a value it cannot take. |
| `Phil\BookingBundle\Application\Contract\AwayPeriods` | The port of the absences. |
| `Phil\BookingBundle\Domain\ValueObject\AwayPeriod` | One absence, with its public note. |
| `Phil\BookingBundle\Application\GuestBookings` | The appointments of the page: booking, deposit, move, cancellation, no-show. |
| `Phil\BookingBundle\Application\Invitations` | The private links and the proposed times. |
| `Phil\BookingBundle\Application\GuestLinks` | The signed addresses. |
| `Phil\BookingBundle\Application\PageTypes` | The types that have a page. |
| `Phil\BookingBundle\Application\SessionPackages` | The packages of sessions: sale, balance, use. |
| `Phil\BookingBundle\Application\SlotWeeks` | The free starts of a week. |
| `Phil\BookingBundle\Application\View\SlotWeek` | One such week, with its neighbours. |
| `Phil\BookingBundle\Application\View\SlotDay` | The free starts of one day. |
| `Phil\BookingBundle\Application\AppointmentCalendar` | An appointment as an iCalendar file. |
| `Phil\BookingBundle\Application\Contract\AppointmentDeposits` | The port of the deposits. |
| `Phil\BookingBundle\Application\Contract\AppointmentQuestions` | The port of the questions, on `phil/forms-bundle`. |
| `Phil\BookingBundle\Application\Contract\CurrentHolder` | The port of the person signed in. |
| `Phil\BookingBundle\Application\Contract\SessionLedger` | The port of the balances, on `phil/commerce-stored-value-bundle`. |
| `Phil\BookingBundle\Application\Exception\GuestRefused` | A request of the page refused, with its `reason`. |
| `Phil\BookingBundle\Domain\Event\AppointmentBooked` | An appointment of the page is booked. |
| `Phil\BookingBundle\Domain\Event\AppointmentCancelled` | An appointment of the page is cancelled, with its reason. |
| `Phil\BookingBundle\Domain\CancellationReason` | The reasons a visitor may give. |
| `Phil\BookingBundle\Domain\DepositState` | The states of a deposit. |
| `Phil\BookingBundle\Domain\ProposalStatus` | The states of a proposal. |
| `Phil\BookingBundle\Domain\ValueObject\GuestDetails` | The name, address, note and language of a visitor. |
| `Phil\BookingBundle\Domain\ValueObject\PageType` | The options of a type on the page. |
| `Phil\BookingBundle\Domain\ValueObject\Deposit` | A deposit to take or give back, with its idempotency keys. |
| `Phil\BookingBundle\Domain\Model\GuestAppointment` | What is kept beside a reservation; table `phil_booking_appointment`. |
| `Phil\BookingBundle\Domain\Model\BookingLink` | A private link; table `phil_booking_link`. |
| `Phil\BookingBundle\Domain\Model\TimeProposal` | Times proposed; table `phil_booking_proposal`. |
| `Phil\BookingBundle\Domain\Model\SessionPackage` | A package; table `phil_booking_package`. |
| `Phil\BookingBundle\Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |

| Service | Public | Role |
|---|---|---|
| `Phil\BookingBundle\Application\Appointments` | yes | The appointments, on `Phil\ReservationBundle\Application\Reservations`. |
| `Phil\BookingBundle\Application\AppointmentTypes` | yes | The types of `phil_booking.appointment_types`. |
| `Phil\BookingBundle\Application\GuestBookings` | yes | With the page. |
| `Phil\BookingBundle\Application\Invitations` | yes | With the page. |
| `Phil\BookingBundle\Application\GuestLinks` | yes | With the page. |
| `Phil\BookingBundle\Application\PageTypes` | yes | With the page. |
| `Phil\BookingBundle\Application\SlotWeeks` | yes | With the page. |
| `Phil\BookingBundle\Application\SessionPackages` | yes | With `packages: true`. |
