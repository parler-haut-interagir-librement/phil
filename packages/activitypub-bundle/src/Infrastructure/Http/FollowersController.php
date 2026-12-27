<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\Contract\FollowerStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use Symfony\Component\HttpFoundation\Response;

/**
 * `GET /actors/{username}/followers`: how many follow the actor, as Mastodon shows it. Who they are stays on the site.
 */
final readonly class FollowersController
{
    public const string ROUTE = 'phil_activitypub_followers';

    public function __construct(
        private LocalActors $actors,
        private FollowerStore $followers,
    ) {
    }

    public function __invoke(string $username): Response
    {
        $local = $this->actors->byUsername($username);

        if (!$local instanceof LocalActor) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        return ActivityResponse::of([
            '@context' => Actor::CONTEXT,
            'id' => $local->actor->followers->value,
            'type' => 'OrderedCollection',
            'totalItems' => $this->followers->countOf($local->actor->id),
        ]);
    }
}
