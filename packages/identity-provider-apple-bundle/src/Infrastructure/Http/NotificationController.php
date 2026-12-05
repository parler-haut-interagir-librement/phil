<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Infrastructure\Http;

use Phil\IdentityProviderAppleBundle\Application\Exception\KeysUnavailable;
use Phil\IdentityProviderAppleBundle\Application\Exception\StateNotKept;
use Phil\IdentityProviderAppleBundle\Application\NotificationReader;
use Phil\IdentityProviderAppleBundle\Application\NotificationReceiver;
use Phil\IdentityProviderAppleBundle\Domain\Exception\InvalidNotification;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The endpoint of Apple's server-to-server notifications, `phil_identity_provider_apple_notifications`: Apple posts
 * `{"payload": "<JWT>"}` as JSON, and is answered `200` once the notification was acted on, a `400` with a description
 * when it is refused, or a `503` when Apple's keys could not be read or the notification could not be marked, so that
 * Apple sends it again. A body is read to one byte past `NotificationReader::MAX_LENGTH` and no further. It is not
 * found while the receiver is off.
 */
final readonly class NotificationController
{
    public const string ROUTE = 'phil_identity_provider_apple_notifications';

    public function __construct(
        private ?NotificationReceiver $receiver = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (!$this->receiver instanceof NotificationReceiver) {
            throw new NotFoundHttpException('The receiver of notifications is off.');
        }

        $type = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]));

        if ('application/json' !== $type) {
            return $this->error('The body is not application/json.');
        }

        try {
            $body = RequestBody::read($request, NotificationReader::MAX_LENGTH);
        } catch (RequestBodyTooLarge) {
            return $this->error('The body is too long.');
        }

        try {
            $this->receiver->receive($body);
        } catch (InvalidNotification $invalidNotification) {
            return $this->error($invalidNotification->getMessage());
        } catch (KeysUnavailable|StateNotKept) {
            return new Response('', Response::HTTP_SERVICE_UNAVAILABLE, ['Retry-After' => '60', 'Cache-Control' => 'no-store']);
        }

        return new Response('', Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    private function error(string $description): JsonResponse
    {
        return new JsonResponse(['error' => 'invalid_notification', 'description' => $description], Response::HTTP_BAD_REQUEST, ['Cache-Control' => 'no-store']);
    }
}
