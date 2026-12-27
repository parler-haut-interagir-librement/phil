<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Event;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;

/**
 * A person set, moved or removed the dates of a content.
 */
final readonly class ExpiryPlanned
{
    public function __construct(
        public Publication $publication,
        public string $actor,
        public ?DateTimeImmutable $visibleFrom,
        public ?DateTimeImmutable $expiresAt,
        public ?string $action,
    ) {
    }
}
