<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Exception;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\Recurrence\Exception\RecurrenceException;
use Phil\Recurrence\Recurrence;
use Phil\Recurrence\RecurrenceRule;

/**
 * A meeting of a group, once or recurring by an RFC 5545 rule. Its first start is kept on the wall clock of its time
 * zone, so that a weekly meeting at 19:00 stays at 19:00 across the change of hour.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_groups_meeting_group', columns: ['group_id'])]
final class Meeting
{
    public const string TABLE = 'phil_groups_meeting';

    /** The longest meeting, in minutes: a day. */
    public const int MAX_DURATION = 1440;

    /** The longest rule, in bytes. */
    public const int MAX_RULE_LENGTH = 500;

    private const string LOCAL = 'Y-m-d\TH:i:s';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'group_id', length: 26, options: ['fixed' => true])]
    private string $groupId;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    /** The first start on the wall clock, `2026-12-08T19:00:00`. */
    #[ORM\Column(name: 'starts_at', length: 19)]
    private string $startsAt;

    #[ORM\Column(name: 'timezone', length: 64)]
    private string $timezone;

    #[ORM\Column(name: 'recurrence_rule', length: self::MAX_RULE_LENGTH, nullable: true)]
    private ?string $rule;

    #[ORM\Column(name: 'duration_minutes')]
    private int $duration;

    #[ORM\Column(name: 'location', length: Identifier::MAX_LOCATION_LENGTH, nullable: true)]
    private ?string $location;

    #[ORM\Column(name: 'created_by', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $createdBy;

    /**
     * @param DateTimeImmutable $start    the first start, in the time zone of the meeting
     * @param ?string           $rule     `FREQ=WEEKLY;BYDAY=TU`, with or without `RRULE:`; none for a meeting held once
     * @param int               $duration in minutes, 1 to 1,440
     */
    public function __construct(string $id, string $groupId, string $title, DateTimeImmutable $start, ?string $rule, int $duration, ?string $location, string $createdBy)
    {
        $this->id = Identifier::id($id, 'meeting');
        $this->groupId = Identifier::id($groupId, 'group');
        $this->createdBy = Identifier::member($createdBy);
        $this->reschedule($title, $start, $rule, $duration, $location);
    }

    /**
     * @param ?string $rule     `FREQ=WEEKLY;BYDAY=TU`; none for a meeting held once
     * @param int     $duration in minutes
     */
    public function reschedule(string $title, DateTimeImmutable $start, ?string $rule, int $duration, ?string $location): void
    {
        if ($duration < 1 || $duration > self::MAX_DURATION) {
            throw InvalidGroup::because(\sprintf('A meeting lasts 1 to %d minutes.', self::MAX_DURATION));
        }

        $timezone = $start->getTimezone()->getName();

        if (!\in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw InvalidGroup::because('A meeting starts in a named time zone, as "America/Toronto", so that it keeps its hour across the change of time.');
        }

        if (null !== $rule) {
            $rule = trim($rule);

            if ('' === $rule || \strlen($rule) > self::MAX_RULE_LENGTH) {
                throw InvalidGroup::because(\sprintf('A recurrence rule is 1 to %d bytes.', self::MAX_RULE_LENGTH));
            }

            try {
                RecurrenceRule::parse($rule, $start->getTimezone());
            } catch (RecurrenceException $exception) {
                throw InvalidGroup::because($exception->getMessage());
            }
        }

        $this->title = Identifier::line($title, Identifier::MAX_TITLE_LENGTH, 'meeting title');
        $this->startsAt = $start->format(self::LOCAL);
        $this->timezone = $timezone;
        $this->rule = $rule;
        $this->duration = $duration;
        $this->location = null === $location ? null : Identifier::line($location, Identifier::MAX_LOCATION_LENGTH, 'meeting location');
    }

    public function id(): string
    {
        return $this->id;
    }

    public function groupId(): string
    {
        return $this->groupId;
    }

    public function title(): string
    {
        return $this->title;
    }

    /** The first start, in the time zone of the meeting. */
    public function start(): DateTimeImmutable
    {
        try {
            $start = new DateTimeImmutable($this->startsAt, new DateTimeZone($this->timezone));
        } catch (Exception) {
            throw InvalidGroup::because(\sprintf('The meeting "%s" keeps an unreadable start.', $this->id));
        }

        return $start;
    }

    public function rule(): ?string
    {
        return $this->rule;
    }

    /** Whether the meeting recurs. */
    public function recurs(): bool
    {
        return null !== $this->rule;
    }

    /** The recurrence, from the first start; none for a meeting held once. */
    public function recurrence(): ?Recurrence
    {
        if (null === $this->rule) {
            return null;
        }

        $start = $this->start();

        return Recurrence::of($start, RecurrenceRule::parse($this->rule, $start->getTimezone()));
    }

    /** In minutes. */
    public function duration(): int
    {
        return $this->duration;
    }

    public function location(): ?string
    {
        return $this->location;
    }

    public function createdBy(): string
    {
        return $this->createdBy;
    }

    /**
     * Names someone else as the creator, when this member created the meeting.
     */
    public function replaceMember(string $member, string $replacement): bool
    {
        if ($member !== $this->createdBy) {
            return false;
        }

        $this->createdBy = Identifier::member($replacement);

        return true;
    }
}
