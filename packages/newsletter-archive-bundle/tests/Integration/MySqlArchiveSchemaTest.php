<?php

declare(strict_types=1);

namespace Phil\NewsletterArchiveBundle\Tests\Integration;

use Override;
use Phil\NewsletterArchiveBundle\Infrastructure\Dbal\ArchiveSchema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4, at `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(ArchiveSchema::class)]
#[Group('mysql')]
final class MySqlArchiveSchemaTest extends ServerArchiveSchemaTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
