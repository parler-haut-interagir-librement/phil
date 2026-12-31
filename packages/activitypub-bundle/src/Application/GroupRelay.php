<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use InvalidArgumentException;
use Phil\ActivitypubBundle\Application\Delivery\CurrentTexts;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * Makes a group of the site speak as Lemmy and Mbin expect (FEP-1b12): what a member writes to the group is announced by
 * the group to its followers, whole for the servers that keep the threads, and by address for Mastodon. The application
 * calls it once the activity is moderated: nothing is announced by itself.
 */
final readonly class GroupRelay
{
    /** What a group passes on; never an Announce, which two groups that follow each other would send back for ever. */
    private const array ANNOUNCED = [ActivityType::Create, ActivityType::Update, ActivityType::Delete, ActivityType::Undo, ActivityType::Like, ActivityType::Dislike];

    public function __construct(
        private Outbox $outbox,
        private ?CurrentTexts $texts = null,
    ) {
    }

    public function canAnnounce(LocalActor $group, Activity $activity): bool
    {
        return ActorType::Group === $group->actor->type
            && \in_array($activity->type, self::ANNOUNCED, true)
            // A Like or a Delete often names no public audience; a text not public stays between its readers.
            && ($activity->isPublic() || !\in_array($activity->type, [ActivityType::Create, ActivityType::Update], true))
            && $activity->isAddressedTo($group->actor->id);
    }

    /**
     * @return int how many deliveries were queued
     *
     * @throws InvalidArgumentException when the actor is not a group, or the activity is not a public one written to it
     */
    public function announce(LocalActor $group, Activity $activity): int
    {
        if (!$this->canAnnounce($group, $activity)) {
            throw new InvalidArgumentException(\sprintf('The group "%s" cannot announce "%s": it is not written to it, or not to announce.', $group->actor->id->value, $activity->id->value));
        }

        // Before the deliveries leave, so that one waiting since is not tried again with the former text.
        $this->texts?->relayed($activity);

        if ($activity->actor->host !== $group->actor->id->host && \in_array($activity->type, [ActivityType::Create, ActivityType::Update], true)) {
            $this->texts?->relayedFrom($activity->actor);
        }

        $document = [] === $activity->document ? $activity->toJsonLd() : $activity->document;
        unset($document['@context']);
        $deliveries = $this->outbox->publish($group, $this->activity($group, $activity->id->value, $document));
        $object = $activity->objectId();

        if (ActivityType::Create === $activity->type && null !== $object) {
            $deliveries += $this->outbox->publish($group, $this->activity($group, $object, $object));
        }

        return $deliveries;
    }

    /**
     * @param string|array<array-key, mixed> $object
     */
    private function activity(LocalActor $group, string $of, string|array $object): Activity
    {
        $id = Address::of($group->actor->id->value.'#announces/'.hash('sha256', $of));

        return Activity::of($id, ActivityType::Announce, $group->actor->id, $object, [Activity::PUBLIC], [$group->actor->followers->value]);
    }
}
