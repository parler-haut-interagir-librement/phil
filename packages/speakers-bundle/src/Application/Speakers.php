<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Application\Contract\MemberProfiles;
use Phil\SpeakersBundle\Domain\Contract\MessageRepository;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Event\SpeakerCreated;
use Phil\SpeakersBundle\Domain\Event\SpeakerErased;
use Phil\SpeakersBundle\Domain\Event\SpeakerUpdated;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The speakers, as the organisers manage them. Nothing here checks who asks: the application keeps these calls to its
 * organisers.
 */
final readonly class Speakers
{
    public const int MAX_FOUND = 100;

    public function __construct(
        private SpeakerRepository $speakers,
        private ParticipationRepository $participations,
        private TalkRepository $talks,
        private MessageRepository $messages,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private ?SpeakerLinks $links = null,
        private ?MemberProfiles $members = null,
    ) {
    }

    /**
     * @throws InputRefused when a value is refused, or another speaker has the address or the account
     */
    public function create(SpeakerProfile $profile, ?string $email = null, ?ResourceReference $account = null, ?string $locale = null): Speaker
    {
        $speaker = new Speaker(Uuid::v7()->toRfc4122(), $profile, $this->clock->now(), $email, $account, $locale);
        $this->speakers->add($speaker);
        $this->events?->dispatch(new SpeakerCreated($speaker->id));

        return $speaker;
    }

    /**
     * The speaker already known under this account or this address, with the profile they have; a new one otherwise.
     *
     * @throws InputRefused
     */
    public function reuseOrCreate(SpeakerProfile $profile, ?string $email = null, ?ResourceReference $account = null, ?string $locale = null): Speaker
    {
        $known = $account instanceof ResourceReference ? $this->speakers->byAccount($account) : null;
        $address = Speaker::address($email);

        if (!$known instanceof Speaker && null !== $address) {
            $known = $this->speakers->byEmail($address);
        }

        return $known ?? $this->create($profile, $email, $account, $locale);
    }

    /**
     * @throws NotFound
     */
    public function get(string $id): Speaker
    {
        return $this->speakers->get($id) ?? throw NotFound::of('speaker');
    }

    /**
     * The first hundred speakers whose name holds the text.
     *
     * @return list<Speaker>
     */
    public function search(string $name = ''): array
    {
        return $this->speakers->search(mb_substr($name, 0, 120), self::MAX_FOUND);
    }

    /**
     * @param bool|null $published whether the speaker has a public page, unchanged when null
     *
     * @throws NotFound
     */
    public function revise(string $id, SpeakerProfile $profile, ?bool $published = null): Speaker
    {
        $speaker = $this->speakers->change($id, function (Speaker $speaker) use ($profile, $published): void {
            $speaker->revise($profile, $this->clock->now());
            $speaker->publish($published ?? $speaker->isPublished(), $this->clock->now());
        });
        $this->events?->dispatch(new SpeakerUpdated($speaker->id));

        return $speaker;
    }

    /**
     * Changes how a speaker is reached. A new address does not close the links sent to the one before: revoke them
     * with `SpeakerLinks::revoke()` when it was not theirs.
     *
     * @throws NotFound
     * @throws InputRefused
     */
    public function contact(string $id, ?string $email, ?ResourceReference $account = null, ?string $locale = null): Speaker
    {
        $speaker = $this->speakers->change($id, fn (Speaker $speaker) => $speaker->contact($email, $account, $locale, $this->clock->now()));
        $this->events?->dispatch(new SpeakerUpdated($speaker->id));

        return $speaker;
    }

    /**
     * Opens or closes the speaker's public page.
     *
     * @throws NotFound
     */
    public function publish(string $id, bool $published): Speaker
    {
        $speaker = $this->speakers->change($id, fn (Speaker $speaker) => $speaker->publish($published, $this->clock->now()));
        $this->events?->dispatch(new SpeakerUpdated($speaker->id));

        return $speaker;
    }

    /**
     * Replaces the speaker's profile by the public one of their account; `false`, and nothing changes, when they have
     * no account or it shows no profile to everyone.
     *
     * @throws NotFound
     */
    public function copyFromAccount(string $id): bool
    {
        $account = $this->get($id)->account();
        $profile = $account instanceof ResourceReference ? $this->members?->publicProfile($account) : null;

        if (!$profile instanceof SpeakerProfile) {
            return false;
        }

        $this->revise($id, $profile);

        return true;
    }

    /**
     * Erases a speaker: their profile, their availability, their links, the messages they wrote, and their name on
     * their talks. The talks stay, with their slides: the organisers remove them with `Talks::remove()`.
     */
    public function erase(string $id): bool
    {
        foreach ($this->participations->ofSpeaker($id) as $participation) {
            $this->links?->close($participation);
            $this->participations->remove($participation->id);
        }

        $this->talks->withdraw($id);
        $this->messages->forgetSpeaker($id);

        if (!$this->speakers->remove($id)) {
            return false;
        }

        $this->events?->dispatch(new SpeakerErased(strtolower($id)));

        return true;
    }
}
