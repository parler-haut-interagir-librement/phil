<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Infrastructure\Conversation;

use Override;
use Phil\ConversationBundle\Application\Contract\WritingGuard;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Domain\Repository\TicketRepository;

/**
 * Closes the conversation of a closed request, also to a message written outside the help desk: the pages of
 * phil/conversation-bundle, a live chat. It reads the store alone, since `Helpdesk` needs the conversations it guards.
 */
final readonly class ClosedRequestGuard implements WritingGuard
{
    public function __construct(
        private TicketRepository $tickets,
    ) {
    }

    #[Override]
    public function check(ConversationId $id, ParticipantId $author): void
    {
        if (true === $this->tickets->find($id)?->status()->isClosed()) {
            throw WritingRefused::closed();
        }
    }
}
