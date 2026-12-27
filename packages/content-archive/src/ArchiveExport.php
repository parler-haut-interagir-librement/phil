<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

/**
 * The archive written: the bytes of its ZIP file, and what to tell about its items.
 */
final readonly class ArchiveExport
{
    /**
     * @param list<Issue> $issues
     */
    public function __construct(
        public string $bytes,
        public array $issues,
    ) {
    }
}
