<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use DateTimeImmutable;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Event\AvailabilityGiven;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Text;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The events, and the speakers invited to each. Nothing here checks who asks: the application keeps these calls to its
 * organisers.
 */
final readonly class SpeakerEvents
{
    public function __construct(
        private SpeakerEventRepository $events,
        private ParticipationRepository $participations,
        private SpeakerRepository $speakers,
        private TalkRepository $talks,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $dispatcher = null,
        private ?SpeakerLinks $links = null,
    ) {
    }

    /**
     * Declares an event under the application's identifier, or changes it.
     *
     * @param DateTimeImmutable|null $editableUntil until when speakers change their talks and their availability, the
     *                                              start of the event by default
     *
     * @throws InputRefused
     */
    public function save(string $id, string $name, string $timezone, DateTimeImmutable $startsAt, DateTimeImmutable $endsAt, ?DateTimeImmutable $editableUntil = null): SpeakerEvent
    {
        $event = $this->events->get(Text::identifier($id));

        if ($event instanceof SpeakerEvent) {
            $event->revise($name, $timezone, $startsAt, $endsAt, $editableUntil);
        } else {
            $event = new SpeakerEvent($id, $name, $timezone, $startsAt, $endsAt, $editableUntil);
        }

        $this->events->save($event);

        return $event;
    }

    /**
     * @throws NotFound
     */
    public function get(string $id): SpeakerEvent
    {
        return $this->events->get($id) ?? throw NotFound::of('event');
    }

    /**
     * Invites a speaker to an event; one invited already keeps what they gave.
     *
     * @throws NotFound
     */
    public function invite(string $event, string $speaker): Participation
    {
        $this->get($event);
        $invited = $this->speakers->get($speaker)->id ?? throw NotFound::of('speaker');
        $participation = $this->participations->of($event, $invited);

        if (!$participation instanceof Participation) {
            $participation = new Participation(Uuid::v7()->toRfc4122(), $event, $invited, $this->clock->now());
            $this->participations->add($participation);
        }

        return $participation;
    }

    /**
     * Takes a speaker off an event: their link closes, their availability goes, and their name leaves its talks.
     */
    public function withdraw(string $event, string $speaker): bool
    {
        $participation = $this->participations->of($event, $speaker);

        if (!$participation instanceof Participation) {
            return false;
        }

        $this->links?->close($participation);
        $this->talks->withdraw($participation->speaker, $event);

        return $this->participations->remove($participation->id);
    }

    /**
     * @return list<Participation>
     */
    public function participations(string $event): array
    {
        return $this->participations->ofEvent($event);
    }

    /**
     * Records when a speaker is available at an event; `null` takes the answer back.
     *
     * @throws NotFound     when the speaker is not invited to the event
     * @throws InputRefused when a window is outside the event
     */
    public function giveAvailability(string $event, string $speaker, ?AvailabilityWindows $windows): void
    {
        $about = $this->get($event);
        $participation = $this->participations->of($event, $speaker) ?? throw NotFound::of('participation');
        $this->participations->change($participation->id, static fn (Participation $one) => $one->giveAvailability($windows, $about));
        $this->dispatcher?->dispatch(new AvailabilityGiven($event, $participation->speaker));
    }

    /**
     * Writes the biography shown at one event only; `null` goes back to the one of the profile.
     *
     * @throws NotFound
     * @throws InputRefused
     */
    public function writeBiography(string $event, string $speaker, ?string $biography): void
    {
        $participation = $this->participations->of($event, $speaker) ?? throw NotFound::of('participation');
        $this->participations->change($participation->id, static fn (Participation $one) => $one->writeBiography($biography));
    }
}
