<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Support;

use Override;
use Phil\WebauthnStepUp\Contract\StoreScope;

/**
 * The scope the test gives.
 */
final readonly class FixedScope implements StoreScope
{
    public function __construct(
        private string $scope,
    ) {
    }

    #[Override]
    public function current(): string
    {
        return $this->scope;
    }
}
