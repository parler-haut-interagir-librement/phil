<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use Phil\SpeakersBundle\Application\View\ProgrammeSpeaker;
use Phil\SpeakersBundle\Application\View\PublicTalk;
use Phil\SpeakersBundle\Application\View\SpeakerPage;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\Talk;

/**
 * What the public reads: the page of a speaker who asked for one, with their published talks at every event, and the
 * speakers of a published talk for a programme.
 */
final readonly class SpeakerPages
{
    public function __construct(
        private SpeakerRepository $speakers,
        private SpeakerEventRepository $events,
        private ParticipationRepository $participations,
        private TalkRepository $talks,
    ) {
    }

    /**
     * The public page of a speaker, `null` when they have none.
     */
    public function page(string $id): ?SpeakerPage
    {
        $speaker = $this->speakers->get($id);

        if (!$speaker instanceof Speaker || !$speaker->isPublished()) {
            return null;
        }

        $talks = array_values(array_filter($this->talks->ofSpeaker($speaker->id), static fn (Talk $talk): bool => $talk->isPublished()));
        $events = $this->events->many(array_values(array_unique(array_map(static fn (Talk $talk): string => $talk->event, $talks))));
        $slides = $this->talks->slidesOf(array_map(static fn (Talk $talk): string => $talk->id, $talks));
        $shown = [];

        foreach ($talks as $talk) {
            if (isset($events[$talk->event])) {
                $shown[] = new PublicTalk($talk, $events[$talk->event], array_values(array_filter($slides[$talk->id] ?? [], static fn (Slides $one): bool => SlidesAudience::Everyone === $one->audience)));
            }
        }

        return new SpeakerPage($speaker->id, $speaker->profile(), $shown);
    }

    /**
     * The speakers of each published talk, in the order of the programme, each with the biography written for its
     * event or else the one of their profile. This is also what a schedule export names.
     *
     * @param list<string> $talks
     *
     * @return array<string, list<ProgrammeSpeaker>> by talk
     */
    public function programme(array $talks): array
    {
        $published = array_filter($this->talks->many($talks), static fn (Talk $talk): bool => $talk->isPublished());
        $named = $this->talks->speakers(array_values(array_map(static fn (Talk $talk): string => $talk->id, $published)));
        $speakers = $this->speakers->many(array_values(array_unique(array_merge(...array_values($named)))));
        $biographies = [];

        foreach (array_unique(array_map(static fn (Talk $talk): string => $talk->event, $published)) as $event) {
            foreach ($this->participations->ofEvent($event) as $participation) {
                $biographies[$event][$participation->speaker] = $participation;
            }
        }

        $programme = [];

        foreach ($published as $talk) {
            foreach ($named[$talk->id] ?? [] as $id) {
                if (isset($speakers[$id])) {
                    $programme[$talk->id][] = $this->named($speakers[$id], $biographies[$talk->event][$id] ?? null);
                }
            }
        }

        return $programme;
    }

    private function named(Speaker $speaker, ?Participation $participation): ProgrammeSpeaker
    {
        $profile = $speaker->profile();

        return new ProgrammeSpeaker($speaker->id, $profile->name, $profile->pronouns, $profile->headline, $participation?->biography() ?? $profile->biography, $speaker->isPublished());
    }
}
