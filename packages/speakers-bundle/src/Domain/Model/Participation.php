<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

/**
 * A speaker at one event: the biography written for it, when it differs from their profile, when they are available,
 * and the invitation of `phil/access-links` behind their personal link, never its token.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_speakers_participation_once', columns: ['event_id', 'speaker_id'])]
#[ORM\UniqueConstraint(name: 'phil_speakers_participation_invitation', columns: ['invitation'])]
#[ORM\Index(name: 'phil_speakers_participation_speaker', columns: ['speaker_id'])]
final class Participation
{
    public const string TABLE = 'phil_speakers_participation';

    public const int MAX_WINDOWS = 50;

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'event_id', length: 64)]
    public readonly string $event;

    #[ORM\Column(name: 'speaker_id', length: 36, options: ['fixed' => true])]
    public readonly string $speaker;

    #[ORM\Column(name: 'biography', type: 'text', nullable: true)]
    private ?string $biography = null;

    /** @var list<array{int, int}>|null the Unix timestamps of each window */
    #[ORM\Column(name: 'availability', type: 'json', nullable: true)]
    private ?array $availability = null;

    #[ORM\Column(name: 'invitation', length: 32, nullable: true, options: ['fixed' => true])]
    private ?string $invitation = null;

    #[ORM\Column(name: 'added_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $addedAt;

    /**
     * @throws InputRefused
     */
    public function __construct(string $id, string $event, string $speaker, DateTimeImmutable $now)
    {
        $this->id = Text::uuid($id);
        $this->event = Text::identifier($event);
        $this->speaker = Text::uuid($speaker);
        $this->addedAt = Text::utc($now);
    }

    /**
     * The biography shown at this event only; none goes back to the one of the profile.
     *
     * @throws InputRefused
     */
    public function writeBiography(?string $biography): void
    {
        $this->biography = Text::optionalText($biography, SpeakerProfile::MAX_BIOGRAPHY);
    }

    /**
     * Records when the speaker is available, each window cut to the span of the event; `null` takes the answer back.
     *
     * @throws InputRefused when a window is outside the event, or there are more than 50
     */
    public function giveAvailability(?AvailabilityWindows $windows, SpeakerEvent $event): void
    {
        if (!$windows instanceof AvailabilityWindows) {
            $this->availability = null;

            return;
        }

        if (\count($windows->intervals) > self::MAX_WINDOWS) {
            throw InputRefused::because(Refusal::TooManyWindows, ['%max%' => self::MAX_WINDOWS]);
        }

        $span = $event->span();

        if (array_any($windows->intervals, static fn (Interval $window): bool => !$window->overlaps($span))) {
            throw InputRefused::because(Refusal::Window);
        }

        $kept = $windows->intersect(new AvailabilityWindows([$span]));
        $this->availability = array_map(static fn (Interval $window): array => [$window->from, $window->until], $kept->intervals);
    }

    /**
     * When the speaker is available, `null` while they have not said.
     */
    public function availability(DateTimeZone $timezone): ?AvailabilityWindows
    {
        return null === $this->availability ? null : new AvailabilityWindows(array_map(static fn (array $window): Interval => Interval::ofTimestamps($window[0], $window[1], $timezone), $this->availability));
    }

    public function biography(): ?string
    {
        return $this->biography;
    }

    /**
     * The identifier of the invitation of `phil/access-links`, `null` before the first link.
     */
    public function invitation(): ?string
    {
        return $this->invitation;
    }

    public function attachInvitation(string $invitation): void
    {
        $this->invitation = 1 === preg_match('/^[0-9a-f]{32}$/D', $invitation) ? $invitation : throw InputRefused::because(Refusal::Identifier);
    }

    public function addedAt(): DateTimeImmutable
    {
        return $this->addedAt;
    }
}
