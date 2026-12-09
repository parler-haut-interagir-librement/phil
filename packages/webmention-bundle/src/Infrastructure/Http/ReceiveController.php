<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Http;

use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use Phil\SafeHttp\SafeResponse;
use Phil\WebmentionBundle\Application\Receiver;
use Phil\WebmentionBundle\Domain\Exception\MentionRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Webmention endpoint: `source` and `target`, form-encoded in a body of 8 KiB at most, read before anything else.
 * Answers 202 once the mention is kept for verification, 400 with the reason when it is refused, 413 for a body too
 * large, 415 for another media type, and 429 with `Retry-After` when the queue is full. Every answer is plain text.
 */
final readonly class ReceiveController
{
    public const string ROUTE = 'phil_webmention_receive';

    public const int MAX_BODY = 8192;

    public function __construct(
        private Receiver $receiver,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if ('application/x-www-form-urlencoded' !== SafeResponse::mediaTypeOf($request->headers->get('Content-Type'))) {
            return $this->text('The body must be application/x-www-form-urlencoded.', Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        }

        try {
            $body = RequestBody::read($request, self::MAX_BODY);
        } catch (RequestBodyTooLarge) {
            return $this->text('The body is too large.', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        parse_str($body, $parameters);

        try {
            $this->receiver->receive($this->parameter($parameters, 'source'), $this->parameter($parameters, 'target'));
        } catch (MentionRefused $mentionRefused) {
            $response = $this->text($mentionRefused->getMessage(), $mentionRefused->tooMany ? Response::HTTP_TOO_MANY_REQUESTS : Response::HTTP_BAD_REQUEST);

            if ($mentionRefused->tooMany) {
                $response->headers->set('Retry-After', '3600');
            }

            return $response;
        }

        return $this->text('Accepted: the mention will be verified.', Response::HTTP_ACCEPTED);
    }

    /**
     * @param array<array-key, mixed> $parameters
     */
    private function parameter(array $parameters, string $name): ?string
    {
        $value = $parameters[$name] ?? null;

        return \is_string($value) ? $value : null;
    }

    private function text(string $message, int $status): Response
    {
        return new Response($message."\n", $status, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
