<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Application\View\CommonAvailability;
use Phil\SpeakersBundle\Application\View\ScheduleConflict;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;

/**
 * When the speakers of a talk can all give it, and which talks of an event are at a time that does not suit them.
 */
final readonly class AvailabilityPlanner
{
    public function __construct(
        private TalkRepository $talks,
        private SpeakerEventRepository $events,
        private ParticipationRepository $participations,
    ) {
    }

    /**
     * The spans of the event every speaker of the talk is available in, their other talks taken out. A speaker who has
     * not answered narrows nothing but by those talks, and is named in `unanswered`.
     *
     * @param int $minutes leaves out the spans too short to hold the talk
     *
     * @throws NotFound
     */
    public function common(string $talk, int $minutes = 1): CommonAvailability
    {
        $planned = $this->talks->get($talk) ?? throw NotFound::of('talk');
        $event = $this->events->get($planned->event) ?? throw NotFound::of('event');
        $timezone = $event->timezone();
        $windows = new AvailabilityWindows([$event->span()]);
        $unanswered = [];

        foreach ($this->talks->speakers([$planned->id])[$planned->id] ?? [] as $speaker) {
            $given = $this->participations->of($event->id, $speaker)?->availability($timezone);

            if ($given instanceof AvailabilityWindows) {
                $windows = $windows->intersect($given);
            } else {
                $unanswered[] = $speaker;
            }

            $others = array_filter($this->talks->ofSpeaker($speaker), static fn (Talk $other): bool => $other->id !== $planned->id);
            $busy = array_filter(array_map(static fn (Talk $other): ?Interval => $other->interval($timezone), $others));
            $windows = $windows->without(new AvailabilityWindows(array_values($busy)));
        }

        return new CommonAvailability($windows->atLeast(max(1, $minutes)), $unanswered);
    }

    /**
     * The talks of an event given while one of their speakers is not available, or gives another talk of the event.
     *
     * @return list<ScheduleConflict>
     *
     * @throws NotFound
     */
    public function conflicts(string $event): array
    {
        $timezone = ($this->events->get($event) ?? throw NotFound::of('event'))->timezone();
        $availability = [];

        foreach ($this->participations->ofEvent($event) as $participation) {
            $availability[$participation->speaker] = $participation->availability($timezone);
        }

        $talks = $this->talks->ofEvent($event);
        $speakers = $this->talks->speakers(array_map(static fn (Talk $talk): string => $talk->id, $talks));
        $given = [];
        $conflicts = [];

        foreach ($talks as $talk) {
            $interval = $talk->interval($timezone);

            if (!$interval instanceof Interval) {
                continue;
            }

            foreach ($speakers[$talk->id] ?? [] as $speaker) {
                $windows = $availability[$speaker] ?? null;

                if ($windows instanceof AvailabilityWindows && !$windows->cover($interval)) {
                    $conflicts[] = new ScheduleConflict($talk->id, $speaker);
                }

                foreach ($given[$speaker] ?? [] as [$other, $taken]) {
                    if ($taken->overlaps($interval)) {
                        $conflicts[] = new ScheduleConflict($talk->id, $speaker, $other);
                    }
                }

                $given[$speaker][] = [$talk->id, $interval];
            }
        }

        return $conflicts;
    }
}
