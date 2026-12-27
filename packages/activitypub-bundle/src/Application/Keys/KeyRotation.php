<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Keys;

use LogicException;
use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Outbox;
use Phil\ActivitypubBundle\Domain\ActivityType;
use Phil\ActivitypubBundle\Domain\Exception\ActorNotFound;
use Phil\ActivitypubBundle\Domain\Exception\UnreadableKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Activity;
use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * Replaces the key of an actor of the site and tells its followers' servers, by an Update of the actor. The deliveries
 * that wait are signed when they leave, so by the new key; a server that missed the Update reads the actor again, since
 * the id of the key is new.
 */
final readonly class KeyRotation
{
    public function __construct(
        private KeyRing $keys,
        private LocalActors $actors,
        private Outbox $outbox,
    ) {
    }

    /**
     * @return ActorKey the new key
     *
     * @throws ActorNotFound  when the site has no such actor
     * @throws LogicException when the actor does not take its key from the KeyRing: nothing is then replaced
     * @throws UnreadableKey  when the secret of the site no longer opens the key
     */
    public function rotate(string $username): ActorKey
    {
        $actor = $this->actor($username);

        // The first key of the ring and a key the application keeps itself may both be named `main-key`: the keys are compared.
        if ($actor->actor->publicKey->pem !== $this->keys->current($actor->actor->id)->publicPem) {
            throw new LogicException(\sprintf('The actor "%s" does not take its key from the KeyRing.', $username));
        }

        $key = $this->keys->rotate($actor->actor->id);
        $renewed = $this->actor($username);

        if (!$renewed->actor->publicKey->id->equals($key->id())) {
            throw new LogicException(\sprintf('LocalActors still returns the old key of "%s": it must read the KeyRing each time.', $username));
        }

        $id = Address::of($renewed->actor->id->value.'#updates/'.sodium_bin2hex(random_bytes(16)));
        $this->outbox->publish($renewed, Activity::of($id, ActivityType::Update, $renewed->actor->id, $renewed->actor->toJsonLd(), [Activity::PUBLIC]));

        return $key;
    }

    private function actor(string $username): LocalActor
    {
        return $this->actors->byUsername($username) ?? throw ActorNotFound::handle($username);
    }
}
