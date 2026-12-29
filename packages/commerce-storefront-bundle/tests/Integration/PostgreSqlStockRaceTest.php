<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Integration;

use Override;
use Phil\CommerceLogisticsBundle\Application\OrderReservations;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineUnitOfWork;
use Phil\CommerceStorefrontBundle\Infrastructure\Logistics\LogisticsOrderStock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(CheckoutFlow::class)]
#[CoversClass(DoctrineUnitOfWork::class)]
#[CoversClass(LogisticsOrderStock::class)]
#[UsesClass(OrderReservations::class)]
#[Group('postgresql')]
final class PostgreSqlStockRaceTest extends StockRaceTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }
}
