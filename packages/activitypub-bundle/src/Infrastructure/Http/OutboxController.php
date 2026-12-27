<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Application\Publisher;
use Phil\ActivitypubBundle\Domain\Contract\ObjectStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use Phil\ActivitypubBundle\Domain\ValueObject\PublishedObject;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `GET /actors/{username}/outbox`: the public texts of the actor, the latest first, by pages.
 */
final readonly class OutboxController
{
    public const string ROUTE = 'phil_activitypub_outbox';

    public const int PAGE_SIZE = 20;

    public function __construct(
        private LocalActors $actors,
        private ObjectStore $objects,
    ) {
    }

    public function __invoke(Request $request, string $username): Response
    {
        $local = $this->actors->byUsername($username);

        if (!$local instanceof LocalActor) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $outbox = $local->actor->outbox->value;
        $total = $this->objects->countOf($local->actor->id);
        $last = max(1, (int) ceil($total / self::PAGE_SIZE));

        if (!$request->query->has('page')) {
            return ActivityResponse::of([
                '@context' => Actor::CONTEXT,
                'id' => $outbox,
                'type' => 'OrderedCollection',
                'totalItems' => $total,
                'first' => $outbox.'?page=1',
                'last' => $outbox.'?page='.$last,
            ]);
        }

        $page = filter_var($request->query->all()['page'] ?? null, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $last]]);

        if (!\is_int($page)) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $document = [
            '@context' => Actor::CONTEXT,
            'id' => $outbox.'?page='.$page,
            'type' => 'OrderedCollectionPage',
            'partOf' => $outbox,
            'totalItems' => $total,
            'orderedItems' => array_map(
                static fn (PublishedObject $object): array => array_diff_key(Publisher::creation($object)->toJsonLd(), array_flip(['@context'])),
                $this->objects->page($local->actor->id, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE),
            ),
        ];

        if ($page > 1) {
            $document['prev'] = $outbox.'?page='.($page - 1);
        }

        if ($page < $last) {
            $document['next'] = $outbox.'?page='.($page + 1);
        }

        return ActivityResponse::of($document);
    }
}
