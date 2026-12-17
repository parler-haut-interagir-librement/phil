<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal;

use InvalidArgumentException;
use JsonException;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalRequestFailed;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception\PayPalUnreachable;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SafeHttp\SafeResponse;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SensitiveParameter;

/**
 * PayPal's REST API, through phil/safe-http: JSON requests to the host of the configured environment, authenticated by
 * an OAuth 2.0 access token of the client credentials grant, and JSON answers read up to 1 MiB.
 *
 * The token is kept until a minute before it expires, and asked again once when PayPal answers `401` to a request
 * made with it. The client id, the secret and the token are held here only: no exception, log or answer names them.
 * The logs say which request failed, by its method, path, PayPal's status, error name, first issue and debug id —
 * never the body of the request.
 */
final class PayPalApi
{
    /** How long before its end a token is no longer used, so that it does not expire on the way. */
    public const int TOKEN_MARGIN_SECONDS = 60;

    private const int MAX_BYTES = 1_048_576;

    private const string TOKEN_PATH = '/v1/oauth2/token';

    private readonly LoggerInterface $logger;

    private ?string $token = null;

    private int $tokenExpiresAt = 0;

    public function __construct(
        private readonly SafeHttpClient $client,
        private readonly PayPalEnvironment $environment,
        #[SensitiveParameter]
        private readonly string $clientId,
        #[SensitiveParameter]
        private readonly string $clientSecret,
        private readonly ClockInterface $clock,
        ?LoggerInterface $logger = null,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $clientId) || 1 !== preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $clientSecret)) {
            throw new InvalidArgumentException('A PayPal client id and secret are 16 to 128 letters, digits, "_" or "-", as the developer dashboard gives them.');
        }

        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * The limits of a request to PayPal: none of its operations takes a minute.
     */
    public static function limits(): Limits
    {
        return new Limits(timeout: 30.0, maxDuration: 60.0, maxBytes: self::MAX_BYTES, maxRedirects: 0, userAgent: 'PhilCommercePaypal/0.1');
    }

    public function environment(): PayPalEnvironment
    {
        return $this->environment;
    }

    /**
     * @param array<string, mixed>|string $body      the JSON body, or an array to encode as one
     * @param ?string                     $requestId the `PayPal-Request-Id` header: the same request sent again with it is applied once
     *
     * @throws PayPalUnreachable   when PayPal does not answer within the limits
     * @throws PayPalRequestFailed when PayPal refuses the request or does not answer with an object
     */
    public function post(string $path, array|string $body, ?string $requestId = null): PayPalObject
    {
        $headers = ['Content-Type' => 'application/json'];

        if (null !== $requestId) {
            // PayPal keeps a request id of 108 characters at most.
            if (1 !== preg_match('/^[\x21-\x7E]{1,108}$/D', $requestId)) {
                throw new InvalidArgumentException('A PayPal request id is 1 to 108 visible ASCII characters.');
            }

            $headers['PayPal-Request-Id'] = $requestId;
        }

        return $this->authorized('POST', $path, $headers, \is_string($body) ? $body : json_encode($body, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }

    /**
     * @throws PayPalUnreachable   when PayPal does not answer within the limits
     * @throws PayPalRequestFailed when PayPal refuses the request or does not answer with an object
     */
    public function get(string $path): PayPalObject
    {
        return $this->authorized('GET', $path, [], '');
    }

    /**
     * @param array<string, string> $headers
     */
    private function authorized(string $method, string $path, array $headers, string $body): PayPalObject
    {
        if (1 !== preg_match('#^/v[12]/[A-Za-z0-9_/-]+$#D', $path)) {
            throw new InvalidArgumentException('A path of PayPal\'s API starts with "/v1/" or "/v2/", then letters, digits, "_", "-" and "/".');
        }

        $response = $this->send($method, $path, ['Authorization' => 'Bearer '.$this->token()] + $headers, $body);

        if (401 === $response->status) {
            // The token was revoked or expired early: one new token, one more try.
            $this->token = null;
            $response = $this->send($method, $path, ['Authorization' => 'Bearer '.$this->token()] + $headers, $body);
        }

        return $this->read($method, $path, $response);
    }

    private function token(): string
    {
        $now = $this->clock->now()->getTimestamp();

        if (null !== $this->token && $now < $this->tokenExpiresAt) {
            return $this->token;
        }

        $response = $this->send('POST', self::TOKEN_PATH, [
            'Authorization' => 'Basic '.sodium_bin2base64($this->clientId.':'.$this->clientSecret, \SODIUM_BASE64_VARIANT_ORIGINAL),
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], 'grant_type=client_credentials');
        $answer = $this->read('POST', self::TOKEN_PATH, $response);
        $token = $answer->string('access_token');
        $expiresIn = $answer->int('expires_in');

        if (null === $token || 1 !== preg_match('/^[\x21-\x7E]{1,4096}$/D', $token) || null === $expiresIn || $expiresIn <= self::TOKEN_MARGIN_SECONDS) {
            $this->logger->warning('PayPal answered {method} {path} with no usable access token.', ['method' => 'POST', 'path' => self::TOKEN_PATH]);

            throw PayPalRequestFailed::unexpected('POST', self::TOKEN_PATH, 'no usable access token', $response->status);
        }

        $this->token = $token;
        $this->tokenExpiresAt = $now + $expiresIn - self::TOKEN_MARGIN_SECONDS;

        return $token;
    }

    /**
     * @param array<string, string> $headers
     */
    private function send(string $method, string $path, array $headers, string $body): SafeResponse
    {
        try {
            return $this->client->send($method, $this->environment->base().$path, $headers, $body, new ReadRule('application/json', ['application/json']));
        } catch (SafeHttpException $safeHttpException) {
            $this->logger->error('PayPal could not be reached for {method} {path}.', ['method' => $method, 'path' => $path]);

            throw PayPalUnreachable::because($method, $path, $safeHttpException);
        }
    }

    private function read(string $method, string $path, SafeResponse $response): PayPalObject
    {
        $decoded = $this->decoded($response);
        $object = null === $decoded ? null : new PayPalObject($decoded);
        $debugId = $response->header('paypal-debug-id') ?? $object?->string('debug_id');

        if (!$response->isSuccessful()) {
            $object ??= new PayPalObject();
            // The API's errors have a name and details; the token's, an OAuth error code.
            $name = $object->string('name') ?? $object->string('error');
            $issue = ($object->list('details')[0] ?? null)?->string('issue');
            $this->logger->warning('PayPal answered {status} to {method} {path}: {name} {issue}, debug id {debug}.', [
                'status' => $response->status,
                'method' => $method,
                'path' => $path,
                'name' => $name ?? '-',
                'issue' => $issue ?? '-',
                'debug' => $debugId ?? '-',
            ]);

            throw PayPalRequestFailed::refused($method, $path, $response->status, $name, $issue, $debugId);
        }

        if (!$object instanceof PayPalObject) {
            $this->logger->warning('PayPal answered {method} {path} with no object, debug id {debug}.', ['method' => $method, 'path' => $path, 'debug' => $debugId ?? '-']);

            throw PayPalRequestFailed::unexpected($method, $path, 'no object', $response->status, $debugId);
        }

        return $object;
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decoded(SafeResponse $response): ?array
    {
        if (!$response->complete) {
            return null;
        }

        try {
            $decoded = json_decode($response->body, true, 64, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return \is_array($decoded) ? $decoded : null;
    }
}
