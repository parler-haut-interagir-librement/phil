<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Phil\ClassifiedsBundle\Application\Contract\PhotoStore;
use Phil\ClassifiedsBundle\Domain\Contract\AdRepository;
use Phil\ClassifiedsBundle\Domain\Event\AdExpiresSoon;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidQuery;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\ClassifiedsBundle\Domain\Photo;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingId;
use Phil\Listings\ListingStatus;
use Phil\Listings\MemberId;
use Psr\Clock\ClockInterface;

/**
 * What time does to the ads: they expire, their authors are reminded before, and the old ones are deleted with their
 * photos and responses.
 */
final readonly class AdUpkeep
{
    public const int MAX_BATCH = 1_000;

    public function __construct(
        private AdRepository $ads,
        private AdChanges $changes,
        private PhotoStore $photos,
        private KindPolicy $policy,
        private ClockInterface $clock,
        private int $retentionDays,
    ) {
    }

    /**
     * Expires the ads whose expiry has come and reminds the authors of those about to, at most `$limit` of them.
     *
     * @throws InvalidQuery
     */
    public function sweep(int $limit): SweepResult
    {
        $this->expectBatch($limit);
        $now = $this->clock->now();
        $expired = 0;
        $reminded = 0;

        foreach ($this->ads->due($this->policy->kind, $now, $now->add(new DateInterval(\sprintf('P%dD', $this->policy->reminderDays))), $this->policy->maxExtensions, $limit) as $due) {
            try {
                $this->changes->change(ListingId::of($due->id), function (Ad $ad, DateTimeImmutable $now) use (&$expired, &$reminded): array {
                    $listing = $ad->listing();
                    $current = $listing->at($now);

                    if (ListingStatus::Expired === $current->status && $current !== $listing) {
                        $ad->follow($current, $now);
                        ++$expired;

                        return [];
                    }

                    if (!$listing->needsReminderAt($this->policy, $now) || !$listing->expiresAt instanceof DateTimeImmutable) {
                        return [];
                    }

                    $ad->follow($listing->markReminded($now), $now);
                    ++$reminded;

                    return [new AdExpiresSoon($listing->id, MemberId::of($ad->author), $listing->expiresAt)];
                });
            } catch (UnknownAd) {
                // Deleted since the batch was read: the others are still due.
            }
        }

        return new SweepResult($expired, $reminded);
    }

    /**
     * Deletes for good the ads that ended, or were never submitted, and that no one changed for the days of the
     * configuration, at most `$limit` of them.
     *
     * @return int how many were deleted
     *
     * @throws InvalidQuery
     */
    public function purge(int $limit): int
    {
        $this->expectBatch($limit);
        $before = $this->clock->now()->sub(new DateInterval(\sprintf('P%dD', $this->retentionDays)));
        $deleted = 0;

        foreach ($this->ads->dormant($this->policy->kind, $before, $limit) as $ad) {
            $deleted += (int) $this->deleteOne($ad, static fn (Ad $current): bool => $current->isDormantSince($before));
        }

        return $deleted;
    }

    /**
     * Deletes ads for good, their photos first: when the store of photos fails, the ads stay and name what is left to
     * delete, for the next purge or the next try of an erasure.
     */
    public function delete(Ad ...$ads): void
    {
        foreach ($ads as $ad) {
            $this->deleteOne($ad, static fn (): bool => true);
        }
    }

    /**
     * Reads the ad again under its lock: an ad relaunched meanwhile stays, and a photo added meanwhile leaves with it.
     *
     * @param callable(Ad): bool $still whether the ad, as it is now, is still to delete
     */
    private function deleteOne(Ad $ad, callable $still): bool
    {
        $deleted = false;

        try {
            $this->changes->change(ListingId::of($ad->id), function (Ad $current) use ($still, &$deleted): array {
                if ($still($current)) {
                    $this->photos->remove(...array_map(static fn (Photo $photo): string => $photo->id, $current->photos()));
                    $this->ads->remove($current);
                    $deleted = true;
                }

                return [];
            });
        } catch (UnknownAd) {
            // Deleted by someone else since it was read.
        }

        return $deleted;
    }

    private function expectBatch(int $limit): void
    {
        if ($limit < 1 || $limit > self::MAX_BATCH) {
            throw InvalidQuery::because(\sprintf('A batch handles 1 to %d ads.', self::MAX_BATCH));
        }
    }
}
