<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\SeriesBundle\Domain\Exception\InvalidSeries;
use Phil\SeriesBundle\Domain\Identifier;

/**
 * A season of a series — a part, a module, a volume —: its title and its place among the seasons, from 1 without a
 * gap.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_series_season_order', columns: ['series_id', 'position'])]
final class Season
{
    public const string TABLE = 'phil_series_season';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'series_id', length: 26, options: ['fixed' => true])]
    private string $seriesId;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'position')]
    private int $position;

    public function __construct(
        string $id,
        string $seriesId,
        string $title,
        int $position,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        $this->id = Identifier::id($id, 'season');
        $this->seriesId = Identifier::id($seriesId, 'series');
        $this->title = Identifier::title($title);
        $this->position = $this->checked($position);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function seriesId(): string
    {
        return $this->seriesId;
    }

    public function title(): string
    {
        return $this->title;
    }

    /** The place of the season in its series, from 1. */
    public function position(): int
    {
        return $this->position;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function retitle(string $title): void
    {
        $this->title = Identifier::title($title);
    }

    public function place(int $position): void
    {
        $this->position = $this->checked($position);
    }

    private function checked(int $position): int
    {
        if ($position < 1) {
            throw InvalidSeries::because('A place in a series counts from 1.');
        }

        return $position;
    }
}
