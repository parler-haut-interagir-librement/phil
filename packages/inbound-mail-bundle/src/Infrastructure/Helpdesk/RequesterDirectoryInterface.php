<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Helpdesk;

use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * The application's answer to who wrote a mail to the help desk: the participant of an address, or null for an address
 * it does not know, whose mail `HelpdeskReplies` leaves to the moderation.
 */
interface RequesterDirectoryInterface
{
    /**
     * @param string $address the author's address, normalized, authenticated by the screening
     */
    public function requester(string $address): ?ParticipantId;
}
