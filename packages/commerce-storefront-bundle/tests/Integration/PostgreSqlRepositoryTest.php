<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Integration;

use Override;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCartRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCheckoutRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCustomerOrders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DoctrineCartRepository::class)]
#[CoversClass(DoctrineCheckoutRepository::class)]
#[CoversClass(DoctrineCustomerOrders::class)]
#[Group('postgresql')]
final class PostgreSqlRepositoryTest extends RepositoryTestCase
{
    public function testTheOrdersOfACustomerAreFoundByTheirIndexes(): void
    {
        $this->assertCustomerOrdersUseIndexes('Seq Scan');
    }

    #[Override]
    protected function url(): ?string
    {
        $url = getenv('PHIL_TEST_POSTGRESQL_URL');

        return \is_string($url) && '' !== $url ? $url : null;
    }
}
