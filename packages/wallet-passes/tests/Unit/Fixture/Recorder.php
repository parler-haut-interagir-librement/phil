<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Tests\Unit\Fixture;

use Phil\SafeHttp\SafeHttpClient;
use RuntimeException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Answers the requests in order, without a network, and remembers them. A null answer is a connection that fails.
 */
final class Recorder
{
    /** @var list<array{method: string, url: string, headers: string, body: string}> */
    public array $requests = [];

    /**
     * @param list<array{int, string}|null> $answers status and body
     */
    public function __construct(
        private array $answers,
    ) {
    }

    public function client(): SafeHttpClient
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = $options['body'] ?? '';
            $headers = array_filter(\is_array($options['headers'] ?? null) ? $options['headers'] : [], is_string(...));
            $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => implode("\n", $headers), 'body' => \is_string($body) ? $body : ''];

            if ([] === $this->answers) {
                throw new RuntimeException('A request nobody expected.');
            }

            $answer = array_shift($this->answers);

            return null === $answer ? throw new TransportException('Connection lost.') : new MockResponse($answer[1], ['http_code' => $answer[0], 'response_headers' => ['Content-Type: application/json']]);
        });

        // Public addresses, so that nothing is resolved.
        return new SafeHttpClient($http, resolve: ['api.push.apple.com' => '17.188.0.1', 'oauth2.googleapis.com' => '142.250.0.1', 'walletobjects.googleapis.com' => '142.250.0.2']);
    }
}
