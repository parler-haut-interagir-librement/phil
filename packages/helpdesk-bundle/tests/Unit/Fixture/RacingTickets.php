<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Domain\Repository\TicketRepository;
use Phil\HelpdeskBundle\Domain\Ticket\Status;

/**
 * The store of the requests, where someone else acts once right before a request is changed, or an agent brought in.
 */
final class RacingTickets implements TicketRepository
{
    public function __construct(
        private readonly TicketRepository $tickets,
        private ?Closure $meanwhile,
        private readonly bool $entering = false,
    ) {
    }

    #[Override]
    public function find(ConversationId $conversation): ?Ticket
    {
        return $this->tickets->find($conversation);
    }

    #[Override]
    public function add(Ticket $ticket): void
    {
        $this->tickets->add($ticket);
    }

    #[Override]
    public function change(ConversationId $conversation, callable $change): ?Ticket
    {
        if (!$this->entering) {
            $this->act();
        }

        return $this->tickets->change($conversation, $change);
    }

    #[Override]
    public function enter(ConversationId $conversation, ParticipantId $agent): void
    {
        if ($this->entering) {
            $this->act();
        }

        $this->tickets->enter($conversation, $agent);
    }

    #[Override]
    public function exit(ConversationId $conversation, ParticipantId $agent): void
    {
        $this->tickets->exit($conversation, $agent);
    }

    #[Override]
    public function agents(ConversationId $conversation): array
    {
        return $this->tickets->agents($conversation);
    }

    #[Override]
    public function conversationsOfAgent(ParticipantId $agent): array
    {
        return $this->tickets->conversationsOfAgent($agent);
    }

    #[Override]
    public function inQueues(array $queues, ?Status $status, ?ParticipantId $assignee, int $limit, int $offset = 0): array
    {
        return $this->tickets->inQueues($queues, $status, $assignee, $limit, $offset);
    }

    #[Override]
    public function ofRequester(ParticipantId $requester, int $limit, int $offset = 0): array
    {
        return $this->tickets->ofRequester($requester, $limit, $offset);
    }

    #[Override]
    public function concerning(ParticipantId $participant): array
    {
        return $this->tickets->concerning($participant);
    }

    #[Override]
    public function forget(ParticipantId $participant): int
    {
        return $this->tickets->forget($participant);
    }

    private function act(): void
    {
        $meanwhile = $this->meanwhile;
        $this->meanwhile = null;
        $meanwhile?->__invoke();
    }
}
