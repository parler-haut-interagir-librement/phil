<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Exception\ContentGone;
use Phil\ContentExpiry\Internal\Instant;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Rule\ExpiryRules;
use Phil\ContentExpiry\State\Age;
use Phil\ContentExpiry\State\ExpiryState;
use Phil\ContentExpiry\State\ExpiryStatus;
use Psr\Clock\ClockInterface;

/**
 * How a content stands: its age, its verification and its dates.
 */
final readonly class Freshness
{
    public function __construct(
        private ExpiryStore $store,
        private ContentInspector $inspector,
        private ExpiryRules $rules,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ContentGone
     */
    public function of(Publication $publication, ?DateTimeInterface $at = null): ExpiryState
    {
        $facts = $this->inspector->inspect($publication) ?? throw ContentGone::named(Text::name($publication));

        return $this->state($publication, $facts, $this->store->find($publication), Instant::of($at ?? $this->clock->now()));
    }

    /**
     * Every language of a content, each with its own verification.
     *
     * @return list<ExpiryState>
     *
     * @throws ContentGone
     */
    public function ofLanguages(ContentReference $reference): array
    {
        $languages = $this->inspector->languagesOf($reference);

        return [] === $languages ? throw ContentGone::named($reference->toString()) : array_map($this->of(...), $languages);
    }

    private function state(Publication $publication, ContentFacts $facts, ?ExpiryRecord $record, DateTimeImmutable $now): ExpiryState
    {
        $isDated = $this->isDated($publication, $facts, $record, $now);

        return new ExpiryState(
            $publication,
            match (true) {
                $record?->visibleFrom instanceof DateTimeImmutable && $record->visibleFrom > $now => ExpiryStatus::Embargoed,
                $record?->expiresAt instanceof DateTimeImmutable && $record->expiresAt <= $now => ExpiryStatus::Expired,
                $record?->nextReviewAt instanceof DateTimeImmutable && $record->nextReviewAt <= $now => ExpiryStatus::Unverified,
                $record?->remindAt instanceof DateTimeImmutable && $record->remindAt <= $now => ExpiryStatus::ReviewDue,
                $isDated => ExpiryStatus::Dated,
                default => ExpiryStatus::Current,
            },
            $facts->isOnline(),
            $facts->liveVersion,
            $facts->publishedAt,
            $facts->publishedAt instanceof DateTimeImmutable ? Age::between($facts->publishedAt, $now) : null,
            $isDated,
            null !== $record?->verifiedVersion && $record->verifiedVersion !== $facts->liveVersion,
            $record,
        );
    }

    /**
     * A content someone has verified since is not out of date because it is old: its age counts from there.
     */
    private function isDated(Publication $publication, ContentFacts $facts, ?ExpiryRecord $record, DateTimeImmutable $now): bool
    {
        $after = $this->rules->for($publication->reference->resourceKey)->datedAfterDays;

        if (null === $after || !$facts->publishedAt instanceof DateTimeImmutable) {
            return false;
        }

        $since = $record?->verifiedAt instanceof DateTimeImmutable ? max($facts->publishedAt, $record->verifiedAt) : $facts->publishedAt;

        return Instant::plusDays($since, $after) <= $now;
    }
}
