<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\Delivery\CurrentTexts;
use Phil\ActivitypubBundle\Application\Event\ActivityReceived;
use Phil\ActivitypubBundle\Application\Event\RemoteActorGone;
use Phil\ActivitypubBundle\Application\Signature\HttpSignatureVerifier;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Exception\InstanceRefused;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Document;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Receives the activities posted to the inboxes of the site: follows and their undoing are handled here, the rest is
 * handed to the listeners of ActivityReceived, once the answers to the follows of the site and the departure of an
 * actor are recorded.
 */
final readonly class Inbox
{
    public function __construct(
        private HttpSignatureVerifier $verifier,
        private InstancePolicy $policy,
        private LocalActors $actors,
        private Followers $followers,
        private Follows $follows,
        private EventDispatcherInterface $dispatcher,
        private ?CurrentTexts $texts = null,
    ) {
    }

    /**
     * @param ?LocalActor $recipient the actor of the inbox, null for the shared inbox
     *
     * @throws InvalidDocument  when the body is not an activity the bundle handles
     * @throws InstanceRefused  when the actor's server is not federated with, before any request to it
     * @throws SignatureRefused when the signature fails, or was made by another actor than the activity's
     */
    public function receive(InboundRequest $request, ?LocalActor $recipient = null): InboxOutcome
    {
        $activity = Activity::fromArray(Document::decode($request->body));
        $this->policy->check($activity->actor->host);

        try {
            $sender = $this->verifier->verify($request, $activity->actor);
        } catch (SignatureRefused $signatureRefused) {
            // A server often erases an actor before its Delete leaves, and nobody can read the key any more: the word of
            // the server, asked at the address of the actor, then stands for the signature.
            if (!$this->isDeparture($activity) || !$this->verifier->isGone($activity->actor)) {
                throw $signatureRefused;
            }

            $this->forget($activity->actor);

            return InboxOutcome::Received;
        }

        if (!$sender->id->equals($activity->actor)) {
            throw SignatureRefused::because('the signer is not the actor of the activity');
        }

        return match (true) {
            ActivityType::Follow === $activity->type => $this->follow($activity, $sender),
            ActivityType::Undo === $activity->type && ActivityType::Follow->value === $activity->objectType() => $this->unfollow($activity, $sender),
            default => $this->hand($activity, $sender, $recipient),
        };
    }

    private function follow(Activity $follow, RemoteActor $sender): InboxOutcome
    {
        $followed = $this->localActor($follow->objectId());

        if (!$followed instanceof LocalActor) {
            return InboxOutcome::Ignored;
        }

        return $this->followers->receive($followed, $follow, $sender);
    }

    private function unfollow(Activity $undo, RemoteActor $sender): InboxOutcome
    {
        \assert(\is_array($undo->object));
        $followed = $this->localActor(\is_string($undo->object['object'] ?? null) ? $undo->object['object'] : null);

        if (!$followed instanceof LocalActor) {
            return InboxOutcome::Ignored;
        }

        $this->followers->leave($followed, $sender->id);

        return InboxOutcome::Unfollowed;
    }

    private function hand(Activity $activity, RemoteActor $sender, ?LocalActor $recipient): InboxOutcome
    {
        if (\in_array($activity->type, [ActivityType::Accept, ActivityType::Reject], true)) {
            $this->follows->answered($activity, $sender);
        }

        if ($this->isDeparture($activity)) {
            $this->forget($sender->id);
        }

        $this->dispatcher->dispatch(new ActivityReceived($activity, $sender, $recipient));

        return InboxOutcome::Received;
    }

    private function isDeparture(Activity $activity): bool
    {
        return ActivityType::Delete === $activity->type && $activity->objectId() === $activity->actor->value;
    }

    private function forget(Address $actor): void
    {
        $this->texts?->departedElsewhere($actor);
        $this->followers->forget($actor);
        $this->follows->forget($actor);
        $this->dispatcher->dispatch(new RemoteActorGone($actor));
    }

    private function localActor(?string $id): ?LocalActor
    {
        try {
            return null === $id ? null : $this->actors->byId(Address::of($id, 'object'));
        } catch (InvalidDocument) {
            return null;
        }
    }
}
