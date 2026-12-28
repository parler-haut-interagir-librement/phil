<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Internal;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRules;

/**
 * Opens the record of a content and dates its next verification.
 *
 * @internal
 */
final readonly class Records
{
    public function __construct(
        private ExpiryStore $store,
        private ExpiryRules $rules,
    ) {
    }

    /**
     * The record kept, or a new one, not saved yet; the closed one of a content that is back is open again, without
     * its expiry.
     */
    public function open(Publication $publication, DateTimeImmutable $now): ExpiryRecord
    {
        $record = $this->store->find($publication);

        return match (true) {
            !$record instanceof ExpiryRecord => new ExpiryRecord($publication),
            $record->isClosed() => $record->restored(Instant::of($now)),
            default => $record,
        };
    }

    /**
     * The record of a content that is online, followed from now unless it already is. The end of its verification is dated
     * again when it was left out while readers did not see the content.
     */
    public function followed(ExpiryRecord $record, DateTimeImmutable $now): ExpiryRecord
    {
        $record = $record->trackedAt instanceof DateTimeImmutable ? $record : $record->trackedFrom(Instant::of($now));

        return $record->nextReviewAt instanceof DateTimeImmutable ? $record : $this->dated($record, $now);
    }

    /**
     * The record with the end of its verification, counted from the last one, else from when the content is followed,
     * else from now.
     */
    public function dated(ExpiryRecord $record, DateTimeImmutable $now): ExpiryRecord
    {
        $rule = $this->rules->for($record->publication->reference->resourceKey);
        $every = $record->reviewEveryDays ?? $rule->reviewEveryDays;

        if (null === $every) {
            return $record->dueForReview(null, null);
        }

        $from = $record->verifiedAt ?? $record->trackedAt ?? $now;

        // A delay longer than the verification itself would remind the reviewer at once, every time.
        return $record->dueForReview(Instant::plusDays($from, $every - min($rule->remindDaysBefore, $every - 1)), Instant::plusDays($from, $every));
    }
}
