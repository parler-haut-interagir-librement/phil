<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Tests\Fixture;

use OutOfBoundsException;
use Phil\CommercePaypalBundle\Infrastructure\Payment\PayPalPaymentGateway;
use Phil\CommercePaypalBundle\Infrastructure\Payment\ReturnPages;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalApi;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\PayPalEnvironment;
use Phil\CommercePaypalBundle\Infrastructure\PayPal\WebhookVerification;
use Phil\SafeHttp\SafeHttpClient;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * A local PayPal, without a network: an access token for every `POST /v1/oauth2/token` no test queued another answer
 * for, the answers a test queues for a method and a path — written by hand as PayPal's API reference shows them —,
 * `404` for any other, and every request it received, with its headers and its body. PayPal's sandbox host is pinned
 * to an address of the documentation range, so phil/safe-http resolves nothing and still applies its guard.
 */
final class FakePayPal
{
    public const string CLIENT_ID = 'AbCdTestClientIdOfThePackage0001';

    public const string CLIENT_SECRET = 'EfGhTestClientSecretOfPackage0001';

    public const string TOKEN = 'A21AATestAccessTokenOfThePackage0001';

    public const string WEBHOOK_ID = '8PT597110X687430LKGECATA';

    public const string ORDER = '5O190127TN364715T';

    public const string CAPTURE = '3C679366HH908993F';

    public const string AUTHORIZATION = '0VF52814937998046';

    public const string REFUND = '1JU08902781691411';

    public const string EVENT = 'WH-58D329510W468432D-8HN650336L201105X';

    public const string PAYMENT = '0193a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

    public const string APPROVE = 'https://www.sandbox.paypal.com/checkoutnow?token='.self::ORDER;

    /** 2026-11-20 12:00:00 UTC, the time of every test. */
    public const int NOW = 1_795_176_000;

    public const array RESOLVE = ['api-m.sandbox.paypal.com' => '93.184.215.20', 'api-m.paypal.com' => '93.184.215.21'];

    /** @var list<array{method: string, url: string, path: string, headers: array<string, string>, body: string}> */
    public array $requests = [];

    public MockClock $clock;

    /** @var array<string, list<MockResponse>> the answers waiting, by method and path, first in first out */
    private array $answers = [];

    public function __construct()
    {
        $this->clock = new MockClock('@'.self::NOW);
    }

    /**
     * @param array<array-key, mixed>|string $body
     */
    public function answer(string $method, string $path, array|string $body, int $status = 200, string $debugId = 'f1a2b3c4d5e6'): void
    {
        $this->answerWith($method, $path, new MockResponse(\is_string($body) ? $body : json_encode($body, \JSON_THROW_ON_ERROR), [
            'http_code' => $status,
            'response_headers' => ['content-type: application/json', 'paypal-debug-id: '.$debugId],
        ]));
    }

    public function answerWith(string $method, string $path, MockResponse $response): void
    {
        $this->answers[$method.' '.$path][] = $response;
    }

    /**
     * An error of PayPal's API, as it writes them.
     */
    public function refuse(string $method, string $path, int $status, string $name, ?string $issue = null): void
    {
        $this->answer($method, $path, ['name' => $name, 'message' => 'The requested action could not be performed.', 'debug_id' => 'e1d2c3b4a5', 'details' => null === $issue ? [] : [['issue' => $issue, 'description' => 'An issue.']]], $status);
    }

    /**
     * PayPal's answer to the verification of a webhook.
     */
    public function verifies(string $status = 'SUCCESS'): void
    {
        $this->answer('POST', '/v1/notifications/verify-webhook-signature', ['verification_status' => $status]);
    }

    public function api(LoggerInterface $logger = new NullLogger(), PayPalEnvironment $environment = PayPalEnvironment::Sandbox): PayPalApi
    {
        return new PayPalApi(new SafeHttpClient(new MockHttpClient($this->respond(...)), PayPalApi::limits(), self::RESOLVE), $environment, self::CLIENT_ID, self::CLIENT_SECRET, $this->clock, $logger);
    }

    public function verification(?PayPalApi $api = null): WebhookVerification
    {
        return new WebhookVerification($api ?? $this->api(), self::WEBHOOK_ID);
    }

    public function gateway(bool $manualCapture = false, ?ReturnPages $pages = null, ?PayPalApi $api = null): PayPalPaymentGateway
    {
        $api ??= $this->api();

        return new PayPalPaymentGateway($api, $this->verification($api), $pages ?? self::pages(), ['paypal'], $manualCapture);
    }

    public static function pages(): ReturnPages
    {
        return new ReturnPages('https://shop.example/orders/{order}/paid', 'https://shop.example/orders/{order}');
    }

    /**
     * The transmission headers of a delivery, as PayPal sends them, names in lowercase.
     *
     * @return array<string, list<string>>
     */
    public static function headers(): array
    {
        return [
            WebhookVerification::AUTH_ALGO => ['SHA256withRSA'],
            WebhookVerification::CERT_URL => ['https://api.sandbox.paypal.com/v1/notifications/certs/CERT-360caa42-fca2a594-1d93a270'],
            WebhookVerification::TRANSMISSION_ID => ['69cd13f0-d67a-11e5-baa3-778b53f4ae55'],
            WebhookVerification::TRANSMISSION_SIG => ['lmI95Jx3Y9nhR5SJWlHVIWpg4AgFk7n9bCHSRxbrd8A9zrhdu2rMyFrmz+Zjh3s3boXB07VXCXUZy/UFzUlnGJn0wDugt7FlSvdKeIJenLRemUxYCPVoEZzg9VFNqOa48gMkvF+XTpxBeUx/kWy6B5cp7GkT2+pOowfRK7OaynuxUoKW3JcMWw272VKjLTtTAShncla7tGF+55rxyt2KNZIIqxNMJ48RDZheGU5w1npu9dZHnPgTXB9iomeVRoD8O/jhRpnKsGrDschyNdkeh81BJJMH4Ctc6lnCCquoP/GzCzz33MMsNdid7vL/NIWaCsekQpW26FpWPi/tfj8nLA=='],
            WebhookVerification::TRANSMISSION_TIME => ['2026-11-20T12:00:00Z'],
        ];
    }

    /**
     * A webhook event as PayPal posts it, about a resource.
     *
     * @param array<string, mixed> $resource
     */
    public static function event(string $type, array $resource, string $id = self::EVENT): string
    {
        return json_encode([
            'id' => $id,
            'event_version' => '1.0',
            'create_time' => '2026-11-20T12:00:00.000Z',
            'resource_type' => 'checkout-order',
            'resource_version' => '2.0',
            'event_type' => $type,
            'summary' => 'An event.',
            'resource' => $resource,
            'links' => [['href' => 'https://api-m.sandbox.paypal.com/v1/notifications/webhooks-events/'.$id, 'rel' => 'self', 'method' => 'GET']],
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * An order PayPal answers to its creation: waiting for the buyer.
     *
     * @return array<string, mixed>
     */
    public static function createdOrder(string $id = self::ORDER, string $approve = self::APPROVE): array
    {
        return [
            'id' => $id,
            'status' => 'PAYER_ACTION_REQUIRED',
            'payment_source' => ['paypal' => []],
            'links' => [
                ['href' => 'https://api-m.sandbox.paypal.com/v2/checkout/orders/'.$id, 'rel' => 'self', 'method' => 'GET'],
                ['href' => $approve, 'rel' => 'payer-action', 'method' => 'GET'],
            ],
        ];
    }

    /**
     * An order as PayPal reads it once completed, with its captures or its authorizations.
     *
     * @param list<array<string, mixed>> $payments
     *
     * @return array<string, mixed>
     */
    public static function order(string $kind, array $payments): array
    {
        return [
            'id' => self::ORDER,
            'intent' => 'captures' === $kind ? 'CAPTURE' : 'AUTHORIZE',
            'status' => 'COMPLETED',
            'purchase_units' => [['reference_id' => self::PAYMENT, 'payments' => [$kind => $payments]]],
        ];
    }

    /**
     * A capture or an authorization of the order.
     *
     * @return array<string, mixed>
     */
    public static function payment(string $id, string $status, string $value = '12.34', string $currency = 'CAD'): array
    {
        return [
            'id' => $id,
            'status' => $status,
            'amount' => ['currency_code' => $currency, 'value' => $value],
            'custom_id' => self::PAYMENT,
            'supplementary_data' => ['related_ids' => ['order_id' => self::ORDER]],
        ];
    }

    /**
     * A refund of the capture.
     *
     * @return array<string, mixed>
     */
    public static function refund(string $status = 'COMPLETED', string $value = '5.00', ?string $customId = 'phil-order-'.self::ORDER): array
    {
        return array_filter([
            'id' => self::REFUND,
            'status' => $status,
            'amount' => ['currency_code' => 'CAD', 'value' => $value],
            'custom_id' => $customId,
            'links' => [
                ['href' => 'https://api-m.sandbox.paypal.com/v2/payments/refunds/'.self::REFUND, 'rel' => 'self', 'method' => 'GET'],
                ['href' => 'https://api-m.sandbox.paypal.com/v2/payments/captures/'.self::CAPTURE, 'rel' => 'up', 'method' => 'GET'],
            ],
        ], static fn (mixed $value): bool => null !== $value);
    }

    /**
     * @return array{method: string, url: string, path: string, headers: array<string, string>, body: string}
     */
    public function request(int $index): array
    {
        return $this->requests[$index] ?? throw new OutOfBoundsException(\sprintf('No request %d was sent.', $index));
    }

    /**
     * The JSON body of a request, decoded.
     *
     * @return array<array-key, mixed>
     */
    public function body(int $index): array
    {
        $decoded = json_decode($this->request($index)['body'], true, 32, \JSON_THROW_ON_ERROR);
        \assert(\is_array($decoded));

        return $decoded;
    }

    /**
     * The requests but the access tokens', by method and path.
     *
     * @return list<string>
     */
    public function calls(): array
    {
        return array_values(array_filter(
            array_map(static fn (array $request): string => $request['method'].' '.$request['path'], $this->requests),
            static fn (string $call): bool => 'POST /v1/oauth2/token' !== $call,
        ));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function respond(string $method, string $url, array $options): MockResponse
    {
        $path = 1 === preg_match('#^https://[^/]+(/[^?]*)#', $url, $parts) ? $parts[1] : '';
        $headers = [];

        foreach (\is_array($options['headers'] ?? null) ? $options['headers'] : [] as $header) {
            if (\is_string($header) && str_contains($header, ': ')) {
                [$name, $value] = explode(': ', $header, 2);
                $headers[strtolower($name)] = $value;
            }
        }

        $this->requests[] = ['method' => $method, 'url' => $url, 'path' => $path, 'headers' => $headers, 'body' => \is_string($options['body'] ?? null) ? $options['body'] : ''];
        $queued = $this->answers[$method.' '.$path] ?? [];

        if ([] !== $queued) {
            $answer = array_shift($queued);
            $this->answers[$method.' '.$path] = $queued;

            return $answer;
        }

        if ('POST /v1/oauth2/token' === $method.' '.$path) {
            return new MockResponse(json_encode(['scope' => 'https://uri.paypal.com/services/payments/payment', 'access_token' => self::TOKEN, 'token_type' => 'Bearer', 'app_id' => 'APP-80W284485P519543T', 'expires_in' => 32400, 'nonce' => '2026-11-20T12:00:00ZTestNonce'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES), [
                'http_code' => 200,
                'response_headers' => ['content-type: application/json'],
            ]);
        }

        return new MockResponse('{"name":"RESOURCE_NOT_FOUND","details":[{"issue":"INVALID_RESOURCE_ID"}],"debug_id":"0000missing"}', [
            'http_code' => 404,
            'response_headers' => ['content-type: application/json'],
        ]);
    }
}
