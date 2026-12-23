<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Application;

use Override;
use Phil\ConversationBundle\Application\Contract\ParticipantInteractions;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * The interactions of an application that keeps no blocks: everything goes through.
 */
final readonly class AllInteractions implements ParticipantInteractions
{
    #[Override]
    public function mayWrite(ParticipantId $author, ParticipantId $recipient): bool
    {
        return true;
    }

    #[Override]
    public function toNotify(ParticipantId $author, array $recipients, string $body): array
    {
        return $recipients;
    }
}
