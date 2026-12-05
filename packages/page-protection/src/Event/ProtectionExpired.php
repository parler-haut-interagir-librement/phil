<?php

declare(strict_types=1);

namespace Phil\PageProtection\Event;

use Phil\PageProtection\Gesture;

/**
 * A protection reached its end and the purge removed it.
 */
final readonly class ProtectionExpired
{
    public function __construct(
        public string $subject,
        public Gesture $gesture,
    ) {
    }
}
