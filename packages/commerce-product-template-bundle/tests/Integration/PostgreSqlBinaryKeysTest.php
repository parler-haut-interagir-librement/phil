<?php

declare(strict_types=1);

namespace Phil\CommerceProductTemplateBundle\Tests\Integration;

use Override;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\DesignJsonDefaultListener;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\DoctrineProductGroupRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * On PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`, whose default collations are deterministic.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DesignJsonDefaultListener::class)]
#[CoversClass(DoctrineProductGroupRepository::class)]
#[Group('postgresql')]
final class PostgreSqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
