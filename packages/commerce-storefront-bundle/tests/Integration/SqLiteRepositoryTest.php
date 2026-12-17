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
#[Group('sqlite')]
final class SqLiteRepositoryTest extends RepositoryTestCase
{
    #[Override]
    protected function url(): string
    {
        $directory = sys_get_temp_dir().'/phil-commerce-storefront-bundle-test';

        if (!is_dir($directory)) {
            mkdir($directory, recursive: true);
        }

        return 'sqlite:///'.$directory.'/repositories.sqlite';
    }
}
