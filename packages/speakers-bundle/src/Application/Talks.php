<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Event\TalkRemoved;
use Phil\SpeakersBundle\Domain\Event\TalkUpdated;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The talks of an event, as the organisers manage them. Nothing here checks who asks: the application keeps these calls
 * to its organisers.
 */
final readonly class Talks
{
    public const int MAX_SPEAKERS = 20;

    public function __construct(
        private TalkRepository $talks,
        private SpeakerEventRepository $events,
        private ParticipationRepository $participations,
        private TalkSlides $slides,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    /**
     * @param list<string> $speakers  their identifiers, in the order of the programme, each invited to the event
     * @param string|null  $reference the application's own identifier of the session, by which it finds its attendees
     *
     * @throws NotFound
     * @throws InputRefused
     */
    public function create(string $event, string $title, ?string $description = null, array $speakers = [], ?string $reference = null): Talk
    {
        if (!$this->events->get($event) instanceof SpeakerEvent) {
            throw NotFound::of('event');
        }

        $talk = new Talk(Uuid::v7()->toRfc4122(), $event, $title, $description, $reference);
        $this->talks->add($talk, $this->invited($event, $speakers));
        $this->dispatcher?->dispatch(new TalkUpdated($talk->id));

        return $talk;
    }

    /**
     * @throws NotFound
     */
    public function get(string $id): Talk
    {
        return $this->talks->get($id) ?? throw NotFound::of('talk');
    }

    /**
     * @return list<Talk> by time, those without one last
     */
    public function ofEvent(string $event): array
    {
        return $this->talks->ofEvent($event);
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    public function rewrite(string $id, string $title, ?string $description): Talk
    {
        return $this->updated($this->talks->change($id, static fn (Talk $talk) => $talk->rewrite($title, $description)));
    }

    /**
     * Gives the talk its time and its room. `AvailabilityPlanner` says which times suit its speakers; nothing is
     * refused here, since an organiser may know better.
     *
     * @throws NotFound
     * @throws InputRefused when the time is outside the event
     */
    public function schedule(string $id, ?Interval $interval, ?string $room = null): Talk
    {
        $event = $this->events->get($this->get($id)->event) ?? throw NotFound::of('event');

        if ($interval instanceof Interval && !$event->span()->covers($interval)) {
            throw InputRefused::because(Refusal::Window);
        }

        return $this->updated($this->talks->change($id, static fn (Talk $talk) => $talk->schedule($interval, $room)));
    }

    /**
     * Shows the talk on the public page of its speakers, or takes it off.
     *
     * @throws NotFound
     */
    public function publish(string $id, bool $published): Talk
    {
        return $this->updated($this->talks->change($id, static fn (Talk $talk) => $talk->publish($published)));
    }

    /**
     * @param list<string> $speakers their identifiers, in the order of the programme, each invited to the event
     *
     * @throws NotFound
     * @throws InputRefused when one is not invited, or there are more than 20
     */
    public function assign(string $id, array $speakers): void
    {
        $talk = $this->get($id);
        $this->talks->assign($talk->id, $this->invited($talk->event, $speakers));
        $this->updated($talk);
    }

    /**
     * Removes a talk with its slides and their files, its feedback and its messages.
     */
    public function remove(string $id): bool
    {
        $talk = strtolower($id);
        $slides = $this->talks->slidesOf([$talk])[$talk] ?? [];

        if (!$this->talks->remove($talk)) {
            return false;
        }

        array_walk($slides, fn (Slides $one) => $this->slides->deleteFile($one));
        $this->dispatcher?->dispatch(new TalkRemoved($talk));

        return true;
    }

    /**
     * Writes what the speakers of a room read, and nobody else; an empty note removes it.
     *
     * @throws NotFound
     * @throws InputRefused
     */
    public function noteRoom(string $event, string $room, string $note): void
    {
        if (!$this->events->get($event) instanceof SpeakerEvent) {
            throw NotFound::of('event');
        }

        $written = new RoomNote($event, $room, $note);

        if ('' === $written->note()) {
            $this->talks->removeRoomNote($event, $written->room);
        } else {
            $this->talks->saveRoomNote($written);
        }
    }

    /**
     * @param list<string> $speakers
     *
     * @return list<string>
     *
     * @throws InputRefused
     */
    private function invited(string $event, array $speakers): array
    {
        $ids = array_values(array_unique(array_map(strtolower(...), $speakers)));

        if (\count($ids) > self::MAX_SPEAKERS) {
            throw InputRefused::because(Refusal::TooManySpeakers, ['%max%' => self::MAX_SPEAKERS]);
        }

        $invited = array_map(static fn (Participation $participation): string => $participation->speaker, $this->participations->ofEvent($event));

        return [] === array_diff($ids, $invited) ? $ids : throw InputRefused::because(Refusal::NotInvited);
    }

    private function updated(Talk $talk): Talk
    {
        $this->dispatcher?->dispatch(new TalkUpdated($talk->id));

        return $talk;
    }
}
