<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

/**
 * What a sitemap lists of one kind — web pages, images, videos, news — and how many of them Google says are indexed,
 * when it still says so.
 */
final readonly class SitemapContent
{
    public function __construct(
        public string $type,
        public int $submitted,
        public ?int $indexed = null,
    ) {
    }

    public static function read(Answer $content): self
    {
        return new self($content->string('type'), $content->count('submitted'), $content->optionalCount('indexed'));
    }
}
