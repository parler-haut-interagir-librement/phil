<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\ClassifiedsBundle\Domain\AdQuery;
use Phil\ClassifiedsBundle\Domain\Contract\AdRepository;
use Phil\ClassifiedsBundle\Domain\Model\Ad;
use Phil\Listings\ListingId;
use Phil\Listings\ListingKind;
use Phil\Listings\MemberId;

/**
 * A store whose lists were read a moment ago: the ads have changed since.
 */
final readonly class StaleBatch implements AdRepository
{
    /**
     * @param list<Ad> $read
     */
    public function __construct(
        private AdRepository $ads,
        private array $read,
    ) {
    }

    #[Override]
    public function add(Ad $ad): void
    {
        $this->ads->add($ad);
    }

    #[Override]
    public function get(ListingId $id): ?Ad
    {
        return $this->ads->get($id);
    }

    #[Override]
    public function change(ListingId $id, callable $change): mixed
    {
        return $this->ads->change($id, $change);
    }

    #[Override]
    public function visible(ListingKind $kind, AdQuery $query, DateTimeImmutable $at, int $limit): array
    {
        return $this->read;
    }

    #[Override]
    public function due(ListingKind $kind, DateTimeImmutable $at, DateTimeImmutable $remindBy, int $maxExtensions, int $limit): array
    {
        return $this->read;
    }

    #[Override]
    public function awaitingReview(ListingKind $kind, int $limit, int $offset): array
    {
        return $this->read;
    }

    #[Override]
    public function ofAuthor(ListingKind $kind, MemberId $author, int $limit, int $offset): array
    {
        return $this->read;
    }

    #[Override]
    public function dormant(ListingKind $kind, DateTimeImmutable $before, int $limit): array
    {
        return $this->read;
    }

    #[Override]
    public function remove(Ad ...$ads): void
    {
        $this->ads->remove(...$ads);
    }

    #[Override]
    public function reportedBy(MemberId $member): array
    {
        return $this->read;
    }

    #[Override]
    public function forgetReporter(MemberId $member): int
    {
        return $this->ads->forgetReporter($member);
    }
}
