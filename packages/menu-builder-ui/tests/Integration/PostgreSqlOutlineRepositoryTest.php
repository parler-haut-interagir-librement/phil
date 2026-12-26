<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Integration;

use Override;
use Phil\MenuBuilderUi\Domain\Model\StoredOutline;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\DoctrineOutlineRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The outlines on PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversClass(DoctrineOutlineRepository::class)]
#[CoversClass(StoredOutline::class)]
final class PostgreSqlOutlineRepositoryTest extends ServerRepositoryTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
