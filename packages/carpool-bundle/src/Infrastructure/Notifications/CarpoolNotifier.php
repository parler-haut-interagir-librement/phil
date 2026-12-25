<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Notifications;

use Phil\CarpoolBundle\Domain\Event\RideCancelled;
use Phil\CarpoolBundle\Domain\Event\RideChanged;
use Phil\CarpoolBundle\Domain\Event\SeatAccepted;
use Phil\CarpoolBundle\Domain\Event\SeatDeclined;
use Phil\CarpoolBundle\Domain\Event\SeatProposed;
use Phil\CarpoolBundle\Domain\Event\SeatRequested;
use Phil\CarpoolBundle\Domain\Event\SeatWithdrawn;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Symfony\Component\Uid\Uuid;

/**
 * Tells the driver and the passengers what happened, through `phil/notifications-bundle`. Each notification is about
 * the ride, `carpool_ride:<id>`, or about the event once the ride is cancelled, `carpool_event:<id>`, and carries
 * identifiers only: `CarpoolSubjects` writes the rest when it is shown.
 *
 * Each event says that something changed, so none is a duplicate of another for the window of the notifications bundle:
 * two passengers who ask for the same ride, two changes of it, or a seat given again after a refusal the driver undid.
 *
 * A type left null, or not declared to the notifications bundle, sends nothing.
 */
final readonly class CarpoolNotifier
{
    public const string RIDE = 'carpool_ride';

    public const string EVENT = 'carpool_event';

    /** The events it listens to, by the key of their type in the configuration. */
    public const array EVENTS = [
        'seat_requested' => SeatRequested::class,
        'seat_proposed' => SeatProposed::class,
        'seat_accepted' => SeatAccepted::class,
        'seat_declined' => SeatDeclined::class,
        'seat_withdrawn' => SeatWithdrawn::class,
        'ride_changed' => RideChanged::class,
        'ride_cancelled' => RideCancelled::class,
    ];

    /**
     * @param array<string, string|null> $types the notification type of each event, by its key in `EVENTS`
     */
    public function __construct(
        private Notifications $notifications,
        private NotificationTypes $declared,
        private array $types,
    ) {
    }

    public function __invoke(SeatRequested|SeatProposed|SeatAccepted|SeatDeclined|SeatWithdrawn|RideChanged|RideCancelled $event): void
    {
        $type = $this->types[(string) array_search($event::class, self::EVENTS, true)] ?? null;
        $recipients = match (true) {
            $event instanceof SeatRequested, $event instanceof SeatWithdrawn => [$event->driver],
            $event instanceof RideChanged, $event instanceof RideCancelled => $event->passengers,
            default => [$event->passenger],
        };

        if (null === $type || [] === $recipients || !$this->declared->has($type)) {
            return;
        }

        $this->notifications->send(
            $type,
            $recipients,
            $event instanceof RideCancelled ? new SubjectReference(self::EVENT, $event->event) : new SubjectReference(self::RIDE, $event->ride),
            ['event' => $event->event],
            dedupeKey: Uuid::v7()->toRfc4122(),
        );
    }
}
