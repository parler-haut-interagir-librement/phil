<?php

declare(strict_types=1);

namespace Phil\PageProtection\Event;

use Phil\PageProtection\Gesture;

/**
 * A member lifted a protection. It carries identifiers only: the reason stays in the journal.
 */
final readonly class ProtectionLifted
{
    public function __construct(
        public string $subject,
        public Gesture $gesture,
        public string $actor,
    ) {
    }
}
