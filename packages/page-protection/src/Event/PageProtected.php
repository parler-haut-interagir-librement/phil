<?php

declare(strict_types=1);

namespace Phil\PageProtection\Event;

use Phil\PageProtection\Gesture;

/**
 * A protection was set or changed. It carries identifiers only: the reason stays in the journal.
 */
final readonly class PageProtected
{
    public function __construct(
        public string $subject,
        public Gesture $gesture,
        public string $level,
        public string $actor,
        public bool $changed,
    ) {
    }
}
