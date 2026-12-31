<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Integration;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\TransactionIsolationLevel;
use LogicException;
use Override;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRenterRecords;
use Phil\EquipmentRentalBundle\Tests\Fixture\RentalWorld;
use Phil\EquipmentRentalBundle\Tests\Unit\Infrastructure\StoresTestCase;
use Phil\Stockroom\Place;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * The same stores on a server, named by an environment variable; skipped without it.
 */
abstract class ServerStoresTestCase extends StoresTestCase
{
    /** @var list<string> the servers this run made the tables on */
    private static array $created = [];

    /** @var non-empty-string */
    protected string $url;

    /** @var list<Connection> closed after each test: a transaction left open would block the next one's tables */
    private array $connections = [];

    #[Override]
    protected function setUp(): void
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped($this->variable().' names no server.');
        }

        $this->url = $url;
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->connections as $connection) {
            $connection->close();
        }
    }

    abstract protected function variable(): string;

    /** The statement after which a lock taken by someone else is an error within a second. */
    abstract protected function shortLockWait(): string;

    public function testTheEquipmentIsLockedForTheOtherConnections(): void
    {
        $world = $this->world();
        $other = $this->connections[] = RentalWorld::connect($this->url);
        $other->executeStatement($this->shortLockWait());

        $world->rentals->exclusively(['camera'], function () use ($world, $other): void {
            $this->expectException(DriverException::class);
            $other->transactional(static fn (): array => $other->fetchFirstColumn(\sprintf('SELECT id FROM %s WHERE id = ? FOR UPDATE', $world->tables->equipment), ['camera']));
        });
    }

    public function testRequestsRacingForTheLastPiecesRentThemOnce(): void
    {
        $world = $this->world();

        self::assertSame(['done event', 'refused', 'refused', 'refused', 'refused', 'refused'], $this->race(array_fill(0, 6, 'book-all')));
        self::assertSame(0, $world->availability->free('camera', $world->span('2027-01-05 09:00', '2027-01-05 17:00')));
    }

    public function testTwoBasketsInOppositeOrdersDoNotWaitOnEachOther(): void
    {
        $world = $this->world();
        $world->add('tripod', 4);

        self::assertSame(array_fill(0, 4, 'done event'), $this->race(['book-forward', 'book-backward', 'book-forward', 'book-backward']));
        self::assertSame(0, $world->availability->free('tripod', $world->span('2027-01-05 09:00', '2027-01-05 17:00')));
    }

    public function testAGestureSentTwiceIsMadeOnce(): void
    {
        $world = $this->world();
        $rental = $world->desk->book(Selection::of('camera', 3), $world->span('2027-01-04 09:00', '2027-01-05 09:00'), 'card-1')->id;
        $world->deposits->record($rental, 'envelope 12');

        self::assertSame(['done event', 'refused', 'refused'], $this->race(array_fill(0, 3, 'hand-over'), $rental));
        self::assertSame(1, $world->stockroom->available($world->cameras));

        self::assertSame(['done event', 'refused', 'refused'], $this->race(array_fill(0, 3, 'take-back-one'), $rental));
        self::assertSame(2, $world->stockroom->available($world->cameras));

        $world->counter->takeBack($rental, [new CountedPiece($world->cameras, 2)]);
        self::assertSame(['done', 'done', 'done event'], $this->race(array_fill(0, 3, 'settle'), $rental));
    }

    public function testAnItemOfferedTwiceAtOnceIsOfferedOnce(): void
    {
        $world = $this->world();
        $world->stockroom->addItem('LENS', 'Lens', home: 'shelf', id: 'lens');

        // A new equipment has no row to lock: MySQL may answer with a deadlock, which the pages turn into "try again".
        $answers = $this->race(array_fill(0, 3, 'add-equipment'), 'lens');
        self::assertSame('done', $answers[0]);
        self::assertSame([], array_diff(\array_slice($answers, 1), ['refused', 'retry']));
        self::assertCount(2, $world->directory->equipments(10));
    }

    /**
     * The stock read after the lock is the one of then, not of when the transaction began.
     */
    public function testAPieceLostWhileARequestWaitedIsNotRented(): void
    {
        $world = $this->world();
        $other = new RentalWorld($world->connection, new: false);
        $lost = RentalWorld::again($this->url);
        $free = $other->rentals->exclusively(['camera'], static fn (): int => $other->availability->free('camera', $other->span('2027-01-05 09:00', '2027-01-05 17:00')));
        $lost->stockroom->lose($lost->cameras, Place::container('shelf'), 3);

        self::assertSame(4, $free);
        self::assertSame(1, $other->rentals->exclusively(['camera'], static fn (): int => $other->availability->free('camera', $other->span('2027-01-05 09:00', '2027-01-05 17:00'))));
    }

    /**
     * The worst of the deadlocks: MySQL undoes the savepoint Doctrine then goes back to.
     */
    public function testADeadlockInTheWorkIsToldAsOneAndLeavesTheConnectionUsable(): void
    {
        $world = $this->world();
        $deadlock = new class extends RuntimeException implements RetryableException {};

        $work = static function () use ($world, $deadlock): void {
            $world->connection->beginTransaction();

            throw new LogicException('SAVEPOINT DOCTRINE_2 does not exist', 0, $deadlock);
        };

        self::assertSame($deadlock, $this->failure(static fn (): mixed => $world->rentals->exclusively(['camera'], $work)));
        self::assertFalse($world->connection->isTransactionActive());
        self::assertSame(4, $world->rentals->exclusively(['camera'], static fn (): int => $world->stockroom->available($world->cameras)));
    }

    /**
     * The request marks the rental without the lock. MariaDB, from 11.6.2 on, then refuses the write of the gesture, with
     * its error 1020; the other servers take both.
     */
    public function testAnErasureAskedForDuringAGestureIsNotLost(): void
    {
        $world = $this->world();
        $rental = $world->desk->book(Selection::of('camera'), $world->span('2027-01-05 09:00', '2027-01-05 17:00'), 'card-1')->id;
        $this->connections[] = $other = RentalWorld::connect($this->url);
        $records = new DbalRenterRecords($other, $world->tables, new RentalWorld($other, new: false)->rentals);

        $cancel = static function () use ($world, $records, $rental): void {
            $world->rentals->exclusively(['camera'], static function () use ($world, $records, $rental): void {
                $known = $world->rentals->get($rental);
                self::assertInstanceOf(Rental::class, $known);
                $records->markForgotten('card-1');
                $world->rentals->save($known->cancel($world->clock->now()));
            });
        };

        $failure = $this->failure($cancel);

        if ($failure instanceof Throwable) {
            self::assertInstanceOf(RetryableException::class, $failure);
            self::assertSame(RentalStatus::Confirmed, $world->rentals->get($rental)?->status);
            $cancel();
        }

        self::assertSame(RentalStatus::Cancelled, $world->rentals->get($rental)?->status);
        self::assertSame(1, $records->waiting('card-1'));
    }

    public function testATransactionThatReadsWhatIsCommittedIsJoinedAndUndoneWithIt(): void
    {
        $world = $this->world();
        $world->connection->setTransactionIsolation(TransactionIsolationLevel::READ_COMMITTED);
        $world->connection->beginTransaction();

        $rental = $world->desk->book(Selection::of('camera'), $world->span('2027-01-05 09:00', '2027-01-05 17:00'), 'card-1');
        self::assertInstanceOf(Rental::class, $world->rentals->get($rental->id));
        $world->connection->rollBack();

        self::assertNull($world->rentals->get($rental->id));
    }

    public function testTheTablesOfTheServerAreThoseDefined(): void
    {
        $world = $this->world();
        $manager = $world->connection->createSchemaManager();
        $comparator = $manager->createComparator();

        foreach ($world->tables->definitions($world->connection->getDatabasePlatform()) as $table) {
            $name = $table->getObjectName()->toString();
            self::assertTrue($comparator->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }
    }

    #[Override]
    protected function world(): RentalWorld
    {
        $world = new RentalWorld($this->connections[] = RentalWorld::connect($this->url), create: !\in_array($this->url, self::$created, true));
        self::$created[] = $this->url;

        return $world;
    }

    /**
     * @param Closure(): mixed $work
     */
    private function failure(Closure $work): ?Throwable
    {
        try {
            $work();
        } catch (Throwable $throwable) {
            return $throwable;
        }

        return null;
    }

    /**
     * Sends gestures at the same moment, each from its own process, once they are all connected.
     *
     * @param non-empty-list<string> $gestures
     *
     * @return list<string> what each answered, sorted
     */
    private function race(array $gestures, string $rental = '-'): array
    {
        $start = new InputStream();
        $processes = array_map(fn (string $gesture): Process => new Process([\PHP_BINARY, __DIR__.'/race.php', $this->url, $gesture, $rental], input: $start, timeout: 300), $gestures);
        array_walk($processes, static fn (Process $process) => $process->start());

        foreach ($processes as $process) {
            $process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready'));
        }

        $start->close();

        // A process receives its input only while it is polled: waiting for one, then for the other, would run them in turn.
        do {
            usleep(100);
            $running = array_filter($processes, static fn (Process $process): bool => $process->isRunning());
        } while ([] !== $running);

        $answers = array_map(static fn (Process $process): string => trim(str_replace('ready ', '', $process->getOutput()).$process->getErrorOutput()), $processes);

        sort($answers);

        return $answers;
    }
}
