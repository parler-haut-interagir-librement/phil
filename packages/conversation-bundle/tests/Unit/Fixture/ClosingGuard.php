<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit\Fixture;

use Override;
use Phil\ConversationBundle\Application\Contract\WritingGuard;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * Keeps what it is asked, and refuses once closed.
 */
final class ClosingGuard implements WritingGuard
{
    /** @var list<array{string, string}> */
    public array $asked = [];

    public function __construct(private readonly bool $closed)
    {
    }

    #[Override]
    public function check(ConversationId $id, ParticipantId $author): void
    {
        $this->asked[] = [$id->value, $author->value];

        if ($this->closed) {
            throw WritingRefused::closed();
        }
    }
}
