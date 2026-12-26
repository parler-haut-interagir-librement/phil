<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\View;

use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Talk;

/**
 * A talk in the space of one of its speakers.
 */
final readonly class SpaceTalk
{
    /** The mean of the ratings, `null` without any. */
    public ?float $rating;

    /** @var list<string> */
    public array $attendees;

    /**
     * @param Interval|null  $interval      when it is given, in the time zone of the event
     * @param list<string>   $speakers      the names of all its speakers
     * @param list<Slides>   $slides
     * @param string|null    $roomNote      what the organisers tell the speakers of its room
     * @param list<Feedback> $feedback
     * @param int|null       $attendeeCount `null` when the application gives no directory of attendees
     * @param list<Attendee> $attendees     the first of them, whose names alone are kept here
     * @param int            $messagesLeft  how many messages may still go to the attendees
     */
    public function __construct(
        public Talk $talk,
        public ?Interval $interval,
        public array $speakers,
        public array $slides,
        public ?string $roomNote,
        public array $feedback,
        public ?int $attendeeCount,
        array $attendees,
        public int $messagesLeft,
    ) {
        $this->rating = [] === $feedback ? null : array_sum(array_map(static fn (Feedback $one): int => $one->rating(), $feedback)) / \count($feedback);
        $this->attendees = array_map(static fn (Attendee $attendee): string => $attendee->name, $attendees);
    }
}
