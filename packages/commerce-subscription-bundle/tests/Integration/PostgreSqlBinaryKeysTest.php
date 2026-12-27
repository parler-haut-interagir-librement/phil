<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Integration;

use Override;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineDeliveryAddressRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineSeatRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineSubscriptionRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * On PostgreSQL 17, read from `PHIL_TEST_POSTGRESQL_URL`, whose default collations are deterministic.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineDeliveryAddressRepository::class)]
#[CoversClass(DoctrineSeatRepository::class)]
#[CoversClass(DoctrineSubscriptionRepository::class)]
#[Group('postgresql')]
final class PostgreSqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
