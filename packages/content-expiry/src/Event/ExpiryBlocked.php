<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Event;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;

/**
 * The action of a content could not be applied at its date: the application's listener warns the team, each day until it
 * is applied, or its date moved or removed.
 */
final readonly class ExpiryBlocked
{
    /**
     * @param string|null $reviewer who answers for the content, when someone does
     * @param string|null $reason   why the last attempt failed, in English, without the details of an unexpected error; `null` when none was recorded
     */
    public function __construct(
        public Publication $publication,
        public ?string $reviewer,
        public string $action,
        public ?string $target,
        public DateTimeImmutable $expiresAt,
        public ?string $reason,
    ) {
    }
}
