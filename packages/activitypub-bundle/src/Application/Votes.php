<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use InvalidArgumentException;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;

/**
 * Sends the votes of the members to the Fediverse, when the site chose to: any server that receives one reads who voted,
 * so they stay on the site by default. Tell the members before turning it on.
 */
final readonly class Votes
{
    public function __construct(
        private Outbox $outbox,
        private bool $enabled = false,
    ) {
    }

    /**
     * @param RemoteActor $recipient the author of the object, or the group it was written in
     *
     * @return bool false when the site keeps its votes
     */
    public function like(LocalActor $voter, Address $object, RemoteActor $recipient): bool
    {
        return $this->send($voter, $this->vote($voter, ActivityType::Like, $object, $recipient), $recipient);
    }

    /**
     * A vote against, which Lemmy and Mbin read and Mastodon ignores.
     *
     * @return bool false when the site keeps its votes
     */
    public function dislike(LocalActor $voter, Address $object, RemoteActor $recipient): bool
    {
        return $this->send($voter, $this->vote($voter, ActivityType::Dislike, $object, $recipient), $recipient);
    }

    /**
     * Takes back a vote. It leaves even once the site keeps its votes, for those sent before.
     */
    public function undo(LocalActor $voter, ActivityType $vote, Address $object, RemoteActor $recipient): void
    {
        if (!\in_array($vote, [ActivityType::Like, ActivityType::Dislike], true)) {
            throw new InvalidArgumentException(\sprintf('"%s" is not a vote.', $vote->value));
        }

        $undone = $this->vote($voter, $vote, $object, $recipient);
        $id = Address::of($undone->id->value.'/undo-'.sodium_bin2hex(random_bytes(8)));
        $this->outbox->send($voter, Activity::of($id, ActivityType::Undo, $voter->actor->id, $undone->toJsonLd(), [$recipient->id->value]), $recipient);
    }

    private function send(LocalActor $voter, Activity $vote, RemoteActor $recipient): bool
    {
        if ($this->enabled) {
            $this->outbox->send($voter, $vote, $recipient);
        }

        return $this->enabled;
    }

    private function vote(LocalActor $voter, ActivityType $type, Address $object, RemoteActor $recipient): Activity
    {
        $id = Address::of($voter->actor->id->value.'#'.strtolower($type->value).'s/'.hash('sha256', $object->value));

        return Activity::of($id, $type, $voter->actor->id, $object->value, [$recipient->id->value]);
    }
}
