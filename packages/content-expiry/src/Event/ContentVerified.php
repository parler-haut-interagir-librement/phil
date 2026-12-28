<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Event;

use Phil\ContentBundle\Application\Publication\Publication;

/**
 * A person attested that a content is still right in one language.
 */
final readonly class ContentVerified
{
    public function __construct(
        public Publication $publication,
        public string $actor,
        public int $version,
    ) {
    }
}
