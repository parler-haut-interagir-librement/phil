<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Application\Message;

/**
 * Asks a worker to copy one property: its name in the configuration, nothing else.
 */
final readonly class CopySearchConsole
{
    public function __construct(
        public string $property,
    ) {
    }
}
