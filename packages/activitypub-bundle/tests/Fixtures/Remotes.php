<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Phil\ActivitypubBundle\Application\Contract\RemoteActors;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;

/**
 * The actors of other servers in the tests, by the address of their document.
 */
final class Remotes implements RemoteActors
{
    /** @var list<string> */
    public private(set) array $fetched = [];

    /** @var array<string, RemoteActor> */
    private array $actors = [];

    private ?int $status = 404;

    public function __construct(RemoteActor ...$actors)
    {
        foreach ($actors as $actor) {
            $this->actors[$actor->id->value] = $actor;
        }
    }

    /**
     * @param ?int $status the answer for an actor it does not know, null for none
     */
    public function answering(?int $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function fetch(Address $address): RemoteActor
    {
        $this->fetched[] = $address->value;

        return $this->actors[$address->document()] ?? throw null === $this->status ? RemoteUnreachable::at($address->document()) : RemoteUnreachable::status($address->document(), $this->status);
    }
}
