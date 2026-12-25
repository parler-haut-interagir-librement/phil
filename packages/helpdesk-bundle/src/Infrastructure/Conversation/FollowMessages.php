<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Infrastructure\Conversation;

use Phil\ConversationBundle\Application\Event\MessageSent;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Application\Helpdesk;

/**
 * Has the help desk follow every message of its requests, wherever it was written.
 */
final readonly class FollowMessages
{
    public function __construct(
        private Helpdesk $helpdesk,
    ) {
    }

    public function __invoke(MessageSent $event): void
    {
        $this->helpdesk->follow(ConversationId::fromString($event->conversation), ParticipantId::fromString($event->author));
    }
}
