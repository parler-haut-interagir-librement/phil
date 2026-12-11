<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\HelpdeskBundle\Domain\ValueObject\MessageId;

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
     * The request of the first mail noted, in the order given.
     *
     * @param list<MessageId> $mails
     */
    public function find(array $mails): ?ConversationId;
}
