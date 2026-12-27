<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The pages on MySQL or MariaDB, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversNamespace('Phil\TranslationUi')]
#[Group('mysql')]
final class MySqlPagesTest extends ServerTestCase
{
    #[Override]
    protected static function server(): array
    {
        return ['mysql', 'PHIL_TEST_MYSQL_URL'];
    }
}
