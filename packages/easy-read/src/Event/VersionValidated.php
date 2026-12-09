<?php

declare(strict_types=1);

namespace Phil\EasyRead\Event;

/**
 * Dispatched after a version was validated by its reviews, with identifiers only: the version, the content's key
 * (`type:id`), the level and the locale. The version it supersedes, if any, is named too.
 */
final readonly class VersionValidated
{
    public function __construct(
        public string $version,
        public string $content,
        public string $level,
        public string $locale,
        public ?string $supersedes = null,
    ) {
    }
}
