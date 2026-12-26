<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Fixture;

use Override;
use Phil\ApiKeysBundle\Application\Contract\CurrentMember;

final readonly class FixedMember implements CurrentMember
{
    public function __construct(private ?string $identifier)
    {
    }

    #[Override]
    public function identifier(): ?string
    {
        return $this->identifier;
    }
}
