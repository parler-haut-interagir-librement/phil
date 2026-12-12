<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe;

use InvalidArgumentException;
use JsonException;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeRequestFailed;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception\StripeUnreachable;
use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SafeHttp\SafeResponse;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SensitiveParameter;

/**
 * Stripe's REST API, through phil/safe-http: form-encoded requests to `https://api.stripe.com`, authenticated by the
 * secret key, at the API version the configuration pins, and JSON answers read up to 1 MiB.
 *
 * The secret key is held here only: no exception, log or answer names it. The logs say which request failed, by its
 * method, path, Stripe's status, error type and code and its request id — never a parameter of the request.
 */
final readonly class StripeApi
{
    public const string BASE = 'https://api.stripe.com';

    /** The API version the requests and the webhook endpoints are written for, unless the configuration pins another. */
    public const string DEFAULT_VERSION = '2025-03-31.basil';

    private const int MAX_BYTES = 1_048_576;

    private bool $livemode;

    private LoggerInterface $logger;

    public function __construct(
        private SafeHttpClient $client,
        #[SensitiveParameter]
        private string $secretKey,
        private string $apiVersion = self::DEFAULT_VERSION,
        ?LoggerInterface $logger = null,
    ) {
        if (1 !== preg_match('/^(?:sk|rk)_(test|live)_[A-Za-z0-9]{8,240}$/D', $secretKey, $parts)) {
            throw new InvalidArgumentException('A Stripe secret key starts with "sk_test_", "sk_live_", "rk_test_" or "rk_live_", then letters and digits.');
        }

        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}(?:\.[a-z]{1,32})?$/D', $apiVersion)) {
            throw new InvalidArgumentException('A Stripe API version is a date, such as "2025-03-31", with an optional release name, such as ".basil".');
        }

        $this->livemode = 'live' === $parts[1];
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * The limits of a request to Stripe: its operations on readers may take a few seconds, none takes a minute.
     */
    public static function limits(): Limits
    {
        return new Limits(timeout: 30.0, maxDuration: 60.0, maxBytes: self::MAX_BYTES, maxRedirects: 0, userAgent: 'PhilCommerceStripe/0.1');
    }

    /**
     * Whether the key is a live key: a notification of the other mode is refused.
     */
    public function livemode(): bool
    {
        return $this->livemode;
    }

    public function apiVersion(): string
    {
        return $this->apiVersion;
    }

    /**
     * @param array<string, mixed> $parameters  form-encoded as Stripe reads them: `metadata[order]`, `line_items[0][quantity]`
     * @param ?string              $idempotency the `Idempotency-Key` header: the same request sent again with it is applied once
     *
     * @throws StripeUnreachable   when Stripe does not answer within the limits
     * @throws StripeRequestFailed when Stripe refuses the request or does not answer with an object
     */
    public function post(string $path, array $parameters, ?string $idempotency = null): StripeObject
    {
        $headers = ['Content-Type' => 'application/x-www-form-urlencoded'];

        if (null !== $idempotency) {
            if (1 !== preg_match('/^[\x21-\x7E]{1,255}$/D', $idempotency)) {
                throw new InvalidArgumentException('An idempotency key is 1 to 255 visible ASCII characters.');
            }

            $headers['Idempotency-Key'] = $idempotency;
        }

        return $this->request('POST', $path, $headers, http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986));
    }

    /**
     * @param array<string, scalar> $query
     *
     * @throws StripeUnreachable   when Stripe does not answer within the limits
     * @throws StripeRequestFailed when Stripe refuses the request or does not answer with an object
     */
    public function get(string $path, array $query = []): StripeObject
    {
        return $this->request('GET', [] === $query ? $path : $path.'?'.http_build_query($query, '', '&', \PHP_QUERY_RFC3986), [], '');
    }

    /**
     * @param array<string, string> $headers
     */
    private function request(string $method, string $path, array $headers, string $body): StripeObject
    {
        if (1 !== preg_match('#^/v1/[A-Za-z0-9_/]+(?:\?[\x21-\x7E]*)?$#D', $path)) {
            throw new InvalidArgumentException('A path of Stripe\'s API starts with "/v1/".');
        }

        $headers += ['Authorization' => 'Bearer '.$this->secretKey, 'Stripe-Version' => $this->apiVersion];
        $logged = strtok($path, '?');

        try {
            $response = $this->client->send($method, self::BASE.$path, $headers, $body, new ReadRule('application/json', ['application/json']));
        } catch (SafeHttpException $safeHttpException) {
            $this->logger->error('Stripe could not be reached for {method} {path}.', ['method' => $method, 'path' => $logged]);

            throw StripeUnreachable::because($method, $logged, $safeHttpException);
        }

        $requestId = $response->header('request-id');
        $object = $this->decode($response);

        if (!$response->isSuccessful()) {
            $error = $object?->object('error') ?? new StripeObject();
            $this->logger->warning('Stripe answered {status} to {method} {path}: {type} {code}, request {request}.', [
                'status' => $response->status,
                'method' => $method,
                'path' => $logged,
                'type' => $error->string('type') ?? '-',
                'code' => $error->string('code') ?? '-',
                'request' => $requestId ?? '-',
            ]);

            throw StripeRequestFailed::refused($method, $logged, $response->status, $error->string('type'), $error->string('code'), $requestId, $error->id('payment_intent', 'pi_'));
        }

        if (!$object instanceof StripeObject) {
            $this->logger->warning('Stripe answered {method} {path} with no object, request {request}.', ['method' => $method, 'path' => $logged, 'request' => $requestId ?? '-']);

            throw StripeRequestFailed::unexpected($method, $logged, 'no object', $response->status, $requestId);
        }

        return $object;
    }

    private function decode(SafeResponse $response): ?StripeObject
    {
        if (!$response->complete) {
            return null;
        }

        try {
            $decoded = json_decode($response->body, true, 64, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return \is_array($decoded) ? new StripeObject($decoded) : null;
    }
}
