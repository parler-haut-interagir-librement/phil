<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Tests\Integration;

use Override;
use Phil\CommercePromotionsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommercePromotionsBundle\Infrastructure\Doctrine\DoctrinePromotionRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * On PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`, whose default collations are deterministic.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrinePromotionRepository::class)]
#[Group('postgresql')]
final class PostgreSqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
