<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Application\Port;

use Phil\ChatCommunity\Domain\Events\CommunityEvent;

interface ScheduledEventsGateway
{
    /**
     * @return string the event's id on the service
     */
    public function create(CommunityEvent $event): string;

    public function update(string $remoteId, CommunityEvent $event): void;

    public function cancel(string $remoteId, string $reason): void;

    /**
     * How many members marked themselves interested: an indication, never a registration.
     */
    public function interestedCount(string $remoteId): int;
}
