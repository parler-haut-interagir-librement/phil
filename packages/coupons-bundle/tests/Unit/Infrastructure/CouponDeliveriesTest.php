<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Infrastructure\Doctrine\CouponTables;
use Phil\CouponsBundle\Infrastructure\Doctrine\DbalCouponDeliveries;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponDeliveries;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DbalCouponDeliveries::class)]
#[CoversClass(InMemoryCouponDeliveries::class)]
final class CouponDeliveriesTest extends TestCase
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $platform = $this->connection->getDatabasePlatform();

        foreach (CouponTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testACodeIsSentOnceRecorded(): void
    {
        $clock = new MockClock(Shop::NOW);
        $deliveries = new DbalCouponDeliveries($this->connection, $clock);

        self::assertFalse($deliveries->wasSent(Code::of('SPRING26')));
        $deliveries->recordSent(Code::of('SPRING26'));

        self::assertTrue($deliveries->wasSent(Code::of('SPRING26')));
        self::assertFalse($deliveries->wasSent(Code::of('SPRING27')));

        $deliveries->recordSent(Code::of('SPRING27'));
        $clock->modify('+1 day');
        $deliveries->recordSent(Code::of('SPRING26'));

        self::assertSame(
            [['code' => 'SPRING26', 'sent_at' => '2026-12-06T10:00:00Z'], ['code' => 'SPRING27', 'sent_at' => '2026-12-05T10:00:00Z']],
            $this->connection->fetchAllAssociative('SELECT * FROM '.CouponTables::DELIVERIES.' ORDER BY code'),
        );
    }

    public function testTwoProcessesRecordTheSameSending(): void
    {
        $this->connection->executeStatement('CREATE TRIGGER rival BEFORE INSERT ON '.CouponTables::DELIVERIES." WHEN NEW.sent_at <> 'rival' BEGIN INSERT INTO ".CouponTables::DELIVERIES." VALUES (NEW.code, 'rival'); END");
        $deliveries = new DbalCouponDeliveries($this->connection, new MockClock(Shop::NOW));

        $deliveries->recordSent(Code::of('SPRING26'));

        self::assertFalse($deliveries->wasSent(Code::of('SPRING27')));
    }

    public function testTheOnesInMemoryAreForgotten(): void
    {
        $deliveries = new InMemoryCouponDeliveries();
        $deliveries->recordSent(Code::of('SPRING26'));

        self::assertTrue($deliveries->wasSent(Code::of('SPRING26')));
        self::assertFalse($deliveries->wasSent(Code::of('SPRING27')));

        $deliveries->reset();
        self::assertFalse($deliveries->wasSent(Code::of('SPRING26')));
    }
}
