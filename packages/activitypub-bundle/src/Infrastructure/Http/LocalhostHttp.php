<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Http;

use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The requests to `localhost`, which phil/safe-http refuses, so that two sites of a developer's machine federate. The
 * bundle registers it only when `kernel.debug` is on: in production an address of localhost reaches nothing.
 */
final readonly class LocalhostHttp
{
    public function __construct(
        private HttpClientInterface $client,
        private float $timeout,
        private int $maxBytes,
    ) {
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, body: string, type: ?string}
     *
     * @throws RemoteUnreachable when nothing answers, or with too much, or the address is not of localhost
     */
    public function request(string $method, Address $address, array $headers, string $body = ''): array
    {
        if (!$address->isLocalhost()) {
            throw RemoteUnreachable::at($address->value);
        }

        try {
            $response = $this->client->request($method, $address->value, [
                'headers' => $headers,
                'body' => $body,
                'max_redirects' => 0,
                'timeout' => $this->timeout,
                'max_duration' => 2 * $this->timeout,
            ]);
            // Asked before the body, or the client throws on an answer other than 2xx.
            $status = $response->getStatusCode();
            $read = '';

            foreach ($this->client->stream($response) as $chunk) {
                $read .= $chunk->getContent();

                if (\strlen($read) > $this->maxBytes) {
                    throw RemoteUnreachable::at($address->value);
                }
            }

            return ['status' => $status, 'body' => $read, 'type' => $response->getHeaders(false)['content-type'][0] ?? null];
        } catch (ExceptionInterface $exception) {
            throw RemoteUnreachable::at($address->value, $exception);
        }
    }
}
