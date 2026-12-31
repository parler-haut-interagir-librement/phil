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
#[Group('mariadb')]
final class MariaDbStoresTest extends ServerStoresTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MARIADB_URL';
    }

    #[Override]
    protected function shortLockWait(): string
    {
        return 'SET SESSION innodb_lock_wait_timeout = 1';
    }

    /** The default isolation level of InnoDB is "repeatable read". */
    #[Override]
    protected function readsAnOldView(): bool
    {
        return true;
    }
}
