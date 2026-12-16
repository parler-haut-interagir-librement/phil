<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * A response that reports the address given as the one it was served from.
 */
final readonly class RedirectedResponse implements ResponseInterface
{
    public function __construct(
        public ResponseInterface $inner,
        private string $finalUrl,
    ) {
    }

    #[Override]
    public function getStatusCode(): int
    {
        return $this->inner->getStatusCode();
    }

    #[Override]
    public function getHeaders(bool $throw = true): array
    {
        return $this->inner->getHeaders($throw);
    }

    #[Override]
    public function getContent(bool $throw = true): string
    {
        return $this->inner->getContent($throw);
    }

    /**
     * @return array<array-key, mixed>
     */
    #[Override]
    public function toArray(bool $throw = true): array
    {
        return $this->inner->toArray($throw);
    }

    #[Override]
    public function cancel(): void
    {
        $this->inner->cancel();
    }

    #[Override]
    public function getInfo(?string $type = null): mixed
    {
        if ('url' === $type) {
            return $this->finalUrl;
        }

        return $this->inner->getInfo($type);
    }
}
