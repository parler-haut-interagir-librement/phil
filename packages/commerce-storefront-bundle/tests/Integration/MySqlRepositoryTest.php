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
#[Group('mysql')]
final class MySqlRepositoryTest extends RepositoryTestCase
{
    #[Override]
    protected function url(): ?string
    {
        $url = getenv('PHIL_TEST_MYSQL_URL');

        return \is_string($url) && '' !== $url ? $url : null;
    }
}
