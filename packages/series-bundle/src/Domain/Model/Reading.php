<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\SeriesBundle\Domain\Identifier;
use Phil\SeriesBundle\Domain\ValueObject\Target;

/**
 * A member read a target, once: the reading counts in every series that holds the target.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_series_reading_target', columns: ['member', 'target_type', 'target_id'])]
final class Reading
{
    public const string TABLE = 'phil_series_reading';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Column(name: 'target_type', length: Identifier::MAX_TYPE_LENGTH)]
    private string $targetType;

    #[ORM\Column(name: 'target_id', length: Identifier::MAX_TARGET_ID_LENGTH)]
    private string $targetId;

    public function __construct(
        string $id,
        string $member,
        Target $target,
        #[ORM\Column(name: 'read_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $readAt,
    ) {
        $this->id = Identifier::id($id, 'reading');
        $this->member = Identifier::member($member);
        $this->targetType = $target->type;
        $this->targetId = $target->id;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function target(): Target
    {
        return new Target($this->targetType, $this->targetId);
    }

    public function readAt(): DateTimeImmutable
    {
        return $this->readAt;
    }
}
