<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ProfilesBundle\Domain\Identifier;

/**
 * A name a member went by, kept for the moderators when they change it: who, the name left, when.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_profiles_name_change_member', columns: ['member', 'changed_at'])]
final class DisplayNameChange
{
    public const string TABLE = 'phil_profiles_name_change';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Column(name: 'previous', length: Identifier::MAX_DISPLAY_NAME_LENGTH)]
    private string $previous;

    public function __construct(
        string $id,
        string $member,
        string $previous,
        #[ORM\Column(name: 'changed_at', type: 'datetime_immutable')]
        private DateTimeImmutable $changedAt,
    ) {
        $this->id = Identifier::id($id);
        $this->member = Identifier::member($member);
        $this->previous = Identifier::line($previous, Identifier::MAX_DISPLAY_NAME_LENGTH, 'display name');
    }

    public function id(): string
    {
        return $this->id;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function previous(): string
    {
        return $this->previous;
    }

    public function changedAt(): DateTimeImmutable
    {
        return $this->changedAt;
    }
}
