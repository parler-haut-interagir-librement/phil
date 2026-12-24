<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Fixture;

use Closure;
use Doctrine\DBAL\Connection;
use Override;

/**
 * Runs what another server commits right before a transaction opens, or around an update, once.
 */
final class RacingConnection extends Connection
{
    public ?Closure $beforeTransaction = null;

    /** Runs right before the next update, once. */
    public ?Closure $beforeUpdate = null;

    /** Runs right after the next update, once. */
    public ?Closure $afterUpdate = null;

    #[Override]
    public function executeStatement(string $sql, array $params = [], array $types = []): int|string
    {
        if (!str_starts_with($sql, 'UPDATE ')) {
            return parent::executeStatement($sql, $params, $types);
        }

        [$before, $after] = [$this->beforeUpdate, $this->afterUpdate];
        $this->beforeUpdate = null;
        $this->afterUpdate = null;
        $before?->__invoke();
        $updated = parent::executeStatement($sql, $params, $types);
        $after?->__invoke();

        return $updated;
    }

    #[Override]
    public function transactional(Closure $func): mixed
    {
        $rival = $this->beforeTransaction;
        $this->beforeTransaction = null;
        $rival?->__invoke();

        return parent::transactional($func);
    }
}
