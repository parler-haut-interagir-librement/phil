<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Tests\Fixtures;

use Closure;
use Doctrine\DBAL\Connection;

/**
 * A connection another process gets ahead of: the rival runs once, just before the next transaction.
 */
final class RacingConnection extends Connection
{
    /** @var ?Closure(): void */
    public ?Closure $rival = null;

    public function transactional(Closure $func): mixed
    {
        $rival = $this->rival;
        $this->rival = null;
        $rival?->__invoke();

        return parent::transactional($func);
    }
}
