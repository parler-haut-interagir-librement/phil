<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Application;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\Exception\InvalidProgramme;
use Phil\ConventionBundle\Domain\Exception\ProgrammeConflict;
use Phil\ConventionBundle\Domain\Exception\UnknownItem;
use Phil\ConventionBundle\Infrastructure\Doctrine\DbalProgrammeStore;
use Phil\ConventionBundle\Infrastructure\Doctrine\ProgrammeTables;
use Phil\ConventionBundle\Tests\Unit\Fixture\UnlockedReadsStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Throwable;

/**
 * Changes made at once by separate processes on one SQLite file, the locks in files beside it.
 */
#[CoversClass(Programme::class)]
#[RequiresPhpExtension('pcntl')]
final class ProgrammeConcurrencyTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/phil-convention-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->directory.'/programme.sqlite']);

        foreach (ProgrammeTables::configure(Schema::editor()->create(), $connection->getDatabasePlatform())->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $connection->close();
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory.'/*');

        foreach (false === $files ? [] : $files as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testWithoutLocksTwoSignUpsAtOnceBothTakeTheLastSeat(): void
    {
        $session = $this->session(maxSeats: 1);

        $outcomes = $this->atOnce(locked: false, work: [
            static fn (Programme $programme): string => self::seat($programme->signUp($session, 'ana')->table),
            static fn (Programme $programme): string => self::seat($programme->signUp($session, 'ben')->table),
        ]);

        self::assertSame(['table 1', 'table 1'], $outcomes);
    }

    public function testWithLocksTheSecondOfTwoSignUpsAtOnceWaits(): void
    {
        $session = $this->session(maxSeats: 1);

        $outcomes = $this->atOnce(locked: true, work: [
            static fn (Programme $programme): string => self::seat($programme->signUp($session, 'ana')->table),
            static fn (Programme $programme): string => self::seat($programme->signUp($session, 'ben')->table),
        ]);

        sort($outcomes);
        self::assertSame(['table 1', 'waiting'], $outcomes);
        self::assertSame(0, $this->programme(locked: false)->seats($session)->free());
        self::assertCount(1, $this->programme(locked: false)->seats($session)->waiting);
    }

    public function testWithLocksAPersonSignedUpForTwoGamesAtOnceGetsOne(): void
    {
        $first = $this->session(maxSeats: 6);
        $second = $this->session(maxSeats: 6);

        $outcomes = $this->atOnce(locked: true, work: [
            static fn (Programme $programme): string => self::seat($programme->signUp($first, 'ana')->table),
            static fn (Programme $programme): string => self::seat($programme->signUp($second, 'ana')->table),
        ]);

        sort($outcomes);
        self::assertSame([ProgrammeConflict::class, 'table 1'], $outcomes);
    }

    public function testWithLocksTwoSessionsScheduledAtOnceForTheLastTableGetOne(): void
    {
        $programme = $this->programme(locked: false);
        $room = $programme->addRoom('Salon', 1)->id;
        $slot = $programme->addSlot('Matin', new DateTimeImmutable('2027-05-01 09:00 UTC'), new DateTimeImmutable('2027-05-01 13:00 UTC'))->id;

        $outcomes = $this->atOnce(locked: true, work: [
            static fn (Programme $programme): string => $programme->schedule('Donjon', $slot, $room)->title,
            static fn (Programme $programme): string => $programme->schedule('Donjon', $slot, $room)->title,
        ]);

        sort($outcomes);
        self::assertSame(['Donjon', ProgrammeConflict::class], $outcomes);
    }

    public function testWithLocksAWithdrawalAndASignUpAtOnceSeatOnePerson(): void
    {
        $programme = $this->programme(locked: false);
        $session = $this->session(maxSeats: 1);
        $leaving = $programme->signUp($session, 'ana')->id;
        $programme->signUp($session, 'ben');

        $outcomes = $this->atOnce(locked: true, work: [
            static fn (Programme $programme): string => $programme->withdraw($leaving)->person ?? 'nobody',
            static fn (Programme $programme): string => self::seat($programme->signUp($session, 'cleo')->table),
        ]);

        $seats = $this->programme(locked: false)->seats($session);
        self::assertSame(['ben'], $seats->tables[0]->players, implode(', ', $outcomes));
        self::assertCount(1, $seats->waiting);
    }

    public function testWithLocksTheSecondOfTwoWithdrawalsAtOnceFindsTheSignUpGone(): void
    {
        $session = $this->session(maxSeats: 1);
        $leaving = $this->programme(locked: false)->signUp($session, 'ana')->id;

        $outcomes = $this->atOnce(locked: true, work: [
            static fn (Programme $programme): string => $programme->withdraw($leaving)->person ?? 'nobody',
            static fn (Programme $programme): string => $programme->withdraw($leaving)->person ?? 'nobody',
        ]);

        sort($outcomes);
        self::assertSame([UnknownItem::class, 'nobody'], $outcomes);
    }

    public function testWithLocksASlotRemovedWhileASessionIsScheduledInItLeavesNoSessionOutsideTheProgramme(): void
    {
        $programme = $this->programme(locked: false);
        $room = $programme->addRoom('Salon', 1)->id;
        $slot = $programme->addSlot('Matin', new DateTimeImmutable('2027-05-01 09:00 UTC'), new DateTimeImmutable('2027-05-01 13:00 UTC'))->id;

        $outcomes = $this->atOnce(locked: true, work: [
            static fn (Programme $programme): string => $programme->schedule('Donjon', $slot, $room)->title,
            static function (Programme $programme) use ($slot): string {
                $programme->removeSlot($slot);

                return 'removed';
            },
        ]);

        sort($outcomes);
        $store = new DbalProgrammeStore(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->directory.'/programme.sqlite']));

        if ('Donjon' === $outcomes[0]) {
            self::assertSame(['Donjon', InvalidProgramme::class], $outcomes);
            self::assertCount(1, $store->sessionsWhere(slot: $slot));
        } else {
            self::assertSame([UnknownItem::class, 'removed'], $outcomes);
            self::assertNull($store->slot($slot));
            self::assertSame([], $store->sessions());
        }
    }

    private static function seat(?int $table): string
    {
        return null === $table ? 'waiting' : 'table '.$table;
    }

    private function session(int $maxSeats): string
    {
        $programme = $this->programme(locked: false);
        $slot = $programme->addSlot('Matin', new DateTimeImmutable('2027-05-01 09:00 UTC'), new DateTimeImmutable('2027-05-01 13:00 UTC'));

        return $programme->schedule('Donjon', $slot->id, $programme->addRoom('Salon', 1)->id, maxSeats: $maxSeats)->id;
    }

    private function programme(bool $locked, int $readers = 1): Programme
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->directory.'/programme.sqlite']);
        // Unlocked, the readers meet before any writes, however loaded the machine. Locked, the first holds the lock
        // for the whole wait: a lock that let the second in would meet it there and both would act on the same read.
        $store = new UnlockedReadsStore(new DbalProgrammeStore($connection), $this->directory, $readers, 1 === $readers ? 0 : ($locked ? 100_000 : 10_000_000));

        return new Programme($store, new NativeClock(), $locked ? new LockFactory(new FlockStore($this->directory)) : null);
    }

    /**
     * Runs each work in a process of its own, started together, each with its own connection and lock factory.
     *
     * @param list<Closure(Programme): string> $work
     *
     * @return list<string> what each returned, or the class of what it threw, in the order of the work
     */
    private function atOnce(bool $locked, array $work): array
    {
        $children = [];

        foreach ($work as $index => $task) {
            $pid = pcntl_fork();

            if (0 === $pid) {
                // The child ends on the alarm, running nothing of PHPUnit's shutdown; the first alarm only guards a
                // child that hangs, the second ends it once its outcome is written.
                pcntl_signal(\SIGALRM, \SIG_DFL);
                pcntl_alarm(30);

                try {
                    $outcome = $task($this->programme($locked, readers: \count($work)));
                } catch (Throwable $throwable) {
                    $outcome = $throwable::class;
                }

                file_put_contents($this->directory.'/outcome-'.$index, $outcome);
                pcntl_alarm(1);
                sleep(10);

                exit(1);
            }

            $children[$index] = $pid;
        }

        $outcomes = [];

        foreach ($children as $index => $pid) {
            pcntl_waitpid($pid, $status);
            $outcomes[] = (string) file_get_contents($this->directory.'/outcome-'.$index);
        }

        return $outcomes;
    }
}
