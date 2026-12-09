<?php

declare(strict_types=1);

namespace Phil\EasyRead\Event;

/**
 * Dispatched after a version was withdrawn, with identifiers only: the version and the content's key (`type:id`).
 */
final readonly class VersionWithdrawn
{
    public function __construct(
        public string $version,
        public string $content,
    ) {
    }
}
