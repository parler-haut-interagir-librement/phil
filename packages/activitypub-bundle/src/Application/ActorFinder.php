<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use Phil\ActivitypubBundle\Application\Contract\RemoteActors;
use Phil\ActivitypubBundle\Application\Contract\RemoteWebFinger;
use Phil\ActivitypubBundle\Domain\Exception\ActivitypubException;
use Phil\ActivitypubBundle\Domain\ValueObject\Handle;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;

/**
 * Finds an actor of another server from what a member types: `@name@host`, or `!group@host` for a group of Lemmy or Mbin.
 * Bound how often a member may ask, with phil/rate-limit for example: each search makes two requests to other servers.
 */
final readonly class ActorFinder
{
    public function __construct(
        private RemoteWebFinger $webFinger,
        private RemoteActors $actors,
        private InstancePolicy $policy,
    ) {
    }

    /**
     * @throws ActivitypubException when the text is no handle, its server is not federated with or does not answer, or
     *                              no actor goes by it
     */
    public function find(string $handle): RemoteActor
    {
        $handle = Handle::fromString(trim($handle));
        $this->policy->check($handle->host);
        $address = $this->webFinger->resolve($handle);
        // The handle's host may leave the actor to another one, which has its own place in the policy.
        $this->policy->check($address->host);

        return $this->actors->fetch($address);
    }
}
