<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\Moderation;

use DateTimeImmutable;

/**
 * A restriction the chat service reports on a member. A service may keep the end of a restriction in its answer once
 * it has passed: the end decides, not its presence.
 */
final readonly class Sanction
{
    /**
     * @param DateTimeImmutable|null $endsAt null when the sanction has no end
     */
    public function __construct(
        public string $memberId,
        public SanctionKind $kind,
        public ?DateTimeImmutable $endsAt,
    ) {
    }

    public function isActiveAt(DateTimeImmutable $now): bool
    {
        return !$this->endsAt instanceof DateTimeImmutable || $this->endsAt > $now;
    }
}
