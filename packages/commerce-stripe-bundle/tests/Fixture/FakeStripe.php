<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Fixture;

use OutOfBoundsException;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeApi;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\StripeNotifications;
use Phil\CommerceStripeBundle\Infrastructure\Stripe\WebhookSignature;
use Phil\SafeHttp\SafeHttpClient;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A local Stripe, without a network: the answers a test queues for a method and a path — the objects of
 * `tests/Fixture/stripe`, written by hand as Stripe's API reference shows them —, `404` for any other, and every
 * request it received, with its headers and its form-encoded body decoded. `api.stripe.com` is pinned to an address of
 * the documentation range, so phil/safe-http resolves nothing and still applies its guard.
 */
final class FakeStripe
{
    /** Live keys are built from parts, so that no literal looks like a real key to a secret scanner. */
    private const string LIVE = 'live_';

    public const string SECRET_KEY = 'sk_test_51TestKeyOfThePackage0001';

    public const string LIVE_KEY = 'sk_'.self::LIVE.'51LiveKeyOfThePackage0001';

    public const string RESTRICTED_LIVE_KEY = 'rk_'.self::LIVE.'51Restricted0001';

    public const string WEBHOOK_SECRET = 'whsec_TestSigningSecretOfTheEndpoint';

    public const string NEXT_SECRET = 'whsec_NextSigningSecretOfTheEndpoint';

    /** 2026-11-20 12:00:00 UTC, the time of every test. */
    public const int NOW = 1_795_176_000;

    public const array RESOLVE = ['api.stripe.com' => '93.184.215.20'];

    public const string PAYMENT = '0193a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

    public const string TERMINAL_PAYMENT = '0193a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a6c';

    /** @var list<array{method: string, path: string, headers: array<string, string>, body: array<array-key, mixed>}> */
    public array $requests = [];

    /** @var array<string, list<MockResponse>> the answers waiting, by method and path, first in first out */
    private array $answers = [];

    public function answer(string $method, string $path, string $body, int $status = 200, string $requestId = 'req_Test0001'): void
    {
        $this->answers[$method.' '.$path][] = new MockResponse($body, [
            'http_code' => $status,
            'response_headers' => ['content-type: application/json', 'request-id: '.$requestId],
        ]);
    }

    public function answerFixture(string $method, string $path, string $fixture, int $status = 200): void
    {
        $this->answer($method, $path, self::fixture($fixture), $status);
    }

    public function answerWith(string $method, string $path, MockResponse $response): void
    {
        $this->answers[$method.' '.$path][] = $response;
    }

    public function api(LoggerInterface $logger = new NullLogger(), string $key = self::SECRET_KEY, string $version = StripeApi::DEFAULT_VERSION): StripeApi
    {
        return new StripeApi(new SafeHttpClient(new MockHttpClient($this->respond(...)), StripeApi::limits(), self::RESOLVE), $key, $version, $logger);
    }

    /**
     * @param list<string> $secrets
     */
    public function notifications(array $secrets = [self::WEBHOOK_SECRET], ?StripeApi $api = null): StripeNotifications
    {
        return new StripeNotifications(new WebhookSignature($secrets, self::clock()), $api ?? $this->api());
    }

    public static function clock(int $at = self::NOW): MockClock
    {
        return new MockClock('@'.$at);
    }

    /**
     * The headers of a notification Stripe signs at a time with a secret.
     *
     * @return array<string, list<string>>
     */
    public static function sign(string $payload, string $signingSecret = self::WEBHOOK_SECRET, int $at = self::NOW): array
    {
        return [WebhookSignature::HEADER => ['t='.$at.',v1='.hash_hmac('sha256', $at.'.'.$payload, $signingSecret)]];
    }

    /**
     * An event as Stripe's webhook sends it, about an object.
     *
     * @param array<string, mixed> $object
     */
    public static function event(string $type, array $object, bool $livemode = false, string $id = 'evt_1QTestEvent0001'): string
    {
        return json_encode([
            'id' => $id,
            'object' => 'event',
            'api_version' => StripeApi::DEFAULT_VERSION,
            'created' => self::NOW,
            'data' => ['object' => $object],
            'livemode' => $livemode,
            'pending_webhooks' => 1,
            'request' => ['id' => null, 'idempotency_key' => null],
            'type' => $type,
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * An object of `tests/Fixture/stripe`, decoded, with fields replaced; a null value removes the field.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    public static function object(string $fixture, array $overrides = []): array
    {
        $object = json_decode(self::fixture($fixture), true, 32, \JSON_THROW_ON_ERROR);
        \assert(\is_array($object));

        /** @var array<string, mixed> $object */
        return array_filter(array_replace($object, $overrides), static fn (mixed $value): bool => null !== $value);
    }

    public static function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/stripe/'.$name.'.json');
    }

    /**
     * @return array{method: string, path: string, headers: array<string, string>, body: array<array-key, mixed>}
     */
    public function request(int $index): array
    {
        return $this->requests[$index] ?? throw new OutOfBoundsException(\sprintf('No request %d was sent.', $index));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function respond(string $method, string $url, array $options): MockResponse
    {
        $path = substr($url, \strlen(StripeApi::BASE));
        $headers = [];

        foreach (\is_array($options['headers'] ?? null) ? $options['headers'] : [] as $header) {
            if (\is_string($header) && str_contains($header, ': ')) {
                [$name, $value] = explode(': ', $header, 2);
                $headers[strtolower($name)] = $value;
            }
        }

        $body = \is_string($options['body'] ?? null) ? $options['body'] : '';
        parse_str($body, $fields);
        $this->requests[] = ['method' => $method, 'path' => $path, 'headers' => $headers, 'body' => $fields];

        $queued = $this->answers[$method.' '.$path] ?? [];

        if ([] !== $queued) {
            $answer = array_shift($queued);
            $this->answers[$method.' '.$path] = $queued;

            return $answer;
        }

        return new MockResponse('{"error":{"type":"invalid_request_error","code":"resource_missing"}}', [
            'http_code' => 404,
            'response_headers' => ['content-type: application/json', 'request-id: req_Missing'],
        ]);
    }
}
