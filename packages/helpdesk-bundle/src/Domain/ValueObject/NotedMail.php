<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;

/**
 * An email noted for a request, and when it was.
 */
final readonly class NotedMail
{
    public function __construct(
        public MessageId $mail,
        public ConversationId $conversation,
        public DateTimeImmutable $notedAt,
    ) {
    }
}
