<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\DeadlockException;
use Exception;
use Override;
use Phil\EditorialCalendarBundle\Infrastructure\Doctrine\LockedCalendar;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * What is run again when a lock is lost, and what never is; the races on real servers are those of the integration tests.
 */
#[CoversClass(LockedCalendar::class)]
final class LockedCalendarTest extends TestCase
{
    private World $world;

    private LockedCalendar $locked;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->locked = new LockedCalendar($this->world->entityManager);
    }

    public function testTheRowsAreReadAgainUntilTheirLockIsHeld(): void
    {
        [$reads, $changes] = [0, 0];

        $result = $this->locked->run(static function () use (&$reads): array {
            return ++$reads < 5 ? throw self::lockLost() : ['row'];
        }, static function (array $rows) use (&$changes): array {
            ++$changes;

            return $rows;
        });

        self::assertSame([['row'], 5, 1], [$result, $reads, $changes]);
        self::assertFalse($this->world->entityManager->getConnection()->isTransactionActive());
    }

    public function testALockStillLostAtTheFifthAttemptIsGivenToTheCaller(): void
    {
        $item = $this->world->item();
        $lost = self::lockLost();

        self::assertSame([$lost, 5, 0], $this->failure(read: $lost));
        self::assertFalse($this->world->entityManager->contains($item));
    }

    /**
     * A publisher may have sent something before its own deadlock.
     */
    public function testAChangeThatBeganIsNeverRunAgain(): void
    {
        $deadlock = self::lockLost();

        self::assertSame([$deadlock, 1, 1], $this->failure(change: $deadlock));
    }

    public function testAnotherFailureOfTheReadingIsNotRunAgain(): void
    {
        $failed = new RuntimeException('Failed.');

        self::assertSame([$failed, 1, 0], $this->failure(read: $failed));
    }

    /**
     * The snapshot is that of the open transaction: reading again would be refused again.
     */
    public function testInsideAnOpenTransactionOnlyItsOwnerBeginsAgain(): void
    {
        $lost = self::lockLost();
        $this->world->entityManager->getConnection()->beginTransaction();

        self::assertSame([$lost, 1, 0], $this->failure(read: $lost));
    }

    /**
     * @return array{?Throwable, int, int} what reached the caller, how many times the rows were read, and changed
     */
    private function failure(?Throwable $read = null, ?Throwable $change = null): array
    {
        [$caught, $reads, $changes] = [null, 0, 0];

        try {
            $this->locked->run(static function () use ($read, &$reads): array {
                ++$reads;

                return $read instanceof Throwable ? throw $read : [];
            }, static function () use ($change, &$changes): void {
                ++$changes;

                if ($change instanceof Throwable) {
                    throw $change;
                }
            });
        } catch (Throwable $throwable) {
            $caught = $throwable;
        }

        return [$caught, $reads, $changes];
    }

    private static function lockLost(): DeadlockException
    {
        return new DeadlockException(new class('Record has changed since last read', 1_020) extends Exception implements DriverException {
            #[Override]
            public function getSQLState(): string
            {
                return 'HY000';
            }
        }, null);
    }
}
