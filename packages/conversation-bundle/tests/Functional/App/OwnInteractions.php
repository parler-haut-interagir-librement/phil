<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Functional\App;

use Override;
use Phil\ConversationBundle\Application\Contract\ParticipantInteractions;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * An application's own blocks: nobody writes to Cy.
 */
final readonly class OwnInteractions implements ParticipantInteractions
{
    #[Override]
    public function mayWrite(ParticipantId $author, ParticipantId $recipient): bool
    {
        return 'cy' !== $recipient->value;
    }

    #[Override]
    public function toNotify(ParticipantId $author, array $recipients, string $body): array
    {
        return $recipients;
    }
}
