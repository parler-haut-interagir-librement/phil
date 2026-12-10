<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

use DateTimeImmutable;

/**
 * A sitemap submitted for a property: its address, when it was submitted and last read, whether Google is still
 * reading it, whether it is an index of other sitemaps, its warnings and errors, and what it lists.
 */
final readonly class Sitemap
{
    /**
     * @param list<SitemapContent> $contents
     */
    public function __construct(
        public string $path,
        public ?string $type = null,
        public ?DateTimeImmutable $lastSubmitted = null,
        public ?DateTimeImmutable $lastDownloaded = null,
        public bool $pending = false,
        public bool $index = false,
        public int $warnings = 0,
        public int $errors = 0,
        public array $contents = [],
    ) {
    }

    public static function read(Answer $sitemap): self
    {
        return new self(
            $sitemap->string('path'),
            $sitemap->optionalString('type'),
            $sitemap->optionalInstant('lastSubmitted'),
            $sitemap->optionalInstant('lastDownloaded'),
            $sitemap->flag('isPending'),
            $sitemap->flag('isSitemapsIndex'),
            $sitemap->count('warnings'),
            $sitemap->count('errors'),
            array_map(SitemapContent::read(...), $sitemap->objects('contents')),
        );
    }

    /**
     * Whether Google found nothing wrong in it.
     */
    public function isHealthy(): bool
    {
        return 0 === $this->errors && 0 === $this->warnings;
    }
}
