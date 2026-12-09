<?php

declare(strict_types=1);

namespace Phil\FeedImport;

use Phil\FeedImport\Feed\Feed;
use Phil\FeedImport\Feed\RejectedEntry;
use Phil\FeedImport\State\SourceState;
use Phil\Url\Url;

/**
 * What one refresh of a source did: whether it read a feed, found nothing changed, or failed; the feed read; the
 * drafts of its new entries, oldest first, and of the entries it changed; the new entries skipped by the rules; the
 * entries refused; the WebSub hub it announces; and the state saved.
 */
final readonly class ImportOutcome
{
    /**
     * @param list<EntryDraft>    $added    the new entries, oldest first
     * @param list<EntryDraft>    $changed  the entries seen before that the feed changed, in the order of the feed
     * @param list<RejectedEntry> $rejected
     */
    private function __construct(
        public SourceState $state,
        public ?Feed $feed = null,
        public array $added = [],
        public array $changed = [],
        public int $skipped = 0,
        public array $rejected = [],
        public ?WebSubHint $webSub = null,
    ) {
    }

    /**
     * @param list<EntryDraft>    $added
     * @param list<EntryDraft>    $changed
     * @param list<RejectedEntry> $rejected
     */
    public static function read(SourceState $state, Feed $feed, array $added, array $changed, int $skipped, array $rejected): self
    {
        $hub = $feed->hubs[0] ?? null;

        return new self($state, $feed, $added, $changed, $skipped, $rejected, null !== $hub && $feed->self instanceof Url ? new WebSubHint($hub, $feed->self) : null);
    }

    public static function unchanged(SourceState $state): self
    {
        return new self($state);
    }

    public function wasRead(): bool
    {
        return $this->feed instanceof Feed;
    }

    public function isFailure(): bool
    {
        return $this->state->isFailing();
    }
}
