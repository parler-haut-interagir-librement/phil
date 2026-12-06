<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Fixture;

use RuntimeException;

/**
 * Work that fails, as an evaluation does when its store is down.
 */
final readonly class FailingWork
{
    public function __construct(
        private string $message = 'Failed',
    ) {
    }

    public function __invoke(): int
    {
        throw new RuntimeException($this->message);
    }
}
