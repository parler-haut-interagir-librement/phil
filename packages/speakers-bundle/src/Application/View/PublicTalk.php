<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\View;

use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Model\Talk;

/**
 * A published talk on the page of its speaker.
 */
final readonly class PublicTalk
{
    public string $id;

    public string $title;

    public ?string $description;

    public string $event;

    /** When it is given, in the time zone of the event. */
    public ?Interval $interval;

    /**
     * @param list<Slides> $slides those shown to everyone
     */
    public function __construct(Talk $talk, SpeakerEvent $event, public array $slides)
    {
        $this->id = $talk->id;
        $this->title = $talk->title();
        $this->description = $talk->description();
        $this->event = $event->name();
        $this->interval = $talk->interval($event->timezone());
    }
}
