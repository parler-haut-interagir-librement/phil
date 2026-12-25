<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Infrastructure\Move;

use Doctrine\DBAL\DriverManager;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotMoved;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\TenantDatabaseRouter;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\MoveLocks;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\MoveStop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\PersistingStoreInterface;

#[CoversClass(MoveLocks::class)]
#[CoversClass(MoveStop::class)]
final class MoveLocksTest extends TestCase
{
    public function testTheKeyNamesTheMoveAndTheTenant(): void
    {
        $store = $this->createMock(PersistingStoreInterface::class);
        $store->expects(self::once())->method('save')->with(self::callback(static fn (Key $key): bool => 'phil_tenancy_database.move:main:retail' === (string) $key));

        self::assertTrue($this->locks($store)->of(TenantId::fromString('retail'))->acquire());
    }

    public function testALockLeftToTheEndOfTheProcessIsNotReleasedByItsObject(): void
    {
        $store = $this->createMock(PersistingStoreInterface::class);
        $store->method('exists')->willReturn(true);
        $store->expects(self::never())->method('delete');

        $lock = $this->locks($store)->of(TenantId::fromString('retail'));
        $lock->acquire();
        unset($lock);
    }

    public function testAServerWithoutTheseLocksIsRefused(): void
    {
        $this->expectException(TenantNotMoved::class);
        $this->expectExceptionMessageIsOrContains('The tenant "retail" cannot be moved: the server has none of the locks');

        $this->locks(null)->of(TenantId::fromString('retail'));
    }

    public function testAStopKeepsTheFirstSignal(): void
    {
        $stop = new MoveStop();
        self::assertNull($stop->signal());

        $stop->request(2);
        $stop->request(15);

        self::assertSame(2, $stop->signal());
    }

    private function locks(?PersistingStoreInterface $store): MoveLocks
    {
        return new MoveLocks(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), new TenantDatabaseRouter(), $store);
    }
}
