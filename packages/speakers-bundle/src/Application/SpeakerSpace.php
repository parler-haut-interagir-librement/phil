<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Application\View\SpaceTalk;
use Phil\SpeakersBundle\Application\View\SpaceView;
use Phil\SpeakersBundle\Domain\Contract\FeedbackRepository;
use Phil\SpeakersBundle\Domain\Contract\MessageRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Enum\SlidesAudience;
use Phil\SpeakersBundle\Domain\Event\TalkUpdated;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use SensitiveParameter;

/**
 * What a speaker does by their personal link alone, on what is theirs alone: every call takes the token, and a talk
 * they do not give is not found. Their profile changes at any time; their talks and availability until the event
 * closes them; slides and messages for as long as the link opens.
 */
final readonly class SpeakerSpace
{
    public const int MAX_ATTENDEES = 500;

    public function __construct(
        private SpeakerLinks $links,
        private Speakers $speakers,
        private SpeakerEvents $events,
        private SpeakerRepository $speakerRepository,
        private TalkRepository $talks,
        private TalkSlides $slides,
        private FeedbackRepository $feedback,
        private MessageRepository $messageRepository,
        private AttendeeMessages $messages,
        private ClockInterface $clock,
        private ?AttendeeDirectory $directory = null,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    /**
     * The space a link opens, `null` when it opens nothing.
     */
    public function view(#[SensitiveParameter] string $token): ?SpaceView
    {
        try {
            $participation = $this->enter($token);
            $speaker = $this->speakers->get($participation->speaker);
            $event = $this->events->get($participation->event);
        } catch (NotFound) {
            return null;
        }

        $span = $event->span();

        return new SpaceView(
            $speaker->id,
            $speaker->profile(),
            $speaker->isPublished(),
            $event->name(),
            $event->timezone()->getName(),
            $span->start,
            $span->end,
            $event->editableUntil(),
            $event->isEditableAt($this->clock->now()),
            $participation->biography(),
            $participation->availability($event->timezone()),
            $this->talks($speaker, $event),
        );
    }

    /**
     * Changes the profile, kept from one event to the next, the biography of this event only, and whether the speaker
     * has a public page.
     *
     * @throws NotFound     when the link opens nothing
     * @throws InputRefused
     */
    public function saveProfile(#[SensitiveParameter] string $token, SpeakerProfile $profile, ?string $eventBiography, bool $published): void
    {
        $participation = $this->enter($token);
        $this->events->writeBiography($participation->event, $participation->speaker, $eventBiography);
        $this->speakers->revise($participation->speaker, $profile);
        $this->speakers->publish($participation->speaker, $published);
    }

    /**
     * @param AvailabilityWindows|null $windows `null` takes the answer back
     *
     * @throws NotFound     when the link opens nothing
     * @throws InputRefused when the event no longer takes changes, or a window is outside it
     */
    public function giveAvailability(#[SensitiveParameter] string $token, ?AvailabilityWindows $windows): void
    {
        $participation = $this->enter($token);
        $this->checkEditable($participation);
        $this->events->giveAvailability($participation->event, $participation->speaker, $windows);
    }

    /**
     * @param int $revision the revision the form was filled from: a talk changed since then is not overwritten
     *
     * @throws NotFound     when the link opens nothing, or the talk is not theirs
     * @throws InputRefused when the event no longer takes changes, or the talk changed meanwhile
     */
    public function rewriteTalk(#[SensitiveParameter] string $token, string $talk, string $title, ?string $description, int $revision): void
    {
        $participation = $this->enter($token);
        $theirs = $this->theirs($participation, $talk);
        $this->checkEditable($participation);
        $this->talks->change($theirs->id, static function (Talk $one) use ($title, $description, $revision): void {
            if ($one->revision() !== $revision) {
                throw InputRefused::because(Refusal::Stale);
            }

            $one->rewrite($title, $description);
        });
        $this->dispatcher?->dispatch(new TalkUpdated($theirs->id));
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    public function addSlidesAddress(#[SensitiveParameter] string $token, string $talk, string $label, string $url, SlidesAudience $audience): Slides
    {
        return $this->slides->addAddress($this->theirs($this->enter($token), $talk)->id, $label, $url, $audience);
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    public function addSlidesFile(#[SensitiveParameter] string $token, string $talk, string $label, string $path, SlidesAudience $audience): Slides
    {
        return $this->slides->addFile($this->theirs($this->enter($token), $talk)->id, $label, $path, $audience);
    }

    /**
     * @throws NotFound
     */
    public function removeSlides(#[SensitiveParameter] string $token, string $talk, string $slides): void
    {
        $this->slides->remove($this->theirs($this->enter($token), $talk)->id, $slides);
    }

    /**
     * Slides of one of the speaker's talks, whoever they are shown to.
     *
     * @throws NotFound
     */
    public function slides(#[SensitiveParameter] string $token, string $id): Slides
    {
        $slides = $this->talks->slides($id) ?? throw NotFound::of('slides');
        $this->theirs($this->enter($token), $slides->talk);

        return $slides;
    }

    /**
     * @throws NotFound
     * @throws InputRefused
     */
    public function messageAttendees(#[SensitiveParameter] string $token, string $talk, string $subject, string $body): void
    {
        $participation = $this->enter($token);
        $this->messages->send($this->theirs($participation, $talk)->id, $participation->speaker, $subject, $body);
    }

    /**
     * @throws NotFound
     */
    private function enter(#[SensitiveParameter] string $token): Participation
    {
        return $this->links->open($token) ?? throw NotFound::of('space');
    }

    /**
     * @throws NotFound when the talk is not one the speaker gives at the event of the link
     */
    private function theirs(Participation $participation, string $id): Talk
    {
        $talk = $this->talks->get($id);

        if (!$talk instanceof Talk || $talk->event !== $participation->event || !\in_array($participation->speaker, $this->talks->speakers([$talk->id])[$talk->id] ?? [], true)) {
            throw NotFound::of('talk');
        }

        return $talk;
    }

    /**
     * @throws InputRefused
     */
    private function checkEditable(Participation $participation): void
    {
        if (!$this->events->get($participation->event)->isEditableAt($this->clock->now())) {
            throw InputRefused::because(Refusal::Closed);
        }
    }

    /**
     * @return list<SpaceTalk>
     */
    private function talks(Speaker $speaker, SpeakerEvent $event): array
    {
        $talks = array_values(array_filter($this->talks->ofSpeaker($speaker->id), static fn (Talk $talk): bool => $talk->event === $event->id));
        $ids = array_map(static fn (Talk $talk): string => $talk->id, $talks);
        $named = $this->talks->speakers($ids);
        $names = array_map(static fn (Speaker $one): string => $one->name(), $this->speakerRepository->many(array_values(array_unique(array_merge(...array_values($named))))));
        $slides = $this->talks->slidesOf($ids);
        $feedback = $this->feedback->ofTalks($ids);
        $sent = $this->messageRepository->counts($ids);
        $notes = array_map(static fn (RoomNote $note): string => $note->note(), $this->talks->roomNotes($event->id));

        return array_map(fn (Talk $talk): SpaceTalk => new SpaceTalk(
            $talk,
            $talk->interval($event->timezone()),
            array_values(array_filter(array_map(static fn (string $id): string => $names[$id] ?? '', $named[$talk->id] ?? []), static fn (string $name): bool => '' !== $name)),
            $slides[$talk->id] ?? [],
            null === $talk->room() ? null : $notes[$talk->room()] ?? null,
            $feedback[$talk->id] ?? [],
            $this->directory?->count($talk),
            $this->directory?->attendees($talk, self::MAX_ATTENDEES) ?? [],
            $this->messages->areOn() ? max(0, $this->messages->perTalk - ($sent[$talk->id] ?? 0)) : 0,
        ), $talks);
    }
}
