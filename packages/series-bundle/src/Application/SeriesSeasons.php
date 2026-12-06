<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Exception\SeriesNotFound;
use Phil\SeriesBundle\Domain\Exception\SeriesRuleBroken;
use Phil\SeriesBundle\Domain\Identifier;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The seasons of a series, which it may not have: a series has no season, or every one of its entries sits in one. The
 * first season takes the entries already there; only an empty season is removed.
 */
final readonly class SeriesSeasons
{
    public const int MAX_SEASONS = 100;

    public function __construct(
        private SeriesRepositoryInterface $repository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * A new season, after the others; the first season of a series takes every entry it holds.
     *
     * @throws SeriesNotFound   when no series goes by that identifier
     * @throws SeriesRuleBroken when the series holds as many seasons as allowed
     */
    public function add(string $seriesId, string $title): Season
    {
        $title = Identifier::title($title);

        return $this->repository->transactional(function () use ($seriesId, $title): Season {
            $series = $this->series($seriesId);
            $count = $this->repository->countSeasons($series->id());

            if ($count >= self::MAX_SEASONS) {
                throw SeriesRuleBroken::tooManySeasons(self::MAX_SEASONS);
            }

            $season = new Season(new Ulid()->toBase32(), $series->id(), $title, $count + 1, $this->clock->now());
            $this->repository->saveSeason($season);

            if (0 === $count) {
                foreach ($this->repository->entries($series->id()) as $entry) {
                    $entry->place($entry->position(), $season->id());
                    $this->repository->saveEntry($entry);
                }
            }

            return $season;
        });
    }

    /**
     * @throws SeriesNotFound when no season goes by that identifier
     */
    public function get(string $seasonId): Season
    {
        $season = $this->repository->findSeason(Identifier::id($seasonId, 'season'));

        if (!$season instanceof Season) {
            throw SeriesNotFound::season($seasonId);
        }

        return $season;
    }

    /**
     * The seasons of the series, by place.
     *
     * @return list<Season>
     */
    public function seasons(string $seriesId): array
    {
        return $this->repository->seasons($this->series($seriesId)->id());
    }

    public function retitle(string $seasonId, string $title): Season
    {
        $season = $this->get($seasonId);
        $season->retitle($title);

        $this->repository->saveSeason($season);

        return $season;
    }

    /**
     * Moves the season just before another of its series, its entries with it.
     */
    public function moveBefore(string $seasonId, string $anchorId): Season
    {
        return $this->move($seasonId, $anchorId, false);
    }

    /**
     * Moves the season just after another of its series, its entries with it.
     */
    public function moveAfter(string $seasonId, string $anchorId): Season
    {
        return $this->move($seasonId, $anchorId, true);
    }

    /**
     * Removes an empty season; the seasons after it move up.
     *
     * @throws SeriesRuleBroken when the season still holds entries
     */
    public function remove(string $seasonId): void
    {
        $this->repository->transactional(function () use ($seasonId): void {
            $season = $this->get($seasonId);

            foreach ($this->repository->entries($season->seriesId()) as $entry) {
                if ($entry->seasonId() === $season->id()) {
                    throw SeriesRuleBroken::seasonNotEmpty();
                }
            }

            $this->repository->removeSeason($season);

            foreach (Ordering::placed($this->repository->seasons($season->seriesId())) as $moved) {
                $this->repository->saveSeason($moved);
            }
        });
    }

    private function move(string $seasonId, string $anchorId, bool $after): Season
    {
        return $this->repository->transactional(function () use ($seasonId, $anchorId, $after): Season {
            $season = $this->get($seasonId);
            $anchor = $this->get($anchorId);

            if ($anchor->seriesId() !== $season->seriesId()) {
                throw SeriesNotFound::season($anchorId);
            }

            if ($anchor->id() === $season->id()) {
                return $season;
            }

            $seasons = Ordering::moved($this->repository->seasons($season->seriesId()), $season, $anchor, $after);

            foreach (Ordering::placed($seasons) as $moved) {
                $this->repository->saveSeason($moved);
            }

            /** @var list<Entry> $entries */
            $entries = Ordering::bySeason($this->repository->entries($season->seriesId()), $seasons);

            foreach (Ordering::placed($entries) as $moved) {
                $this->repository->saveEntry($moved);
            }

            return $season;
        });
    }

    private function series(string $seriesId): Series
    {
        $series = $this->repository->findSeries(Identifier::id($seriesId, 'series'));

        if (!$series instanceof Series) {
            throw SeriesNotFound::series($seriesId);
        }

        return $series;
    }
}
