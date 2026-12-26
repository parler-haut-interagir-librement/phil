<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalDonations;
use Phil\DonationsBundle\Infrastructure\Doctrine\DonationTables;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\DonationRepositoryContract;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * What SQLite cannot show of the gifts: rows locked between processes, savepoints and the collation of the server.
 */
abstract class ServerDonations extends DonationRepositoryContract
{
    private const int RACERS = 4;

    private ?Connection $connection = null;

    #[Override]
    protected function tearDown(): void
    {
        Server::drop($this->connection);
        $this->connection?->close();
    }

    /**
     * The environment variable that names the server.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function repository(): DonationRepository
    {
        return new DbalDonations($this->connection = Server::withTables($this->variable()));
    }

    public function testTheTablesReadBackAsTheyAreDeclared(): void
    {
        $this->repository();
        $schemas = $this->connection?->createSchemaManager() ?? self::fail();
        $declared = DonationTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform());

        foreach ([DonationTables::DONATION, DonationTables::PLEDGE] as $table) {
            $difference = $schemas->createComparator()->compareTables($schemas->introspectTableByUnquotedName($table), $declared->getTable($table));
            self::assertTrue($difference->isEmpty(), $table);
        }
    }

    public function testRefundsOfSeveralProcessesAllCount(): void
    {
        $donations = $this->repository();
        $donations->add(Gifts::gift(amount: 10_000));

        self::assertSame(array_fill(0, self::RACERS, 'refunded'), $this->race('refund'));
        self::assertSame(self::RACERS * 1_000, $donations->find('A-1#1')?->refunded()->minorUnits);
    }

    public function testThePersonIsToldOnceBySeveralProcesses(): void
    {
        $donations = $this->repository();
        $donations->add(Gifts::gift(tribute: new Tribute(TributeKind::Memory, 'Jeanne', 'famille@example.org')));

        self::assertSame(['sent', 'silent', 'silent', 'silent'], $this->race('notice'));
        self::assertNull($donations->find('A-1#1')?->tribute?->notify);
    }

    /**
     * Each process asks for the same gifts in another order.
     */
    public function testSeveralGiftsAreChangedWithoutADeadlock(): void
    {
        $donations = $this->repository();
        $donations->add(Gifts::gift('A-1', 10_000));
        $donations->add(Gifts::gift('A-2', 10_000));

        self::assertSame(array_fill(0, self::RACERS, 'changed'), $this->race('both'));
        self::assertSame([4_000, 4_000], [$donations->find('A-1#1')?->refunded()->minorUnits, $donations->find('A-2#1')?->refunded()->minorUnits]);
    }

    public function testAChangeThatFailsLeavesTheTransactionAroundItUsable(): void
    {
        $donations = $this->repository();
        $donations->add(Gifts::gift());

        $connection = $this->connection ?? self::fail();

        $connection->transactional(static function () use ($donations): void {
            try {
                $donations->change('A-1#1', static function (Donation $donation): never {
                    $donation->refund(Gifts::money(500));

                    throw new RuntimeException('The mail is refused.');
                });
            } catch (RuntimeException) {
            }

            $donations->add(Gifts::gift('A-2'));
        });

        self::assertSame(0, $donations->find('A-1#1')?->refunded()->minorUnits);
        self::assertNotNull($donations->find('A-2#1'));
    }

    /**
     * Two customers whose identifiers differ by their case or an accent alone.
     */
    public function testACustomerNeverSeesTheGiftsOfAnother(): void
    {
        $donations = $this->repository();

        foreach (['zoé', 'zoe', 'ZOE'] as $index => $customer) {
            $donations->add(Gifts::gift('A-'.$index, customer: $customer, at: '2026-12-0'.($index + 1).'T10:00:00Z'));
        }

        self::assertSame(['A-1#1'], array_map(static fn (Donation $donation): string => $donation->id, $donations->ofCustomer('zoe')));
    }

    public function testTheAddressOfSomeoneElseIsNotShown(): void
    {
        $donations = $this->repository();

        foreach (['zoe@example.org', 'ZOE@example.org'] as $index => $address) {
            $donations->add(Gifts::gift('A-'.$index, tribute: new Tribute(TributeKind::Memory, 'Jeanne', $address)));
        }

        self::assertSame(['A-0#1', 'A-1#1'], array_map(static fn (Donation $donation): string => $donation->id, $donations->ofTributeAddress('Zoe@example.org')));
        self::assertSame([], $donations->ofTributeAddress('zoé@example.org'));
    }

    public function testTheOrdersThatDifferByTheirCaseAreTwoGifts(): void
    {
        $donations = $this->repository();
        $donations->add(Gifts::gift('a-1', 1_000));
        $donations->add(Gifts::gift('A-1', 2_000));

        self::assertSame([1_000, 2_000], [$donations->find('a-1#1')?->amount->minorUnits, $donations->find('A-1#1')?->amount->minorUnits]);
        self::assertCount(1, $donations->ofOrder('a-1'));
        self::assertSame(3_000, $donations->collected('general', Gifts::money(0)->currency, new DateTimeImmutable('2026-12-01T10:00:00Z'))->minorUnits);
    }

    /**
     * @return list<string> what each process did, sorted
     */
    private function race(string $action): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-donations-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach (range(1, self::RACERS) as $racer) {
            $process = new Process([$php, __DIR__.'/race.php', (string) getenv($this->variable()), $action, (string) $racer, $barrier]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep(800_000);
        touch($barrier);
        $outcomes = [];

        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $outcomes[] = trim($process->getOutput());
        }

        unlink($barrier);
        sort($outcomes);

        return $outcomes;
    }
}
