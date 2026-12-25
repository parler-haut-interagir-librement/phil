<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\ClassifiedsBundle\Domain\AdQuery;
use Phil\ClassifiedsBundle\Domain\Exception\ConcurrentChange;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\MemberId;
use Throwable;

/**
 * Where the ads are kept.
 */
interface AdRepository
{
    /**
     * @throws ConcurrentChange when an ad has the identifier already
     */
    public function add(Ad $ad): void;

    public function get(ListingId $id): ?Ad;

    /**
     * Reads the ad again under a lock, hands it to `$change`, and writes in one transaction everything it changed: the
     * ad and its responses. Two changes of one ad wait for each other. When `$change` throws, nothing is written; it
     * throws before it changes anything.
     *
     * @template T
     *
     * @param callable(Ad): T $change
     *
     * @return T
     *
     * @throws UnknownAd
     * @throws ConcurrentChange
     * @throws Throwable        what `$change` throws
     */
    public function change(ListingId $id, callable $change): mixed;

    /**
     * The ads of the kind visible at the instant, newest publication first. What the query asks may narrow the read;
     * the caller checks each ad again, so more than asked may come back, never less.
     *
     * @return list<Ad>
     */
    public function visible(ListingKind $kind, AdQuery $query, DateTimeImmutable $at, int $limit): array;

    /**
     * Published ads the sweep has work on, soonest expiry first: those whose expiry is at or before `$at`, and those
     * not reminded yet, extended fewer than `$maxExtensions` times, whose expiry is at or before `$remindBy`.
     *
     * @return list<Ad>
     */
    public function due(ListingKind $kind, DateTimeImmutable $at, DateTimeImmutable $remindBy, int $maxExtensions, int $limit): array;

    /**
     * The ads that wait for a moderator, pending or hidden by reports, the longest wait first.
     *
     * @return list<Ad>
     */
    public function awaitingReview(ListingKind $kind, int $limit, int $offset): array;

    /**
     * The ads of the member, whatever their status, newest first.
     *
     * @return list<Ad>
     */
    public function ofAuthor(ListingKind $kind, MemberId $author, int $limit, int $offset): array;

    /**
     * The ads no one works on or reads any more — draft, rejected, expired, closed or removed —, not changed since
     * `$before`, the oldest first.
     *
     * @return list<Ad>
     */
    public function dormant(ListingKind $kind, DateTimeImmutable $before, int $limit): array;

    /**
     * Deletes the ads and their responses for good.
     */
    public function remove(Ad ...$ads): void;

    /**
     * The ads that keep a report of the member; a moderator who restores an ad clears its reports.
     *
     * @return list<Ad>
     */
    public function reportedBy(MemberId $member): array;

    /**
     * Forgets the reports of the member, on every ad.
     *
     * @return int how many ads the member had reported
     */
    public function forgetReporter(MemberId $member): int;
}
