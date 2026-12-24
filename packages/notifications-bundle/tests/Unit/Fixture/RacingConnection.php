<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Fixture;

use Closure;
use Doctrine\DBAL\Connection;
use Override;

/**
 * Runs what another server commits right before a transaction opens, once.
 */
final class RacingConnection extends Connection
{
    public ?Closure $beforeTransaction = null;

    #[Override]
    public function transactional(Closure $func): mixed
    {
        $rival = $this->beforeTransaction;
        $this->beforeTransaction = null;
        $rival?->__invoke();

        return parent::transactional($func);
    }
}
