<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

/**
 * Answers as a client that followed redirections to the address given: `MockHttpClient` follows none, and its
 * responses always report the address asked for.
 */
final readonly class RedirectingHttpClient implements HttpClientInterface
{
    public function __construct(
        private HttpClientInterface $inner,
        private string $finalUrl,
    ) {
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        return new RedirectedResponse($this->inner->request($method, $url, $options), $this->finalUrl);
    }

    #[Override]
    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        $inner = $responses instanceof RedirectedResponse ? $responses->inner : $responses;

        return $this->inner->stream($inner, $timeout);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    public function withOptions(array $options): static
    {
        return new self($this->inner->withOptions($options), $this->finalUrl);
    }
}
