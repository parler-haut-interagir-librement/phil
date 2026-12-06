<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\SeriesBundle\Domain\Exception\InvalidSeries;
use Phil\SeriesBundle\Domain\Identifier;
use Phil\SeriesBundle\Domain\ValueObject\Target;

/**
 * An entry of a series: the target it points to, once per series, the title kept for the table of contents, its place
 * in the series from 1 without a gap, its season when the series has some, and the date it opens, when it has one.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_series_entry_target', columns: ['series_id', 'target_type', 'target_id'])]
#[ORM\Index(name: 'phil_series_entry_order', columns: ['series_id', 'position'])]
#[ORM\Index(name: 'phil_series_entry_of_target', columns: ['target_type', 'target_id'])]
#[ORM\Index(name: 'phil_series_entry_in_season', columns: ['season_id'])]
final class Entry
{
    public const string TABLE = 'phil_series_entry';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'series_id', length: 26, options: ['fixed' => true])]
    private string $seriesId;

    #[ORM\Column(name: 'season_id', length: 26, nullable: true, options: ['fixed' => true])]
    private ?string $seasonId = null;

    #[ORM\Column(name: 'target_type', length: Identifier::MAX_TYPE_LENGTH)]
    private string $targetType;

    #[ORM\Column(name: 'target_id', length: Identifier::MAX_TARGET_ID_LENGTH)]
    private string $targetId;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'position')]
    private int $position;

    #[ORM\Column(name: 'opens_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $opensAt = null;

    public function __construct(
        string $id,
        string $seriesId,
        Target $target,
        string $title,
        int $position,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        $this->id = Identifier::id($id, 'entry');
        $this->seriesId = Identifier::id($seriesId, 'series');
        $this->targetType = $target->type;
        $this->targetId = $target->id;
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

    public function seasonId(): ?string
    {
        return $this->seasonId;
    }

    public function target(): Target
    {
        return new Target($this->targetType, $this->targetId);
    }

    public function title(): string
    {
        return $this->title;
    }

    /** The place of the entry in its series, from 1, across its seasons. */
    public function position(): int
    {
        return $this->position;
    }

    /** The date the entry opens, whatever the way the series opens its entries; null when it is open from the start. */
    public function opensAt(): ?DateTimeImmutable
    {
        return $this->opensAt;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** When the entry came out: its own date, or the day it was added without one. */
    public function publishedAt(): DateTimeImmutable
    {
        return $this->opensAt ?? $this->createdAt;
    }

    public function retitle(string $title): void
    {
        $this->title = Identifier::title($title);
    }

    /** Sets the date the entry opens, or opens it from the start when null. */
    public function schedule(?DateTimeImmutable $opensAt): void
    {
        $this->opensAt = $opensAt;
    }

    /** Puts the entry at its place in the series, in a season or in none. */
    public function place(int $position, ?string $seasonId): void
    {
        $seasonId = null === $seasonId ? null : Identifier::id($seasonId, 'season');
        $this->position = $this->checked($position);
        $this->seasonId = $seasonId;
    }

    private function checked(int $position): int
    {
        if ($position < 1) {
            throw InvalidSeries::because('A place in a series counts from 1.');
        }

        return $position;
    }
}
