<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\HelpdeskBundle\Domain\ValueObject\MessageId;
use Phil\HelpdeskBundle\Domain\ValueObject\NotedMail;

/**
 * Which request each email belongs to: the mails the application sent about a request and those it received in it, so
 * that a reply finds its request by `In-Reply-To` or `References`.
 */
interface MailThreadRepository
{
    /**
     * Notes that the mail belongs to the request. A mail noted already keeps its first request: a forged identifier
     * never moves a thread to another request.
     */
    public function note(MessageId $mail, ConversationId $conversation, DateTimeImmutable $at): void;

    /**
     * Notes the mail, then does the work it asks for, both or neither: a work that fails leaves the mail unnoted, and a
     * mail noted already does nothing.
     *
     * @param callable(): void $work
     *
     * @return bool whether the work was done, false for a mail noted already
     */
    public function claim(MessageId $mail, ConversationId $conversation, DateTimeImmutable $at, callable $work): bool;

    /**
     * The request of the first mail noted, in the order given.
     *
     * @param list<MessageId> $mails
     */
    public function find(array $mails): ?ConversationId;

    /**
     * The mails noted for the requests, the oldest note first.
     *
     * @param list<ConversationId> $conversations
     *
     * @return list<NotedMail>
     */
    public function ofRequests(array $conversations): array;

    /**
     * Forgets the mails noted for the requests.
     *
     * @param list<ConversationId> $conversations
     */
    public function forgetRequests(array $conversations): void;
}
