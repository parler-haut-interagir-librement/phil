<?php

declare(strict_types=1);

namespace Phil\FeedImport;

use DateTimeImmutable;
use Phil\FeedImport\Feed\Enclosure;
use Phil\FeedImport\Feed\FeedEntry;
use Phil\Url\Url;

/**
 * An entry ready to become the application's content — a message of a space, an article, a link —, marked with its
 * source and its key: its canonical link, to the original on the other site, which the application shows and links
 * so the work stays credited to its author; its title in plain text; its summary and content in purified HTML; its
 * authors, dates, categories and enclosures. Only what the feed gives: the page behind the link is never fetched.
 */
final readonly class EntryDraft
{
    /**
     * @param list<string>    $authors
     * @param list<string>    $categories
     * @param list<Enclosure> $enclosures
     */
    public function __construct(
        public string $sourceId,
        public string $key,
        public ?string $id,
        public ?Url $link,
        public ?string $title,
        public ?string $summaryHtml,
        public ?string $contentHtml,
        public array $authors = [],
        public ?DateTimeImmutable $published = null,
        public ?DateTimeImmutable $updated = null,
        public array $categories = [],
        public array $enclosures = [],
    ) {
    }

    public static function of(string $sourceId, FeedEntry $entry, ?string $summaryHtml, ?string $contentHtml): self
    {
        return new self($sourceId, $entry->key(), $entry->id, $entry->link, $entry->title, $summaryHtml, $contentHtml, $entry->authors, $entry->published, $entry->updated, $entry->categories, $entry->enclosures);
    }

    /**
     * The HTML to show as the body: the content, or the summary when the feed gives only that.
     */
    public function bodyHtml(): ?string
    {
        return $this->contentHtml ?? $this->summaryHtml;
    }
}
