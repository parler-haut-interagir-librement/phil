<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Domain\Contract\FeedbackRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Event\FeedbackGiven;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Feedback;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Domain\Text;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use SensitiveParameter;
use Symfony\Component\Uid\Uuid;

/**
 * The feedback of the attendees on a talk, from its end until some time after: one per person, which they may change.
 * It is anonymous to the speakers unless the person signs it.
 */
final readonly class Feedbacks
{
    private const int PAGE = 500;

    private DateInterval $window;

    /**
     * @param string $key    the key that hides who gave each feedback, 32 bytes or more; another key makes them strangers
     * @param string $window how long after a talk its feedback is taken, an ISO 8601 duration
     *
     * @throws InvalidArgumentException when the key is too short
     */
    public function __construct(
        private FeedbackRepository $feedback,
        private TalkRepository $talks,
        private ClockInterface $clock,
        #[SensitiveParameter]
        private string $key,
        private ?AttendeeDirectory $directory = null,
        private ?EventDispatcherInterface $dispatcher = null,
        string $window = 'P30D',
    ) {
        if (\strlen($key) < 32) {
            throw new InvalidArgumentException('The key of the feedback is at least 32 bytes: read it from the secrets vault.');
        }

        $this->window = new DateInterval($window);
    }

    /**
     * Keeps the feedback of a person on a talk, in the place of the one they gave before.
     *
     * @param string      $person    who gives it, as the `AttendeeDirectory` knows them; never shown
     * @param string|null $signature the name shown to the speakers; anonymous by default
     *
     * @throws NotFound     when there is no such talk
     * @throws InputRefused when feedback is not taken now, the person did not attend, or a value is out of bounds
     */
    public function give(string $talk, string $person, int $rating, ?string $comment = null, ?string $signature = null): void
    {
        $about = $this->talks->get($talk) ?? throw NotFound::of('talk');
        $now = $this->clock->now();

        if (!$this->isOpen($about, $now)) {
            throw InputRefused::because(Refusal::FeedbackClosed);
        }

        if ('' === $person || $this->directory instanceof AttendeeDirectory && !$this->directory->find($about, $person) instanceof Attendee) {
            throw InputRefused::because(Refusal::NotAttendee);
        }

        $this->feedback->give(new Feedback(Uuid::v7()->toRfc4122(), $about->id, $this->author($about->id, $person), $rating, $comment, $signature, $now));
        $this->dispatcher?->dispatch(new FeedbackGiven($about->id));
    }

    /**
     * What a person said of a talk, to fill their form again.
     */
    public function of(string $talk, string $person): ?Feedback
    {
        return $this->feedback->ofAuthors([$this->author(strtolower($talk), $person)])[0] ?? null;
    }

    /**
     * Whether a published talk takes feedback at this moment.
     */
    public function isOpen(Talk $talk, DateTimeImmutable $now): bool
    {
        $interval = $talk->interval(Text::timezone('UTC'));

        return $talk->isPublished() && $interval instanceof Interval && $interval->end <= $now && $now < $interval->end->add($this->window);
    }

    /**
     * Every feedback a person gave.
     *
     * @return list<Feedback>
     */
    public function ofPerson(string $person): array
    {
        $found = [];

        foreach ($this->authors($person) as $authors) {
            array_push($found, ...$this->feedback->ofAuthors($authors));
        }

        return $found;
    }

    public function forgetPerson(string $person): int
    {
        $forgotten = 0;

        foreach ($this->authors($person) as $authors) {
            $forgotten += $this->feedback->forgetAuthors($authors);
        }

        return $forgotten;
    }

    /**
     * The hashes a person may have, by pages of talks: each talk has its own.
     *
     * @return iterable<list<string>>
     */
    private function authors(string $person): iterable
    {
        $after = '';

        do {
            $talks = $this->feedback->talks($after, self::PAGE);
            $after = (string) array_last($talks);

            if ([] !== $talks) {
                yield array_map(fn (string $talk): string => $this->author($talk, $person), $talks);
            }
        } while (self::PAGE === \count($talks));
    }

    private function author(string $talk, string $person): string
    {
        return hash_hmac('sha256', $talk."\n".$person, $this->key);
    }
}
