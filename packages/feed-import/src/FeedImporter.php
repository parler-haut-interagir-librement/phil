<?php

declare(strict_types=1);

namespace Phil\FeedImport;

use DateInterval;
use DateTimeImmutable;
use Phil\FeedImport\Exception\SourceUnavailable;
use Phil\FeedImport\Exception\UnreadableFeed;
use Phil\FeedImport\Feed\Feed;
use Phil\FeedImport\Feed\FeedEntry;
use Phil\FeedImport\Feed\FeedReader;
use Phil\FeedImport\Feed\RejectedEntry;
use Phil\FeedImport\Html\EntryHtml;
use Phil\FeedImport\Source\FailureKind;
use Phil\FeedImport\Source\FeedFetcher;
use Phil\FeedImport\Source\FeedSource;
use Phil\FeedImport\Source\FetchValidators;
use Phil\FeedImport\State\RefreshPolicy;
use Phil\FeedImport\State\SourceFailure;
use Phil\FeedImport\State\SourceState;
use Phil\FeedImport\State\SourceStateStore;
use Phil\Markup\Exception\InputTooLarge;
use Phil\Url\ShownAddress;
use Psr\Clock\ClockInterface;

/**
 * Reads a feed again and gives the drafts of what is new or changed since its last read.
 *
 * A feed is a window on the latest entries, not a whole: an entry that leaves it is not removed, and one seen before
 * is never imported twice. Entries are told apart by their identifier, then by their link when they have none; an
 * entry given twice in the same feed counts once. The HTML of each draft is purified by `EntryHtml`. A source that
 * fails keeps what it had seen, and its failure is dated; the refresh policy spaces the reads of a feed that fails or
 * does not change.
 *
 * The importer keeps nothing itself: the state of each source is behind its port.
 */
final readonly class FeedImporter
{
    public function __construct(
        private FeedFetcher $fetcher,
        private SourceStateStore $states,
        private EntryHtml $html,
        private ClockInterface $clock,
        private FeedReader $reader = new FeedReader(),
        private RefreshPolicy $policy = new RefreshPolicy(),
        private ImportRules $rules = new ImportRules(),
    ) {
    }

    public function refresh(FeedSource $source): ImportOutcome
    {
        $now = $this->clock->now();
        $state = $this->states->load($source->id) ?? new SourceState($source->id);

        try {
            $fetched = $this->fetcher->fetch($source, $state->validators);
        } catch (SourceUnavailable $sourceUnavailable) {
            return $this->failed($state, $sourceUnavailable, $now);
        }

        $body = $fetched->body;

        if (null === $body) {
            $state = $state->notModified($fetched->validators, $now);
            $this->states->save($state);

            return ImportOutcome::unchanged($state);
        }

        try {
            $feed = $this->reader->read($body, $fetched->url ?? $source->url);
        } catch (UnreadableFeed $unreadableFeed) {
            $message = \sprintf('"%s" is not a feed the reader accepts: %s', ShownAddress::of($source->url->toString()), $unreadableFeed->getMessage());

            return $this->failed($state, SourceUnavailable::of($unreadableFeed->tooLarge ? FailureKind::TooLarge : FailureKind::Invalid, $message, $unreadableFeed), $now);
        }

        return $this->apply($source, $state, $feed, $fetched->validators, $now);
    }

    /**
     * Imports a feed a WebSub hub sent for the source, once the application has verified the hub's signature: the same
     * as a read, without a request.
     *
     * @throws UnreadableFeed when the body is not a feed the reader accepts
     */
    public function receive(FeedSource $source, string $body): ImportOutcome
    {
        $state = $this->states->load($source->id) ?? new SourceState($source->id);
        $feed = $this->reader->read($body, $source->url);

        return $this->apply($source, $state, $feed, $state->validators, $this->clock->now());
    }

    /**
     * Reads again the sources that are due by the refresh policy, and leaves the others.
     *
     * @param iterable<FeedSource> $sources
     *
     * @return list<ImportOutcome> one per source read
     */
    public function refreshDue(iterable $sources): array
    {
        $outcomes = [];
        $now = $this->clock->now();

        foreach ($sources as $source) {
            if ($this->policy->isDue($this->states->load($source->id), $now)) {
                $outcomes[] = $this->refresh($source);
            }
        }

        return $outcomes;
    }

    private function failed(SourceState $state, SourceUnavailable $unavailable, DateTimeImmutable $now): ImportOutcome
    {
        $retryAfter = $unavailable->retryAfter;
        $retryAt = null === $retryAfter ? null : $now->add(new DateInterval(\sprintf('PT%dS', min($retryAfter, RefreshPolicy::MAX_SECONDS))));
        $state = $state->failed(new SourceFailure($unavailable->kind, $unavailable->getMessage(), $now, $unavailable->status), $retryAt);
        $this->states->save($state);

        return ImportOutcome::unchanged($state);
    }

    private function apply(FeedSource $source, SourceState $state, Feed $feed, FetchValidators $validators, DateTimeImmutable $now): ImportOutcome
    {
        $current = [];
        $new = [];
        $changed = [];

        foreach ($feed->entries as $entry) {
            $key = $entry->key();

            if (isset($current[$key])) {
                continue;
            }

            $current[$key] = $entry->fingerprint();
            $seen = $state->seen[$key] ?? null;

            if (null === $seen) {
                $new[] = $entry;
            } elseif (!hash_equals($seen, $current[$key])) {
                $changed[] = $entry;
            }
        }

        $kept = $this->kept($new, $now);
        $rejected = $feed->rejected;
        $added = $this->drafts($source, $kept, $rejected);
        $updated = $this->drafts($source, $changed, $rejected);
        $seen = \array_slice($current + $state->seen, 0, $this->rules->maxSeen, true);
        $state = $state->read($seen, $validators, $now, [] !== $added || [] !== $updated, $feed->ttl);
        $this->states->save($state);

        return ImportOutcome::read($state, $feed, $added, $updated, \count($new) - \count($kept), $rejected);
    }

    /**
     * The new entries the rules keep: those recent enough, the newest `maxNew` of them, oldest first.
     *
     * @param list<FeedEntry> $entries
     *
     * @return list<FeedEntry>
     */
    private function kept(array $entries, DateTimeImmutable $now): array
    {
        $maxAgeDays = $this->rules->maxAgeDays;

        if (null !== $maxAgeDays) {
            $oldest = $now->modify(\sprintf('-%d days', $maxAgeDays));
            $entries = array_filter($entries, static fn (FeedEntry $entry): bool => !$entry->date() instanceof DateTimeImmutable || $entry->date() >= $oldest);
        }

        // Newest first, an entry without a date after those with one, each in the order of the feed otherwise.
        // PHP orders null before any date: comparing b to a puts the entries without a date last.
        usort($entries, static fn (FeedEntry $a, FeedEntry $b): int => $b->date() <=> $a->date());

        return array_reverse(\array_slice($entries, 0, $this->rules->maxNew));
    }

    /**
     * @param list<FeedEntry>     $entries
     * @param list<RejectedEntry> $rejected the entries whose HTML the purifier refuses are added
     *
     * @return list<EntryDraft>
     */
    private function drafts(FeedSource $source, array $entries, array &$rejected): array
    {
        $drafts = [];

        foreach ($entries as $entry) {
            try {
                $drafts[] = EntryDraft::of($source->id, $entry, $this->html->clean($entry->summary, $entry->base), $this->html->clean($entry->content, $entry->base));
            } catch (InputTooLarge) {
                $rejected[] = new RejectedEntry($entry->position, RejectedEntry::TOO_LARGE);
            }
        }

        return $drafts;
    }
}
