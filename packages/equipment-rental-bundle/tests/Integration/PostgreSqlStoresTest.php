<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Integration;

use Override;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalEquipments;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentals;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(DbalEquipments::class)]
#[CoversClass(DbalRentals::class)]
#[CoversClass(RentalTables::class)]
#[Group('postgresql')]
final class PostgreSqlStoresTest extends ServerStoresTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_POSTGRESQL_URL';
    }

    #[Override]
    protected function shortLockWait(): string
    {
        return "SET lock_timeout = '1s'";
    }
}
