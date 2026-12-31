<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use DateTimeImmutable;
use JsonException;
use Phil\SafeHttp\Exception\RequestBodyTooLarge;
use Phil\SafeHttp\RequestBody;
use Phil\WalletPasses\Exception\PassRefused;
use Phil\WalletPasses\Exception\WalletPassException;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The web service Apple Wallet calls to keep a pass up to date: one method per operation, which the routes of the
 * application call. The application limits the rate of the requests.
 *
 * An unknown pass and a wrong token get the same answer. The list of changed passes is protected by the identifier of
 * the device alone, as Apple designed it: it gives serial numbers, nothing else.
 */
final readonly class UpdateService
{
    private const int MAX_REGISTRATION_BYTES = 4096;

    private const int MAX_LOG_BYTES = 65_536;

    private const int MAX_LOG_MESSAGES = 20;

    private const int MAX_LOG_CHARACTERS = 500;

    public function __construct(
        private PassRegistry $registry,
        private CurrentPasses $passes,
        private AuthenticationTokens $tokens,
        private PassPackager $packager,
        private ClockInterface $clock,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * `POST /v1/devices/{device}/registrations/{passType}/{serial}`.
     */
    public function register(Request $request, string $device, string $passType, string $serial): Response
    {
        if (!$this->isAuthorized($request, $passType, $serial)) {
            return $this->unauthorized();
        }

        $body = $this->body($request, self::MAX_REGISTRATION_BYTES);

        if ($body instanceof Response) {
            return $body;
        }

        $pushToken = $body['pushToken'] ?? null;

        if (!$this->isDevice($device) || !\is_string($pushToken) || !PushSender::isPushToken($pushToken)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        return new Response('', $this->registry->register($device, $pushToken, $passType, $serial) ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /**
     * `DELETE /v1/devices/{device}/registrations/{passType}/{serial}`.
     */
    public function unregister(Request $request, string $device, string $passType, string $serial): Response
    {
        if (!$this->isAuthorized($request, $passType, $serial)) {
            return $this->unauthorized();
        }

        if (!$this->isDevice($device)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $this->registry->unregister($device, $passType, $serial);

        return new Response('', Response::HTTP_OK);
    }

    /**
     * `GET /v1/devices/{device}/registrations/{passType}?passesUpdatedSince={tag}`.
     */
    public function changed(Request $request, string $device, string $passType): Response
    {
        $tag = $request->query->all()['passesUpdatedSince'] ?? null;

        if (!$this->isDevice($device) || null !== $tag && (!\is_string($tag) || \strlen($tag) > 255)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $changed = $passType === $this->packager->passTypeIdentifier() ? $this->registry->changedSince($device, $passType, $tag) : null;

        return $changed instanceof ChangedPasses
            ? new JsonResponse(['serialNumbers' => $changed->serials, 'lastUpdated' => $changed->tag])
            : new Response('', Response::HTTP_NO_CONTENT);
    }

    /**
     * `GET /v1/passes/{passType}/{serial}`.
     *
     * @throws WalletPassException when the pass cannot be made
     */
    public function pass(Request $request, string $passType, string $serial): Response
    {
        if (!$this->isAuthorized($request, $passType, $serial)) {
            return $this->unauthorized();
        }

        // Read before the pass: a change made meanwhile falls in this second or after it.
        $second = $this->clock->now()->getTimestamp();
        $current = $this->passes->current($passType, $serial);

        if (!$current instanceof CurrentPass) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        if ($serial !== $current->pass->serialNumber) {
            throw PassRefused::because('The application gave another pass than the one asked for.');
        }

        $response = new Response();
        // HTTP dates count in seconds. A pass changed within this one may change again before it ends: it is always given,
        // and dated a second earlier, so that it is given again next time.
        $changed = $current->changedAt->getTimestamp();
        $response->setLastModified(DateTimeImmutable::createFromTimestamp(min($changed, $second - 1)));

        if ($changed < $second && $response->isNotModified($request)) {
            return $response;
        }

        $response->headers->set('Content-Type', PassPackager::MEDIA_TYPE);

        return $response->setContent($this->packager->package($current->pass));
    }

    /**
     * `POST /v1/log`: what Wallet found wrong. Anyone may send it, so it is kept short, and goes to the debug level.
     */
    public function log(Request $request): Response
    {
        $body = $this->body($request, self::MAX_LOG_BYTES);

        if ($body instanceof Response) {
            return $body;
        }

        $messages = $body['logs'] ?? null;

        if (!\is_array($messages)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        foreach (\array_slice(array_filter($messages, is_string(...)), 0, self::MAX_LOG_MESSAGES) as $message) {
            $line = preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', mb_substr($message, 0, self::MAX_LOG_CHARACTERS, 'UTF-8'));
            $this->logger->debug('Apple Wallet reports: {report}', ['report' => (string) $line]);
        }

        return new Response('', Response::HTTP_OK);
    }

    private function isAuthorized(Request $request, string $passType, string $serial): bool
    {
        $key = $passType === $this->packager->passTypeIdentifier() ? $this->registry->tokenKey($passType, $serial) : null;

        return null !== $key
            && 1 === preg_match('/^ApplePass ([A-Za-z0-9_-]{16,256})$/D', (string) $request->headers->get('Authorization'), $match)
            && $this->tokens->matches($match[1], $passType, $serial, $key);
    }

    private function unauthorized(): Response
    {
        return new Response('', Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'ApplePass']);
    }

    private function isDevice(string $device): bool
    {
        return 1 === preg_match('/^[A-Za-z0-9_.-]{1,255}$/D', $device);
    }

    /**
     * The JSON object of the request, or the answer that refuses it.
     *
     * @return array<array-key, mixed>|Response
     */
    private function body(Request $request, int $maxBytes): array|Response
    {
        try {
            $body = json_decode(RequestBody::read($request, $maxBytes), true, 8, \JSON_THROW_ON_ERROR);
        } catch (RequestBodyTooLarge) {
            return new Response('', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        } catch (JsonException) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        return \is_array($body) ? $body : new Response('', Response::HTTP_BAD_REQUEST);
    }
}
