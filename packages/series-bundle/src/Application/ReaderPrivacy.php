<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use DateTimeInterface;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Identifier;

/**
 * What the package keeps of a member, for their privacy rights: the series they started and the targets they read,
 * exported for an access request and erased for an erasure request.
 */
final readonly class ReaderPrivacy
{
    public function __construct(
        private SeriesRepositoryInterface $repository,
    ) {
    }

    /**
     * Every start and reading of the member, the oldest first, with dates in ISO 8601.
     *
     * @return array{starts: list<array{series_id: string, started_at: string}>, readings: list<array{target_type: string, target_id: string, read_at: string}>}
     */
    public function export(string $member): array
    {
        $member = Identifier::member($member);
        $starts = [];
        $readings = [];

        foreach ($this->repository->startsOf($member) as $start) {
            $starts[] = ['series_id' => $start->seriesId(), 'started_at' => $start->startedAt()->format(DateTimeInterface::ATOM)];
        }

        foreach ($this->repository->readingsOf($member) as $reading) {
            $target = $reading->target();
            $readings[] = ['target_type' => $target->type, 'target_id' => $target->id, 'read_at' => $reading->readAt()->format(DateTimeInterface::ATOM)];
        }

        return ['starts' => $starts, 'readings' => $readings];
    }

    /**
     * Removes every start and reading of the member in one transaction, and returns how many rows went.
     */
    public function forget(string $member): int
    {
        return $this->repository->forget(Identifier::member($member));
    }
}
