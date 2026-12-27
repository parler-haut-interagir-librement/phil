<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Event;

use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Record\ClosureReason;

/**
 * Nothing more is planned for a content; the reason says why an announced publication never came.
 */
final readonly class ExpiryClosed
{
    public function __construct(
        public Publication $publication,
        public ClosureReason $reason,
    ) {
    }
}
