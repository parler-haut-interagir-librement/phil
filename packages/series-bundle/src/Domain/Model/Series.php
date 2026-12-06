<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\SeriesBundle\Domain\Enum\SeriesStatus;
use Phil\SeriesBundle\Domain\Enum\Unlock;
use Phil\SeriesBundle\Domain\Exception\InvalidSeries;
use Phil\SeriesBundle\Domain\Identifier;

/**
 * A series of contents in an order of reading: its title, its status, the cadence it announces, and how its entries
 * open to a member.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class Series
{
    public const string TABLE = 'phil_series';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'status', length: 16, enumType: SeriesStatus::class)]
    private SeriesStatus $status = SeriesStatus::Ongoing;

    #[ORM\Column(name: 'cadence', length: Identifier::MAX_DURATION_LENGTH, nullable: true)]
    private ?string $cadence = null;

    #[ORM\Column(name: 'unlock', length: 16, enumType: Unlock::class)]
    private Unlock $unlock = Unlock::Open;

    #[ORM\Column(name: 'drip_interval', length: Identifier::MAX_DURATION_LENGTH, nullable: true)]
    private ?string $dripInterval = null;

    public function __construct(
        string $id,
        string $title,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        $this->id = Identifier::id($id, 'series');
        $this->title = Identifier::title($title);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function status(): SeriesStatus
    {
        return $this->status;
    }

    /** The time the series announces between two entries, an ISO 8601 duration; null when it announces none. */
    public function cadence(): ?string
    {
        return $this->cadence;
    }

    public function unlock(): Unlock
    {
        return $this->unlock;
    }

    /** The time between two entries opened by drip, an ISO 8601 duration; null unless the entries open by drip. */
    public function dripInterval(): ?string
    {
        return $this->dripInterval;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function retitle(string $title): void
    {
        $this->title = Identifier::title($title);
    }

    /** Sets the status, and answers the one it had. */
    public function changeStatus(SeriesStatus $status): SeriesStatus
    {
        $was = $this->status;
        $this->status = $status;

        return $was;
    }

    /** Announces the time between two entries, from one hour to 366 days, or none when null. */
    public function announce(?string $cadence): void
    {
        $this->cadence = null === $cadence ? null : Identifier::duration($cadence, 'cadence');
    }

    /**
     * Sets how the entries open: a drip needs its interval, from one hour to 366 days; the other ways take none.
     */
    public function unlockBy(Unlock $unlock, ?string $dripInterval = null): void
    {
        if (Unlock::Drip === $unlock) {
            if (null === $dripInterval) {
                throw InvalidSeries::because('Entries opened by drip need the interval between two of them.');
            }

            $dripInterval = Identifier::duration($dripInterval, 'drip interval');
        } elseif (null !== $dripInterval) {
            throw InvalidSeries::because('Only entries opened by drip take an interval.');
        }

        $this->unlock = $unlock;
        $this->dripInterval = $dripInterval;
    }
}
