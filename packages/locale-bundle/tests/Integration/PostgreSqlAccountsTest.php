<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Integration;

use Override;
use Phil\LocaleBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\LocaleBundle\Infrastructure\Doctrine\DoctrineAccountLocaleRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The table on PostgreSQL 17, which refuses a null character and aborts a transaction in which a statement failed.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineAccountLocaleRepository::class)]
#[Group('postgresql')]
final class PostgreSqlAccountsTest extends ServerAccountsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
