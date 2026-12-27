<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Contract;

use Phil\ActivitypubBundle\Domain\ValueObject\ServerFailure;

/**
 * The servers that no longer answer.
 */
interface ServerFailureStore
{
    public function find(string $host): ?ServerFailure;

    public function save(string $host, ServerFailure $failure): void;

    public function remove(string $host): void;
}
