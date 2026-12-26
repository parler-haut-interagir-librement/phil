<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use SensitiveParameter;

/**
 * A pair of RSA keys of an actor of the site. Each rotation gives the next number, which names the key: a server that
 * kept the old one reads the actor again, since it does not know the new name.
 */
final readonly class ActorKey
{
    /**
     * @param int $number from 1
     */
    public function __construct(
        public Address $actor,
        public int $number,
        public string $publicPem,
        #[SensitiveParameter]
        public string $privatePem,
    ) {
    }

    /**
     * The fragment of the key's id under the address of its actor.
     */
    public function fragment(): string
    {
        return 1 === $this->number ? 'main-key' : 'key-'.$this->number;
    }

    public function id(): Address
    {
        return Address::of($this->actor->value.'#'.$this->fragment());
    }
}
