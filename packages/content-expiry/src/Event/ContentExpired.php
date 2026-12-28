<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Event;

use Phil\ContentBundle\Application\Publication\Publication;

/**
 * A content reached its expiry date and its action was applied.
 */
final readonly class ContentExpired
{
    public function __construct(
        public Publication $publication,
        public string $action,
        public ?string $target,
    ) {
    }
}
