<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Integration;

use Override;
use Phil\CommerceBundle\Infrastructure\Doctrine\OffSessionCharges;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The charges without the buyer on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(OffSessionCharges::class)]
final class PostgreSqlOffSessionChargesTest extends ServerOffSessionChargesTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
