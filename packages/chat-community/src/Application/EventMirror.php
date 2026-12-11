<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application;

use Phil\ChatCommunity\Application\Port\MirroredEvents;
use Phil\ChatCommunity\Application\Port\ScheduledEventsGateway;
use Phil\ChatCommunity\Domain\Events\CommunityEvent;

/**
 * Mirrors site events on the service, one way: the site creates, moves and cancels them, the service only shows
 * them. A cancellation is always the site's explicit act.
 */
final readonly class EventMirror
{
    public function __construct(
        private ScheduledEventsGateway $gateway,
        private MirroredEvents $mirrored,
    ) {
    }

    /**
     * @return string|null the event's id on the service; null once it is cancelled
     */
    public function mirror(CommunityEvent $event, string $cancellationReason = 'Cancelled on the site'): ?string
    {
        $remoteId = $this->mirrored->remoteIdOf($event->siteId);

        if ($event->cancelled) {
            if (null !== $remoteId) {
                $this->gateway->cancel($remoteId, $cancellationReason);
                // A cancelled event cannot change any more on the service: one scheduled again is mirrored anew.
                $this->mirrored->forget($event->siteId);
            }

            return null;
        }

        if (null !== $remoteId) {
            $this->gateway->update($remoteId, $event);

            return $remoteId;
        }

        $remoteId = $this->gateway->create($event);
        $this->mirrored->remember($event->siteId, $remoteId);

        return $remoteId;
    }

    public function interestedCount(string $siteId): ?int
    {
        $remoteId = $this->mirrored->remoteIdOf($siteId);

        return null === $remoteId ? null : $this->gateway->interestedCount($remoteId);
    }
}
