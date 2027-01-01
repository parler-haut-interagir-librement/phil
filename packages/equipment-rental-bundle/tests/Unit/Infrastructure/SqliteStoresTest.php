<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalAccessories;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalEquipments;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalKits;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentals;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRenterRecords;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalReader;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\Row;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\Writer;
use Phil\EquipmentRentalBundle\Tests\Fixture\RentalWorld;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DbalEquipments::class)]
#[CoversClass(DbalKits::class)]
#[CoversClass(DbalAccessories::class)]
#[CoversClass(DbalRentals::class)]
#[CoversClass(DbalRentalDirectory::class)]
#[CoversClass(DbalRenterRecords::class)]
#[CoversClass(HolderErasure::class)]
#[CoversClass(RentalReader::class)]
#[CoversClass(Row::class)]
#[CoversClass(Writer::class)]
final class SqliteStoresTest extends StoresTestCase
{
    #[Override]
    protected function world(): RentalWorld
    {
        return RentalWorld::sqlite();
    }
}
