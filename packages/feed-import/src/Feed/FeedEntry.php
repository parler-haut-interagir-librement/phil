<?php

declare(strict_types=1);

namespace Phil\FeedImport\Feed;

use DateTimeImmutable;
use Phil\Url\Url;

/**
 * An entry as the feed gives it, before anything is purified: its identifier, its link, its title in plain text, its
 * summary and its content in HTML as written, its authors, dates, categories and enclosures, and the address its
 * relative addresses resolve against.
 *
 * Its key tells it from the other entries of the feed across reads: its identifier, or its link when it has none, or
 * a digest of its title, date and text when it has neither. Its fingerprint changes when the feed changes it.
 */
final readonly class FeedEntry
{
    /** The longest key kept as written; a longer one is replaced by its digest. */
    public const int MAX_KEY_BYTES = 255;

    /**
     * @param list<string>    $authors
     * @param list<string>    $categories
     * @param list<Enclosure> $enclosures
     */
    public function __construct(
        public int $position,
        public ?string $id = null,
        public ?Url $link = null,
        public ?string $title = null,
        public ?string $summary = null,
        public ?string $content = null,
        public array $authors = [],
        public ?DateTimeImmutable $published = null,
        public ?DateTimeImmutable $updated = null,
        public array $categories = [],
        public array $enclosures = [],
        public ?string $base = null,
    ) {
    }

    public function key(): string
    {
        [$kind, $value] = match (true) {
            null !== $this->id => ['id', $this->id],
            $this->link instanceof Url => ['link', $this->link->toString()],
            default => ['text', hash('sha256', implode("\n", [$this->title, $this->published?->format('U'), $this->summary, $this->content]))],
        };
        $key = $kind.':'.$value;

        return \strlen($key) <= self::MAX_KEY_BYTES ? $key : $kind.'#'.hash('sha256', $value);
    }

    /**
     * A digest of what a reader sees of the entry: a changed title, text, link or update date changes it.
     */
    public function fingerprint(): string
    {
        return hash('sha256', implode("\x1F", [$this->link?->toString(), $this->title, $this->summary, $this->content, $this->updated?->format('U')]));
    }

    /**
     * When the entry was published, or updated when the feed gives no publication date.
     */
    public function date(): ?DateTimeImmutable
    {
        return $this->published ?? $this->updated;
    }
}
