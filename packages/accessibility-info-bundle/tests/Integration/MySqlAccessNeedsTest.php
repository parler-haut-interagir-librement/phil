<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Tests\Integration;

use Override;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoSchemaListener;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoTables;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\DbalAccessNeedsStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The sealed access needs on MySQL 8.4, at `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(AccessibilityInfoSchemaListener::class)]
#[CoversClass(AccessibilityInfoTables::class)]
#[CoversClass(DbalAccessNeedsStore::class)]
#[Group('mysql')]
final class MySqlAccessNeedsTest extends ServerAccessNeedsTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
