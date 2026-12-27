<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\View;

use DateTimeImmutable;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

/**
 * The space of a speaker at an event, as their personal link opens it.
 */
final readonly class SpaceView
{
    /**
     * @param string|null              $biography    the one written for this event only
     * @param bool                     $editable     whether the talks and the availability still change
     * @param AvailabilityWindows|null $availability in the time zone of the event, `null` before an answer
     * @param list<SpaceTalk>          $talks
     */
    public function __construct(
        public string $speaker,
        public SpeakerProfile $profile,
        public bool $published,
        public string $event,
        public string $timezone,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public DateTimeImmutable $editableUntil,
        public bool $editable,
        public ?string $biography,
        public ?AvailabilityWindows $availability,
        public array $talks,
    ) {
    }
}
