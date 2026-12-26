<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;

/**
 * A session given at an event: its title and its description, which its speakers change, and its room, its time and
 * its publication, which the organisers decide.
 *
 * `reference` is the application's own identifier of the session — the one of a programme or of a workshop —, by which
 * it finds the attendees. `revision` counts the changes of the text, so that a form opened before another change does
 * not overwrite it.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_speakers_talk_event', columns: ['event_id', 'starts_at'])]
final class Talk
{
    public const string TABLE = 'phil_speakers_talk';

    public const int MAX_TITLE = 200;

    public const int MAX_DESCRIPTION = 10000;

    public const int MAX_ROOM = 100;

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'event_id', length: 64)]
    public readonly string $event;

    #[ORM\Column(name: 'reference', length: 64, nullable: true)]
    public readonly ?string $reference;

    #[ORM\Column(name: 'title', length: self::MAX_TITLE)]
    private string $title;

    #[ORM\Column(name: 'description', type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(name: 'revision', type: 'integer')]
    private int $revision = 1;

    #[ORM\Column(name: 'room', length: self::MAX_ROOM, nullable: true)]
    private ?string $room = null;

    #[ORM\Column(name: 'starts_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $startsAt = null;

    #[ORM\Column(name: 'ends_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $endsAt = null;

    #[ORM\Column(name: 'published', type: 'boolean')]
    private bool $published = false;

    /**
     * @throws InputRefused
     */
    public function __construct(string $id, string $event, string $title, ?string $description = null, ?string $reference = null)
    {
        $this->id = Text::uuid($id);
        $this->event = Text::identifier($event);
        $this->reference = null === $reference ? null : Text::identifier($reference);
        $this->title = Text::line($title, self::MAX_TITLE);
        $this->description = Text::optionalText($description, self::MAX_DESCRIPTION);
    }

    /**
     * @throws InputRefused
     */
    public function rewrite(string $title, ?string $description): void
    {
        $line = Text::line($title, self::MAX_TITLE);
        $this->description = Text::optionalText($description, self::MAX_DESCRIPTION);
        $this->title = $line;
        ++$this->revision;
    }

    /**
     * Gives the talk its time and its room; `null` takes the time away.
     *
     * @throws InputRefused
     */
    public function schedule(?Interval $interval, ?string $room): void
    {
        $this->room = Text::optionalLine($room, self::MAX_ROOM);
        $this->startsAt = $interval instanceof Interval ? Text::utc($interval->start) : null;
        $this->endsAt = $interval instanceof Interval ? Text::utc($interval->end) : null;
    }

    public function publish(bool $published): void
    {
        $this->published = $published;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function description(): ?string
    {
        return $this->description;
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function room(): ?string
    {
        return $this->room;
    }

    /**
     * When the talk is given, `null` while it has no time.
     */
    public function interval(DateTimeZone $timezone): ?Interval
    {
        return $this->startsAt instanceof DateTimeImmutable && $this->endsAt instanceof DateTimeImmutable
            ? Interval::ofTimestamps($this->startsAt->getTimestamp(), $this->endsAt->getTimestamp(), $timezone)
            : null;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }
}
