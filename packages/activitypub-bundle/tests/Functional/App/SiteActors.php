<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Functional\App;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\Keys\KeyRing;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ActorType;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * Alice, a member, and the group "club", who both sign with the KeyRing.
 */
final readonly class SiteActors implements LocalActors
{
    public function __construct(
        private KeyRing $keys,
        private string $origin,
    ) {
    }

    public function byUsername(string $username): ?LocalActor
    {
        $type = ['alice' => ActorType::Person, 'club' => ActorType::Group][$username] ?? null;

        if (null === $type) {
            return null;
        }

        $id = Address::of($this->origin.'/actors/'.$username);
        $key = $this->keys->current($id);

        return new LocalActor(Actor::at($id, $type, $username, ucfirst($username), $key->publicPem, keyFragment: $key->fragment()), $key->privatePem);
    }

    public function byId(Address $id): ?LocalActor
    {
        $prefix = $this->origin.'/actors/';

        return str_starts_with($id->value, $prefix) ? $this->byUsername(substr($id->value, \strlen($prefix))) : null;
    }
}
