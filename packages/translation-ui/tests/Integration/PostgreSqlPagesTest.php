<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Integration;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\Group;

/**
 * The pages on PostgreSQL, read from `PHIL_TEST_POSTGRESQL_URL`.
 */
#[CoversNamespace('Phil\TranslationUi')]
#[Group('postgresql')]
final class PostgreSqlPagesTest extends ServerTestCase
{
    #[Override]
    protected static function server(): array
    {
        return ['postgresql', 'PHIL_TEST_POSTGRESQL_URL'];
    }
}
