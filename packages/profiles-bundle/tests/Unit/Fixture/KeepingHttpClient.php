<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;

/**
 * Keeps the response its client returned last, to ask it afterwards whether it was cancelled.
 */
final class KeepingHttpClient implements HttpClientInterface
{
    public ?ResponseInterface $last = null;

    public function __construct(private readonly HttpClientInterface $inner)
    {
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        return $this->last = $this->inner->request($method, $url, $options);
    }

    #[Override]
    public function stream(ResponseInterface|iterable $responses, ?float $timeout = null): ResponseStreamInterface
    {
        return $this->inner->stream($responses, $timeout);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    public function withOptions(array $options): static
    {
        return new self($this->inner->withOptions($options));
    }

    public function wasCancelled(): bool
    {
        return true === $this->last?->getInfo('canceled');
    }
}
