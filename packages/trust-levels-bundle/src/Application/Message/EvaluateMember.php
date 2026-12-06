<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Application\Message;

/**
 * Evaluate one member from the activity: the message carries the member's identifier only.
 */
final readonly class EvaluateMember
{
    public function __construct(
        public string $member,
    ) {
    }
}
