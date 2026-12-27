<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineBookingLinkRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineGuestAppointmentRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineSessionPackageRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineBookingLinkRepository::class)]
#[CoversClass(DoctrineGuestAppointmentRepository::class)]
#[CoversClass(DoctrineSessionPackageRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_booking_appointment' => ['email', 'type'],
            'phil_booking_link' => ['type'],
            'phil_booking_package' => ['holder', 'reference'],
            'phil_booking_proposal' => ['type'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    public function testTheSecondOfTwoReferencesThatDifferByAFinalSpaceIsRefusedAndNeverTakesThePackageOfTheFirst(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $entityManager->persist(SessionPackage::sold('ann', 3, Money::of(5000, Currency::of('CAD')), $this->at('2026-12-01'), reference: 'pi_a'));
        $entityManager->flush();
        self::assertNull(new DoctrineSessionPackageRepository($entityManager)->byReference('pi_a '));

        $entityManager->persist(SessionPackage::sold('ann', 3, Money::of(5000, Currency::of('CAD')), $this->at('2026-12-01'), reference: 'pi_a '));
        $this->expectException(UniqueConstraintViolationException::class);
        $entityManager->flush();
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
