<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * The actors of the site in the tests, as an application would return them.
 */
final readonly class Actors implements LocalActors
{
    /** @var list<LocalActor> */
    private array $actors;

    public function __construct(LocalActor ...$actors)
    {
        $this->actors = array_values($actors);
    }

    public function byUsername(string $username): ?LocalActor
    {
        foreach ($this->actors as $actor) {
            if ($actor->actor->preferredUsername === $username) {
                return $actor;
            }
        }

        return null;
    }

    public function byId(Address $id): ?LocalActor
    {
        foreach ($this->actors as $actor) {
            if ($actor->actor->id->equals($id)) {
                return $actor;
            }
        }

        return null;
    }
}
