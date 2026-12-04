<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\Milestones\Unlocks;

/**
 * The row of one goal: its counter value, its unlocks as `phil/milestones` stores them, and when it last changed. The
 * mapping gives the table to the schema tools; the bundle reads and writes the row through the connection, so that
 * counting never flushes the application's other entities.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: self::TABLE)]
final class GoalRecord
{
    public const string TABLE = 'phil_milestones_goal';

    /** The longest goal identifier, in bytes. */
    public const int ID_LENGTH = 64;

    #[ORM\Column(name: 'counter_value', type: 'bigint')]
    private int $value = 0;

    #[ORM\Column(name: 'unlocks', type: 'text')]
    private string $unlocks;

    /** Counts the requests that took the goal's lock, one at a time. */
    #[ORM\Column(name: 'claims')]
    private int $claims = 0;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: self::ID_LENGTH)]
        public readonly string $goalId,
        #[ORM\Column(name: 'updated_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $updatedAt,
    ) {
        $this->unlocks = Unlocks::none()->toString();
    }

    public function value(): int
    {
        return $this->value;
    }

    public function unlocks(): Unlocks
    {
        return Unlocks::fromString($this->unlocks);
    }

    public function claims(): int
    {
        return $this->claims;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
