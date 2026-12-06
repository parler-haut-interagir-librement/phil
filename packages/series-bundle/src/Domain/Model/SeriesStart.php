<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\SeriesBundle\Domain\Identifier;

/**
 * The day a member started a series, once: entries opened by drip count their intervals from it.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_series_start_member', columns: ['member', 'series_id'])]
#[ORM\Index(name: 'phil_series_start_of_series', columns: ['series_id'])]
final class SeriesStart
{
    public const string TABLE = 'phil_series_start';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Column(name: 'series_id', length: 26, options: ['fixed' => true])]
    private string $seriesId;

    public function __construct(
        string $id,
        string $member,
        string $seriesId,
        #[ORM\Column(name: 'started_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $startedAt,
    ) {
        $this->id = Identifier::id($id, 'start');
        $this->member = Identifier::member($member);
        $this->seriesId = Identifier::id($seriesId, 'series');
    }

    public function id(): string
    {
        return $this->id;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function seriesId(): string
    {
        return $this->seriesId;
    }

    public function startedAt(): DateTimeImmutable
    {
        return $this->startedAt;
    }
}
