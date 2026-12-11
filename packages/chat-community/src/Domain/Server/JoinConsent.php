<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\Server;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * A member's explicit agreement to be added to the server, the only way the site adds anyone: the application
 * records it, and shows it back on request.
 */
final readonly class JoinConsent
{
    public function __construct(
        public string $memberId,
        public DateTimeImmutable $givenAt,
    ) {
        if ('' === $memberId) {
            throw new InvalidArgumentException('A consent to join belongs to a member.');
        }
    }
}
