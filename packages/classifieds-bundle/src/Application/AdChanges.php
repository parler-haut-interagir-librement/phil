<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application;

use DateTimeImmutable;
use Phil\ClassifiedsBundle\Domain\Contract\AdRepository;
use Phil\ClassifiedsBundle\Domain\Event\AdAwaitsReview;
use Phil\ClassifiedsBundle\Domain\Event\AdPublished;
use Phil\ClassifiedsBundle\Domain\Exception\ConcurrentChange;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\Listings\KindPolicy;
use Phil\Listings\ListingId;
use Phil\Listings\ListingStatus;
use Phil\Listings\MemberId;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

/**
 * Changes one ad at a time, and tells of it once it is written.
 *
 * @internal
 */
final readonly class AdChanges
{
    public function __construct(
        private AdRepository $ads,
        private KindPolicy $policy,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * @param callable(Ad, DateTimeImmutable): list<object> $change returns the events to dispatch once all is written
     *
     * @throws UnknownAd
     * @throws ConcurrentChange
     * @throws Throwable        what `$change` throws
     */
    public function change(ListingId $id, callable $change): Ad
    {
        [$ad, $events] = $this->ads->change($id, function (Ad $ad) use ($change): array {
            // Another kind of listing has its own rules, and its own service.
            if ($ad->kind !== $this->policy->kind->value) {
                throw UnknownAd::withId(ListingId::of($ad->id));
            }

            return [$ad, $change($ad, $this->clock->now())];
        });

        foreach ($events as $event) {
            $this->events?->dispatch($event);
        }

        return $ad;
    }

    /**
     * As {@see self::change()}, for the author alone: the ad of someone else is unknown.
     *
     * @param callable(Ad, DateTimeImmutable): list<object> $change
     *
     * @throws UnknownAd
     * @throws ConcurrentChange
     * @throws Throwable        what `$change` throws
     */
    public function changeOwn(ListingId $id, MemberId $author, callable $change): Ad
    {
        return $this->change($id, static function (Ad $ad, DateTimeImmutable $now) use ($id, $author, $change): array {
            if ($ad->author !== $author->value) {
                throw UnknownAd::withId($id);
            }

            return $change($ad, $now);
        });
    }

    /**
     * What the new status of the ad tells.
     *
     * @return list<object>
     */
    public function moved(ListingStatus $from, Ad $ad): array
    {
        $to = $ad->status();

        if ($from === $to) {
            return [];
        }

        $id = ListingId::of($ad->id);
        $author = MemberId::of($ad->author);

        return match ($to) {
            ListingStatus::Published => [new AdPublished($id, $author)],
            ListingStatus::PendingReview => [new AdAwaitsReview($id, $author, false)],
            ListingStatus::Hidden => [new AdAwaitsReview($id, $author, true)],
            default => [],
        };
    }
}
