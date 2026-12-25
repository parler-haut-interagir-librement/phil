<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Domain\ValueObject\Occurrence;

/**
 * Whether a member came to one occurrence of a meeting, as an organizer recorded it.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_groups_attendance_member', columns: ['member'])]
final class Attendance
{
    public const string TABLE = 'phil_groups_attendance';

    #[ORM\Id]
    #[ORM\Column(name: 'meeting_id', length: 26, options: ['fixed' => true])]
    private string $meetingId;

    /** The start of the occurrence, in UTC: `2026-12-09T00:00:00Z`. */
    #[ORM\Id]
    #[ORM\Column(name: 'occurrence', length: 20, options: ['fixed' => true])]
    private string $occurrence;

    #[ORM\Id]
    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Column(name: 'present')]
    private bool $present;

    #[ORM\Column(name: 'recorded_by', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $recordedBy;

    #[ORM\Column(name: 'recorded_at', type: 'datetime_immutable')]
    private DateTimeImmutable $recordedAt;

    public function __construct(string $meetingId, string $occurrence, string $member, bool $present, string $recordedBy, DateTimeImmutable $recordedAt)
    {
        $this->meetingId = Identifier::id($meetingId, 'meeting');
        $this->occurrence = Occurrence::checkKey($occurrence);
        $this->member = Identifier::member($member);
        $this->record($present, $recordedBy, $recordedAt);
    }

    public function record(bool $present, string $recordedBy, DateTimeImmutable $recordedAt): void
    {
        $this->present = $present;
        $this->recordedBy = Identifier::member($recordedBy);
        $this->recordedAt = $recordedAt;
    }

    public function meetingId(): string
    {
        return $this->meetingId;
    }

    /** The key of the occurrence: its start in UTC. */
    public function occurrence(): string
    {
        return $this->occurrence;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function isPresent(): bool
    {
        return $this->present;
    }

    public function recordedBy(): string
    {
        return $this->recordedBy;
    }

    public function recordedAt(): DateTimeImmutable
    {
        return $this->recordedAt;
    }

    /**
     * Names someone else as the one who recorded it, when this member did.
     */
    public function replaceMember(string $member, string $replacement): bool
    {
        if ($member !== $this->recordedBy) {
            return false;
        }

        $this->recordedBy = Identifier::member($replacement);

        return true;
    }
}
