<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit\Fixture;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Query\SelectQuery;
use Doctrine\DBAL\SQL\Builder\SelectSQLBuilder;
use Override;

/**
 * SQLite, which has no row lock and leaves out `FOR UPDATE`, writing it as a trailing comment instead: a test then sees
 * which reads a store locks.
 */
final class LockShowingPlatform extends SQLitePlatform
{
    #[Override]
    public function createSelectSQLBuilder(): SelectSQLBuilder
    {
        // The builder of every other platform, which writes `FOR UPDATE` last.
        return new readonly class(AbstractPlatform::createSelectSQLBuilder()) implements SelectSQLBuilder {
            public function __construct(private SelectSQLBuilder $builder)
            {
            }

            #[Override]
            public function buildSQL(SelectQuery $query): string
            {
                return preg_replace('/ FOR UPDATE$/D', ' -- FOR UPDATE', $this->builder->buildSQL($query)) ?? '';
            }
        };
    }
}
