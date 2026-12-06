<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Enum\SeriesStatus;
use Phil\SeriesBundle\Domain\Enum\Unlock;
use Phil\SeriesBundle\Domain\Event\SeriesStatusChanged;
use Phil\SeriesBundle\Domain\Exception\SeriesNotFound;
use Phil\SeriesBundle\Domain\Identifier;
use Phil\SeriesBundle\Domain\Model\Series;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The series themselves: created with a title, the cadence they announce and the way their entries open; retitled;
 * ongoing, paused or finished; removed with their seasons and entries.
 */
final readonly class SeriesCatalog
{
    public function __construct(
        private SeriesRepositoryInterface $repository,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    /**
     * A new series, ongoing.
     *
     * @param ?string $cadence      the time announced between two entries, an ISO 8601 duration; none when null
     * @param ?string $dripInterval the time between two entries opened by drip, which needs one
     */
    public function create(string $title, ?string $cadence = null, Unlock $unlock = Unlock::Open, ?string $dripInterval = null): Series
    {
        $series = new Series(new Ulid()->toBase32(), $title, $this->clock->now());
        $series->announce($cadence);
        $series->unlockBy($unlock, $dripInterval);

        $this->repository->saveSeries($series);

        return $series;
    }

    /**
     * @throws SeriesNotFound when no series goes by that identifier
     */
    public function get(string $seriesId): Series
    {
        $series = $this->repository->findSeries(Identifier::id($seriesId, 'series'));

        if (!$series instanceof Series) {
            throw SeriesNotFound::series($seriesId);
        }

        return $series;
    }

    public function retitle(string $seriesId, string $title): Series
    {
        $series = $this->get($seriesId);
        $series->retitle($title);

        $this->repository->saveSeries($series);

        return $series;
    }

    /**
     * Sets the status of the series; a change of status is dispatched, a status kept is not.
     */
    public function changeStatus(string $seriesId, SeriesStatus $status): Series
    {
        $series = $this->get($seriesId);
        $was = $series->changeStatus($status);

        if ($was !== $status) {
            $this->repository->saveSeries($series);
            $this->events?->dispatch(new SeriesStatusChanged($series->id(), $was->value, $status->value));
        }

        return $series;
    }

    /**
     * Announces the time between two entries, from one hour to 366 days, or none when null.
     */
    public function announce(string $seriesId, ?string $cadence): Series
    {
        $series = $this->get($seriesId);
        $series->announce($cadence);

        $this->repository->saveSeries($series);

        return $series;
    }

    /**
     * Sets how the entries open to a member; a drip needs its interval, from one hour to 366 days.
     */
    public function unlockBy(string $seriesId, Unlock $unlock, ?string $dripInterval = null): Series
    {
        $series = $this->get($seriesId);
        $series->unlockBy($unlock, $dripInterval);

        $this->repository->saveSeries($series);

        return $series;
    }

    /**
     * Removes the series, its seasons, its entries and the members' starts; the readings stay with their targets,
     * which other series may hold.
     */
    public function remove(string $seriesId): void
    {
        $this->repository->removeSeries($this->get($seriesId));
    }
}
