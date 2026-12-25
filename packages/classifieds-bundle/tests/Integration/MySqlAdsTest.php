<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The ads on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversNamespace('Phil\ClassifiedsBundle')]
#[Group('mysql')]
final class MySqlAdsTest extends ServerTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
