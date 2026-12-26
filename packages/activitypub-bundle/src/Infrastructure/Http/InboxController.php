<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Application\Contract\LocalActors;
use Phil\ActivitypubBundle\Application\InboundRequest;
use Phil\ActivitypubBundle\Application\Inbox;
use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\Exception\InstanceRefused;
use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\SignatureRefused;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `POST /actors/{username}/inbox` and the shared `POST /inbox`.
 */
final readonly class InboxController
{
    public const string ROUTE = 'phil_activitypub_inbox';

    public const string SHARED_ROUTE = 'phil_activitypub_shared_inbox';

    public function __construct(
        private Inbox $inbox,
        private LocalActors $actors,
        private int $maxBytes,
    ) {
    }

    public function __invoke(Request $request, ?string $username = null): Response
    {
        $recipient = null === $username ? null : $this->actors->byUsername($username);

        if (null !== $username && !$recipient instanceof LocalActor) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $headers = [];

        foreach ($request->headers->keys() as $name) {
            $headers[$name] = implode(', ', $request->headers->all($name));
        }

        try {
            $body = RequestBody::read($request, $this->maxBytes);
            $this->inbox->receive(new InboundRequest($request->getMethod(), $request->getRequestUri(), $headers, $body), $recipient);
        } catch (RequestBodyTooLarge) {
            return new Response('', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        } catch (InvalidDocument) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        } catch (SignatureRefused) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        } catch (InstanceRefused) {
            return new Response('', Response::HTTP_FORBIDDEN);
        }

        return new Response('', Response::HTTP_ACCEPTED);
    }
}
