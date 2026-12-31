<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * The table of what was last read of each feed of holidays. `DoctrineFeedStates` reads and writes it without the unit of
 * work: two processes may read one feed at once, and the last to save wins.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_availability_feed')]
final class StoredFeedState
{
    /** What makes MySQL and MariaDB choose LONGTEXT: 5000 holidays weigh close to a megabyte. */
    public const int STATE_LENGTH = 4_294_967_295;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'feed', length: 64)]
        public readonly string $feed,
        #[ORM\Column(name: 'state', type: 'text', length: self::STATE_LENGTH)]
        public readonly string $state,
        #[ORM\Column(name: 'checked_at', type: 'datetime_utc_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $checkedAt,
        #[ORM\Column(name: 'failing')]
        public readonly bool $failing,
    ) {
    }
}
