<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\LocalActor;
use Symfony\Component\HttpFoundation\Response;

/**
 * `GET /actors/{username}`: the document of an actor of the site.
 */
final readonly class ActorController
{
    public const string ROUTE = 'phil_activitypub_actor';

    public function __construct(
        private LocalActors $actors,
    ) {
    }

    public function __invoke(string $username): Response
    {
        $local = $this->actors->byUsername($username);

        if (!$local instanceof LocalActor) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        return ActivityResponse::of($local->actor->toJsonLd());
    }
}
