<?php

declare(strict_types=1);

namespace Phil\EasyRead\Event;

/**
 * Dispatched after a version was drafted, with identifiers only: the version, the content's key (`type:id`), the level
 * and the locale.
 */
final readonly class VersionDrafted
{
    public function __construct(
        public string $version,
        public string $content,
        public string $level,
        public string $locale,
    ) {
    }
}
