<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Domain\Repository;

use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;

/**
 * Where the requests are kept.
 */
interface TicketRepository
{
    public function find(ConversationId $conversation): ?Ticket;

    /**
     * Keeps a new request.
     */
    public function add(Ticket $ticket): void;

    /**
     * Changes the request as it is kept now, no one else changing it meanwhile: the callable is given the request read
     * under a lock, and its queue, status, assignee and moments are written when it returns. An exception it throws
     * leaves the request as it was. The requester is never written.
     *
     * @param callable(Ticket): void $change
     *
     * @return ?Ticket the request changed, or null when it does not exist
     */
    public function change(ConversationId $conversation, callable $change): ?Ticket;

    /**
     * Notes an agent the help desk brings into the conversation of a request; noted already, nothing changes.
     */
    public function enter(ConversationId $conversation, ParticipantId $agent): void;

    /**
     * Removes the note of an agent, who left the conversation.
     */
    public function exit(ConversationId $conversation, ParticipantId $agent): void;

    /**
     * The agents the help desk brought into the conversation of a request.
     *
     * @return list<ParticipantId>
     */
    public function agents(ConversationId $conversation): array;

    /**
     * Every conversation the help desk brought an agent into.
     *
     * @return list<ConversationId>
     */
    public function conversationsOfAgent(ParticipantId $agent): array;

    /**
     * Up to `$limit` requests of the queues given, latest change first, those of a status or an assignee when given.
     *
     * @param list<QueueName> $queues
     * @param positive-int    $limit
     * @param int<0, max>     $offset
     *
     * @return list<Ticket>
     */
    public function inQueues(array $queues, ?Status $status, ?ParticipantId $assignee, int $limit, int $offset = 0): array;

    /**
     * Up to `$limit` requests of a requester, latest change first.
     *
     * @param positive-int $limit
     * @param int<0, max>  $offset
     *
     * @return list<Ticket>
     */
    public function ofRequester(ParticipantId $requester, int $limit, int $offset = 0): array;

    /**
     * Every request a participant is the requester or the assignee of.
     *
     * @return list<Ticket>
     */
    public function concerning(ParticipantId $participant): array;

    /**
     * Erases the participant from the requests: requester and assignee wiped where they are theirs, their notes as an
     * agent removed.
     *
     * @return int how many requests were changed
     */
    public function forget(ParticipantId $participant): int;
}
