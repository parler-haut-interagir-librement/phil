<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Fixture;

use Override;
use Phil\McpBundle\Application\Contract\CallerResolver;
use Phil\McpBundle\Domain\Caller;

final readonly class FixedCaller implements CallerResolver
{
    public function __construct(
        private ?Caller $caller,
    ) {
    }

    public static function holding(string ...$scopes): self
    {
        return new self(new Caller('api_token:t1', array_values($scopes)));
    }

    #[Override]
    public function current(): ?Caller
    {
        return $this->caller;
    }
}
