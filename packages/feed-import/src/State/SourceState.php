<?php

declare(strict_types=1);

namespace Phil\FeedImport\State;

use DateTimeImmutable;
use Phil\FeedImport\Source\FetchValidators;

/**
 * What the importer knows of a source between two reads: the entries it has seen, each key with its fingerprint; the
 * validators of the last answer; when it was last checked, last read, and last found new or changed entries; the
 * reads in a row that found nothing new; the cache time the feed asks for; its failure since, dated, with the failures
 * in a row; and the moment before which the source asked not to be read again. A failure keeps the entries seen.
 */
final readonly class SourceState
{
    /**
     * @param array<string, string> $seen by key, the fingerprint of each entry seen, the most recent first
     */
    public function __construct(
        public string $sourceId,
        public array $seen = [],
        public FetchValidators $validators = new FetchValidators(),
        public ?DateTimeImmutable $checkedAt = null,
        public ?DateTimeImmutable $succeededAt = null,
        public ?DateTimeImmutable $changedAt = null,
        public int $unchangedReads = 0,
        public ?int $ttl = null,
        public ?SourceFailure $failure = null,
        public int $failures = 0,
        public ?DateTimeImmutable $retryAt = null,
    ) {
    }

    /**
     * @param array<string, string> $seen
     * @param bool                  $changed whether the read found entries new or changed
     */
    public function read(array $seen, FetchValidators $validators, DateTimeImmutable $at, bool $changed, ?int $ttl): self
    {
        return new self($this->sourceId, $seen, $validators, $at, $at, $changed ? $at : $this->changedAt, $changed ? 0 : $this->unchangedReads + 1, $ttl);
    }

    public function notModified(FetchValidators $validators, DateTimeImmutable $at): self
    {
        return new self($this->sourceId, $this->seen, $validators, $at, $at, $this->changedAt, $this->unchangedReads + 1, $this->ttl);
    }

    public function failed(SourceFailure $failure, ?DateTimeImmutable $retryAt = null): self
    {
        return new self($this->sourceId, $this->seen, $this->validators, $failure->at, $this->succeededAt, $this->changedAt, $this->unchangedReads, $this->ttl, $failure, $this->failures + 1, $retryAt);
    }

    public function isFailing(): bool
    {
        return $this->failure instanceof SourceFailure;
    }
}
