<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Symfony\Component\HttpFoundation\Response;

/**
 * `GET /actors/{username}/objects/{key}`: a public text of the actor, or 410 with its Tombstone once it is deleted. A text
 * that is not public is not found, as if it did not exist.
 */
final readonly class ObjectController
{
    public const string ROUTE = 'phil_activitypub_object';

    public function __construct(
        private LocalActors $actors,
        private ObjectStore $objects,
    ) {
    }

    public function __invoke(string $username, string $key): Response
    {
        $local = $this->actors->byUsername($username);
        $object = $local instanceof LocalActor ? $this->objects->find(Address::of($local->actor->id->value.Publisher::OBJECTS.$key)) : null;

        if (!$object instanceof PublishedObject || !$object->public) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        return $object->isDeleted()
            ? ActivityResponse::of(['@context' => Actor::CONTEXT, 'id' => $object->id->value, 'type' => 'Tombstone'], Response::HTTP_GONE)
            : ActivityResponse::of(['@context' => Actor::CONTEXT, ...$object->document]);
    }
}
