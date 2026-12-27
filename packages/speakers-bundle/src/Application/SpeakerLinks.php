<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use DateInterval;
use DateTimeImmutable;
use LogicException;
use Phil\AccessLinks\AccessLinks;
use Phil\AccessLinks\Exception\InvalidConfiguration;
use Phil\AccessLinks\Exception\UnknownInvitation;
use Phil\AccessLinks\InvitationAccess;
use Phil\AccessLinks\IssuedLink;
use Phil\SpeakersBundle\Application\Message\SendRequestedLinks;
use Phil\SpeakersBundle\Application\Message\SendSpeakerLink;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Participation;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The personal link of a speaker at an event, on `phil/access-links`: it opens their space without an account, until
 * some time after the event, or after it is issued when the event is over. Only the keyed hash of its token is kept.
 */
final readonly class SpeakerLinks
{
    private DateInterval $lifetime;

    /**
     * @param string $lifetime how long a link opens after the event ends, an ISO 8601 duration
     */
    public function __construct(
        private AccessLinks $links,
        private ParticipationRepository $participations,
        private SpeakerEventRepository $events,
        private ClockInterface $clock,
        private ?MessageBusInterface $bus = null,
        string $lifetime = 'P90D',
    ) {
        $this->lifetime = new DateInterval($lifetime);
    }

    /**
     * A new link for a speaker; those they have keep opening. The token is in this object and nowhere else.
     *
     * @throws NotFound when the speaker is not invited to the event
     */
    public function issue(string $event, string $speaker): IssuedLink
    {
        return $this->issueTo($this->participations->of($event, $speaker) ?? throw NotFound::of('participation'));
    }

    /**
     * Has a fresh link sent by mail, through Messenger.
     *
     * @throws NotFound when the speaker is not invited to the event
     */
    public function send(string $event, string $speaker): void
    {
        $participation = $this->participations->of($event, $speaker) ?? throw NotFound::of('participation');
        $this->bus()->dispatch(new SendSpeakerLink($participation->id));
    }

    /**
     * Has the links of a speaker sent again to their address, through Messenger, one mail for each event whose link
     * opens now. Nothing tells the caller whether the address is a speaker's.
     *
     * @param string $email the address as `Speaker::address()` gives it
     */
    public function request(#[SensitiveParameter] string $email): void
    {
        $this->bus()->dispatch(new SendRequestedLinks($email));
    }

    /**
     * Whether a link of this speaker opens now.
     */
    public function isOpen(Participation $participation): bool
    {
        $invitation = $participation->invitation();

        return null !== $invitation && $this->opensUntil($invitation, $this->clock->now());
    }

    /**
     * @throws NotFound when the event is gone
     */
    public function issueTo(Participation $participation): IssuedLink
    {
        $before = $participation->invitation();
        $event = $this->events->get($participation->event) ?? throw NotFound::of('event');
        $endsAt = $event->span()->end;

        if (null !== $before && $this->opensUntil($before, $endsAt)) {
            try {
                return $this->links->reissue($before);
            } catch (InvalidConfiguration) {
                // Every link of this invitation was used up: a new invitation takes over below.
            }
        }

        $expiresAt = max($endsAt, $this->clock->now())->add($this->lifetime);
        $issued = $this->links->invite('speakers:'.$event->id, Uuid::v7()->toRfc4122(), $expiresAt);
        $current = $this->participations->change($participation->id, static function (Participation $one) use ($before, $issued): void {
            if ($one->invitation() === $before) {
                $one->attachInvitation($issued->invitation->id);
            }
        })->invitation();

        if (null === $current || $current === $issued->invitation->id) {
            return $issued;
        }

        // Another request invited the speaker meanwhile: one invitation stays, with a link for each.
        $this->links->revoke($issued->invitation->id);

        return $this->links->reissue($current);
    }

    /**
     * Whose space a link opens now, `null` when it opens nothing. Opening changes nothing.
     */
    public function open(#[SensitiveParameter] string $token): ?Participation
    {
        $access = $this->links->open($token);

        return $access instanceof InvitationAccess ? $this->participations->ofInvitation($access->invitation->id) : null;
    }

    /**
     * Closes every link of a speaker at an event. A link issued later opens again.
     */
    public function revoke(string $event, string $speaker): bool
    {
        $participation = $this->participations->of($event, $speaker);

        return $participation instanceof Participation && $this->close($participation);
    }

    public function close(Participation $participation): bool
    {
        $invitation = $participation->invitation();

        return null !== $invitation && $this->revokeInvitation($invitation);
    }

    /**
     * Closes every link of an invitation of `phil/access-links`.
     */
    public function revokeInvitation(string $invitation): bool
    {
        try {
            return $this->links->revoke($invitation);
        } catch (UnknownInvitation) {
            return false;
        }
    }

    private function bus(): MessageBusInterface
    {
        return $this->bus ?? throw new LogicException('Sending a link needs symfony/messenger, symfony/mailer and symfony/translation.');
    }

    /**
     * Whether the links of an invitation open now and until the event ends: one issued before the event was put off may
     * expire before it.
     */
    private function opensUntil(string $invitation, DateTimeImmutable $endsAt): bool
    {
        try {
            $issued = $this->links->invitation($invitation);

            return $issued->opensAt($this->clock->now()) && $issued->expiresAt >= $endsAt;
        } catch (UnknownInvitation) {
            return false;
        }
    }
}
