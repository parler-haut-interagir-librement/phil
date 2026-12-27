<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\WebFinger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `GET /.well-known/webfinger?resource=acct:name@host`.
 */
final readonly class WebFingerController
{
    public const string ROUTE = 'phil_activitypub_webfinger';

    public function __construct(
        private WebFinger $webFinger,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $resource = $request->query->getString('resource');

        if ('' === $resource) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $answer = $this->webFinger->resolve($resource);

        if (null === $answer) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        // RFC 7033 asks for CORS, so that a page of another site can find the actor.
        return new JsonResponse($answer, Response::HTTP_OK, ['Content-Type' => 'application/jrd+json', 'Access-Control-Allow-Origin' => '*']);
    }
}
