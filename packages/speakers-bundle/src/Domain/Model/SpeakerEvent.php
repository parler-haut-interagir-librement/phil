<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;

/**
 * An event speakers are invited to, under the identifier the application gives it: its name, its time zone, its span,
 * and the moment from which speakers no longer change their talks and availability.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class SpeakerEvent
{
    public const string TABLE = 'phil_speakers_event';

    /** The longest span of an event, in days. */
    public const int MAX_DAYS = 366;

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 64)]
    public readonly string $id;

    #[ORM\Column(name: 'name', length: 200)]
    private string $name;

    #[ORM\Column(name: 'timezone', length: 64)]
    private string $timezone;

    #[ORM\Column(name: 'starts_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $startsAt;

    #[ORM\Column(name: 'ends_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $endsAt;

    #[ORM\Column(name: 'editable_until', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $editableUntil;

    /**
     * @throws InputRefused
     */
    public function __construct(string $id, string $name, string $timezone, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, ?DateTimeImmutable $editableUntil = null)
    {
        $this->id = Text::identifier($id);
        $this->revise($name, $timezone, $startsAt, $endsAt, $editableUntil);
    }

    /**
     * @param DateTimeImmutable|null $editableUntil the start of the event by default
     *
     * @throws InputRefused when the event does not end after it starts, or is longer than 366 days
     */
    public function revise(string $name, string $timezone, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, ?DateTimeImmutable $editableUntil = null): void
    {
        $length = $endsAt->getTimestamp() - $startsAt->getTimestamp();

        if ($length <= 0 || $length > self::MAX_DAYS * 86400) {
            throw InputRefused::because(Refusal::Period);
        }

        $line = Text::line($name, 200);
        $this->timezone = Text::timezone($timezone)->getName();
        $this->name = $line;
        $this->startsAt = Text::utc($startsAt);
        $this->endsAt = Text::utc($endsAt);
        $this->editableUntil = Text::utc($editableUntil ?? $startsAt);
    }

    /**
     * Whether both hold the same values, to the second.
     */
    public function isSameAs(self $other): bool
    {
        return $this->values() === $other->values();
    }

    public function name(): string
    {
        return $this->name;
    }

    public function timezone(): DateTimeZone
    {
        return Text::timezone($this->timezone);
    }

    /**
     * The span of the event, in its time zone.
     */
    public function span(): Interval
    {
        return Interval::ofTimestamps($this->startsAt->getTimestamp(), $this->endsAt->getTimestamp(), $this->timezone());
    }

    public function editableUntil(): DateTimeImmutable
    {
        return $this->editableUntil->setTimezone($this->timezone());
    }

    public function isEditableAt(DateTimeImmutable $now): bool
    {
        return $now < $this->editableUntil;
    }

    /**
     * @return list<int|string>
     */
    private function values(): array
    {
        return [$this->id, $this->name, $this->timezone, $this->startsAt->getTimestamp(), $this->endsAt->getTimestamp(), $this->editableUntil->getTimestamp()];
    }
}
