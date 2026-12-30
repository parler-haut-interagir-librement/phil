<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Integration;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantStamp;
use Phil\TenancyDatabaseBundle\Application\Contract\TenantDatabaseAvailability;
use Phil\TenancyDatabaseBundle\Domain\Exception\QueueFollowsTenant;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotMoved;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantSwitchInTransaction;
use Phil\TenancyDatabaseBundle\Infrastructure\Console\MoveTenantCommand;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\TenantDatabaseRouter;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\MoveLocks;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\MoveStop;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\TenantMover;
use Phil\TenancyDatabaseBundle\Tests\Integration\App\ClearRecorder;
use Phil\TenancyDatabaseBundle\Tests\Integration\App\Entity\Invoice;
use Phil\TenancyDatabaseBundle\Tests\Integration\App\Entity\Party;
use Phil\TenancyDatabaseBundle\Tests\Integration\App\MemoryPlacements;
use Phil\TenancyDatabaseBundle\Tests\Integration\App\Ping;
use Phil\TenancyDatabaseBundle\Tests\Integration\App\TestKernel;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\RecordingLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * What every server is tested for: one connection that follows the placement of the active tenant, the refusals that
 * keep a tenant's data in its database, and the commands that create, migrate and move the databases.
 */
trait TenantDatabasesTests
{
    public function testTheKernelLeavesNoTrustedHostToTheTestsAfterIt(): void
    {
        self::assertSame(200, $this->request('/invoices', 'wholesale.test')->getStatusCode());
        self::ensureKernelShutdown();

        self::assertSame('localhost', Request::create('http://localhost/')->getHost());
    }

    public function testEachTenantReadsItsOwnDatabaseWithinOneRequest(): void
    {
        $this->seed();

        $response = $this->request('/both', 'retail.test');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame([
            '0-retail' => ['entities' => ['R-1', 'R-2'], 'native' => ['R-1', 'R-2'], 'first' => 'R-1'],
            '1-wholesale' => ['entities' => ['W-1'], 'native' => ['W-1'], 'first' => 'W-1'],
            '2-retail' => ['entities' => ['R-1', 'R-2'], 'native' => ['R-1', 'R-2'], 'first' => 'R-1'],
        ], json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testTheRowsOfEachTenantAreWrittenInItsOwnDatabase(): void
    {
        $this->seed();

        self::assertSame(['R-1', 'R-2'], $this->labelsIn(TestKernel::SHARED, 'retail'));
        self::assertSame([], $this->labelsIn(TestKernel::SHARED, 'wholesale'));
        self::assertSame(['W-1'], $this->labelsIn('phil_tdb_wholesale', 'wholesale'));
        self::assertSame([], $this->labelsIn('phil_tdb_wholesale', 'retail'));
    }

    public function testTheHostOfADedicatedTenantIsServedFromItsDatabase(): void
    {
        $this->seed();

        $response = $this->request('/invoices', 'wholesale.test');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame(['entities' => ['W-1'], 'native' => ['W-1'], 'first' => 'W-1'], json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR));
    }

    public function testATenantOfAnotherDatabaseIsRefusedInsideATransaction(): void
    {
        $this->seed();
        $connection = $this->entityManager()->getConnection();

        $this->in('retail', function () use ($connection): void {
            $connection->beginTransaction();

            try {
                $this->context()->enter(TenantId::fromString('wholesale'));
                self::fail('The switch was not refused.');
            } catch (TenantSwitchInTransaction $tenantSwitchInTransaction) {
                self::assertSame('The tenant "wholesale" lives in the database "phil_tdb_wholesale", but a transaction is open in "shared": commit or roll it back before entering the tenant.', $tenantSwitchInTransaction->getMessage());
            }

            self::assertSame(['R-1', 'R-2'], $connection->fetchFirstColumn("SELECT label FROM invoice WHERE tenant_ref = 'retail' ORDER BY label"), 'The connection stayed in the shared database.');
            $connection->rollBack();
        });
    }

    public function testARefusedTenantLeavesTheTransactionOfTheOneBeforeOpen(): void
    {
        $this->seed();
        $connection = $this->entityManager()->getConnection();

        $this->in('wholesale', function () use ($connection): void {
            $connection->beginTransaction();
            $connection->executeStatement("UPDATE invoice SET label = 'W-9' WHERE tenant_ref = 'wholesale'");

            try {
                $this->in('retail', static fn (): never => self::fail('The work of the refused tenant ran.'));
            } catch (TenantSwitchInTransaction) {
                self::assertTrue($connection->isTransactionActive(), 'The transaction is still open.');
            }

            self::assertSame('wholesale', $this->context()->current()?->value);
            self::assertSame(['W-9'], $connection->fetchFirstColumn("SELECT label FROM invoice WHERE tenant_ref = 'wholesale'"), 'In the same transaction of the same database.');
            $connection->rollBack();
        });

        self::assertSame(['W-1'], $this->labelsIn('phil_tdb_wholesale', 'wholesale'));
    }

    public function testAKernelResetReturnsTheConnectionToTheSharedDatabase(): void
    {
        $this->seed();
        $this->context()->enter(TenantId::fromString('wholesale'));
        self::assertSame(['W-1'], $this->entityManager()->getConnection()->fetchFirstColumn('SELECT label FROM invoice'));

        $this->service('services_resetter', ResetInterface::class)->reset();

        self::assertTrue($this->service(TenantDatabaseRouter::class, TenantDatabaseRouter::class)->current()->isShared());
        self::assertSame(['R-1', 'R-2'], $this->entityManager()->getConnection()->fetchFirstColumn('SELECT label FROM invoice ORDER BY label'));
        self::assertSame([], $this->entityManager()->getRepository(Invoice::class)->findAll(), 'No tenant: the filter shows nothing.');
    }

    /**
     * One kernel serving request after request, as a worker does: each request handled, then terminated, and the
     * services reset as the next one starts.
     */
    public function testTwoTenantsTakeTurnsInOneWorker(): void
    {
        $this->seed();
        $run = bin2hex(random_bytes(8));
        $shared = TestKernel::SHARED;
        $wholesale = TestKernel::DEDICATED['wholesale'];

        $this->assertWorkerRequest('retail', $run, ['database' => $shared, 'first' => 'R-1', 'cached' => null]);
        $this->assertWorkerRequest('wholesale', $run, ['database' => $wholesale, 'first' => 'W-1', 'cached' => null]);
        $this->assertWorkerRequest('retail', $run, ['database' => $shared, 'first' => 'R-1', 'cached' => 'retail']);

        foreach (['retail' => $shared, 'wholesale' => $wholesale] as $tenant => $database) {
            $response = $this->serve('/fail', $tenant.'.test');
            self::assertSame(500, $response->getStatusCode());
            $this->assertCleanAfterTerminate($tenant);
            self::assertSame(0, $this->currenciesIn($database, 'EUR'), 'The write of the failed request was rolled back.');
        }

        $this->assertWorkerRequest('wholesale', $run, ['database' => $wholesale, 'first' => 'W-1', 'cached' => 'wholesale']);
        $this->assertWorkerRequest('retail', $run, ['database' => $shared, 'first' => 'R-1', 'cached' => 'retail']);
    }

    public function testTheDatabaseOfANewTenantIsCreatedOnce(): void
    {
        self::assertFalse($this->databaseExists('phil_tdb_newcomer'));

        $first = $this->command('phil:tenancy:database:create');
        self::assertSame(0, $first->execute(['tenant' => 'newcomer', '--no-migrate' => true]), $first->getDisplay());
        self::assertStringContainsString('The database phil_tdb_newcomer was created.', $first->getDisplay());
        self::assertTrue($this->databaseExists('phil_tdb_newcomer'));

        $again = $this->command('phil:tenancy:database:create');
        self::assertSame(0, $again->execute(['tenant' => 'newcomer', '--no-migrate' => true]));
        self::assertStringContainsString('The database phil_tdb_newcomer exists already.', $again->getDisplay());

        $shared = $this->command('phil:tenancy:database:create');
        self::assertSame(0, $shared->execute(['tenant' => 'retail']));
        self::assertStringContainsString('lives in the shared database', $shared->getDisplay());
    }

    public function testTheCreatedDatabaseIsMigrated(): void
    {
        $tester = $this->command('phil:tenancy:database:create');

        self::assertSame(0, $tester->execute(['tenant' => 'newcomer']), $tester->getDisplay());
        self::assertStringContainsString('The database phil_tdb_newcomer is migrated.', $tester->getDisplay());
        self::assertSame(0, $this->countIn('phil_tdb_newcomer', 'invoice', 'newcomer'));
    }

    public function testAFailedMigrationSuspendsItsTenantsOnlyAndASuccessfulOneResumesThem(): void
    {
        $this->seed();
        // `newcomer`'s database does not exist: its migration fails, the others succeed.
        $tester = $this->command('phil:tenancy:database:migrate');

        self::assertSame(1, $tester->execute(['--concurrency' => '3']));
        $display = $tester->getDisplay();
        self::assertStringContainsString('✓ shared', $display);
        self::assertStringContainsString('✓ phil_tdb_wholesale', $display);
        self::assertMatchesRegularExpression('/✗ phil_tdb_newcomer failed with exit code \d+; its tenants are suspended\./', $display);
        self::assertStringContainsString('2 of 3 databases migrated.', $display);

        $refused = $this->request('/invoices', 'newcomer.test');
        self::assertSame(503, $refused->getStatusCode());
        self::assertSame('30', $refused->headers->get('Retry-After'));
        self::assertSame(200, $this->request('/invoices', 'retail.test')->getStatusCode());
        self::assertSame(200, $this->request('/invoices', 'wholesale.test')->getStatusCode());

        $this->server()->executeStatement('CREATE DATABASE phil_tdb_newcomer');
        $again = $this->command('phil:tenancy:database:migrate');
        self::assertSame(0, $again->execute(['--only' => ['phil_tdb_newcomer']]), $again->getDisplay());
        self::assertStringContainsString('1 of 1 databases migrated.', $again->getDisplay());
        self::assertSame(200, $this->request('/invoices', 'newcomer.test')->getStatusCode());
    }

    public function testATenantMovesToADatabaseOfItsOwnAndBack(): void
    {
        $this->seed();
        $mover = $this->service(TenantMover::class, TenantMover::class);
        $retail = TenantId::fromString('retail');

        $report = $mover->move($retail, Placement::dedicated(self::MOVED));

        self::assertTrue($report->moved());
        self::assertTrue($report->sourcePurged);
        self::assertSame(['label' => 1, 'party' => 1, 'invoice' => 2, 'invoice_label' => 2], $report->rows);
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(self::MOVED, 'retail'));
        self::assertSame([], $this->labelsIn(TestKernel::SHARED, 'retail'));
        self::assertSame(0, $this->countIn(TestKernel::SHARED, 'party', 'retail'));
        self::assertSame(2, $this->countIn(self::MOVED, 'invoice_label', 'retail'));
        self::assertTrue($this->placements()->placementOf($retail)->equals(Placement::dedicated(self::MOVED)));
        self::assertFalse($this->service(TenantDatabaseAvailability::class, TenantDatabaseAvailability::class)->isTenantSuspended($retail));

        $read = $this->in('retail', fn (): array => array_map(static fn (Invoice $invoice): array => [$invoice->label, $invoice->party->name, \count($invoice->labels), $invoice->paid, self::text($invoice->scan)], $this->entityManager()->getRepository(Invoice::class)->findBy([], ['label' => 'ASC'])));
        self::assertSame([['R-1', 'retail customer', 1, true, "\x00\xFFR-1"], ['R-2', 'retail customer', 1, false, "\x00\xFFR-2"]], $read);

        // A row inserted in the target after the move gets a key past the copied ones.
        $this->in('retail', function (): void {
            $entityManager = $this->entityManager();
            $party = $entityManager->getRepository(Party::class)->findOneBy([]);
            self::assertNotNull($party);
            $entityManager->persist(new Invoice('retail', 'R-3', $party));
            $entityManager->flush();
        });

        $back = $mover->move($retail, Placement::shared());

        self::assertSame(['label' => 1, 'party' => 1, 'invoice' => 3, 'invoice_label' => 2], $back->rows);
        self::assertSame(['R-1', 'R-2', 'R-3'], $this->labelsIn(TestKernel::SHARED, 'retail'));
        self::assertSame([], $this->labelsIn(self::MOVED, 'retail'));
        self::assertTrue($this->placements()->placementOf($retail)->isShared());
    }

    public function testAMoveThatCollidesIsRolledBack(): void
    {
        $this->seed();
        $wholesale = TenantId::fromString('wholesale');

        // `wholesale`'s rows have the keys of `retail`'s in the shared database.
        try {
            $this->service(TenantMover::class, TenantMover::class)->move($wholesale, Placement::shared());
            self::fail('The move was not refused.');
        } catch (TenantNotMoved $tenantNotMoved) {
            self::assertStringStartsWith('The tenant "wholesale" was not moved to "shared": ', $tenantNotMoved->getMessage());
        }

        self::assertSame(['W-1'], $this->labelsIn('phil_tdb_wholesale', 'wholesale'));
        self::assertSame([], $this->labelsIn(TestKernel::SHARED, 'wholesale'));
        self::assertSame(0, $this->countIn(TestKernel::SHARED, 'party', 'wholesale'));
        self::assertTrue($this->placements()->placementOf($wholesale)->equals(Placement::dedicated('phil_tdb_wholesale')));
        self::assertFalse($this->service(TenantDatabaseAvailability::class, TenantDatabaseAvailability::class)->isTenantSuspended($wholesale));
    }

    public function testAMoveWhoseStoreFailsIsRolledBack(): void
    {
        $this->seed();
        $retail = TenantId::fromString('retail');
        $this->placements()->failOnNextPlace();

        $tester = $this->command('phil:tenancy:database:move');

        self::assertSame(1, $tester->execute(['tenant' => 'retail', 'target' => self::MOVED]));
        self::assertStringContainsString('The tenant "retail" was not moved to "phil_tdb_moved": The placement store is down.', $tester->getDisplay());
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(TestKernel::SHARED, 'retail'));
        self::assertSame([], $this->labelsIn(self::MOVED, 'retail'));
        self::assertSame(0, $this->countIn(self::MOVED, 'party', 'retail'));
        self::assertTrue($this->placements()->placementOf($retail)->isShared());
    }

    public function testTheMoveCommandReportsTheRowsAndCanKeepTheSource(): void
    {
        $this->seed();
        $tester = $this->command('phil:tenancy:database:move');

        self::assertSame(0, $tester->execute(['tenant' => 'retail', 'target' => self::MOVED, '--keep-source' => true]), $tester->getDisplay());
        $display = $tester->getDisplay();
        self::assertStringContainsString('invoice: 2 rows', $display);
        self::assertStringContainsString('The tenant "retail" moved from shared to phil_tdb_moved; its rows are still in shared.', $display);
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(TestKernel::SHARED, 'retail'));
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(self::MOVED, 'retail'));

        $again = $this->command('phil:tenancy:database:move');
        self::assertSame(0, $again->execute(['tenant' => 'retail', 'target' => self::MOVED]));
        self::assertStringContainsString('The tenant "retail" lives in phil_tdb_moved already.', $again->getDisplay());
    }

    /**
     * The rows are locked from their comparison to their deletion: a write that comes in between waits for the end of the
     * move, here until its timeout, instead of being deleted with the source.
     */
    public function testAWriteThatComesInDuringTheMoveIsNotLost(): void
    {
        $this->seed();
        $blocked = [];
        $this->placements()->onNextPlace(function () use (&$blocked): void {
            $connection = $this->impatient(TestKernel::SHARED);

            foreach (["INSERT INTO invoice (tenant_ref, label, party_id, paid) SELECT 'retail', 'R-3', id, paid FROM party JOIN (SELECT paid FROM invoice WHERE label = 'R-1') p ON TRUE WHERE tenant_ref = 'retail'", "UPDATE invoice SET label = 'R-9' WHERE label = 'R-1'"] as $statement) {
                try {
                    $connection->executeStatement($statement);
                } catch (DriverException $refusal) {
                    $blocked[] = $refusal->getMessage();
                }
            }

            $connection->close();
        });

        $report = $this->mover()->move(TenantId::fromString('retail'), Placement::dedicated(self::MOVED));

        self::assertCount(2, $blocked);
        self::assertStringContainsStringIgnoringCase('lock', $blocked[0]);
        self::assertStringContainsStringIgnoringCase('lock', $blocked[1]);
        self::assertTrue($report->sourcePurged);
        self::assertSame([], $report->leftovers);
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(self::MOVED, 'retail'));
        self::assertSame([], $this->labelsIn(TestKernel::SHARED, 'retail'));
    }

    public function testTheRowsWrittenOnceTheSourceIsEmptiedAreReported(): void
    {
        $this->seed();
        $logger = $this->loggerThatWrites(function (): void {
            $connection = $this->onDatabase(TestKernel::SHARED);
            $connection->insert('party', ['tenant_ref' => 'retail', 'name' => 'late customer']);
            $connection->close();
        });

        $report = $this->mover(logger: $logger)->move(TenantId::fromString('retail'), Placement::dedicated(self::MOVED));

        self::assertTrue($report->sourcePurged);
        self::assertSame(['party' => 1], $report->leftovers);
        self::assertSame(1, $this->countIn(TestKernel::SHARED, 'party', 'retail'), 'Left there, for someone to look at.');
        self::assertSame([LogLevel::WARNING, 'Rows of the tenant "{tenant}" were written to "{from}" as it was emptied.', ['tenant' => 'retail', 'from' => 'shared', 'rows' => ['party' => 1]]], $logger->records[1]);
    }

    public function testATenantIsMovedByOneProcessAtATime(): void
    {
        $this->seed();
        $retail = TenantId::fromString('retail');
        $wholesale = TenantId::fromString('wholesale');
        $refused = null;
        $this->placements()->onNextPlace(function () use ($retail, $wholesale, &$refused): void {
            try {
                $this->mover()->move($retail, Placement::dedicated('phil_tdb_wholesale'));
            } catch (TenantNotMoved $tenantNotMoved) {
                $refused = $tenantNotMoved->getMessage();
            }

            $lock = $this->locks()->of($wholesale);
            self::assertTrue($lock->acquire(), 'The move of another tenant is not held.');
            $lock->release();
        });

        self::assertTrue($this->mover()->move($retail, Placement::dedicated(self::MOVED))->moved());

        self::assertSame('The tenant "retail" is being moved already, by another process.', $refused);
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(self::MOVED, 'retail'));
        self::assertSame([], $this->labelsIn('phil_tdb_wholesale', 'retail'));
        self::assertTrue($this->mover()->move($retail, Placement::shared())->moved(), 'The lock was released with the move.');
    }

    public function testAMoveInterruptedOnceTheTenantWasPlacedIsFinishedByTheSameCommand(): void
    {
        $retail = TenantId::fromString('retail');
        $availability = $this->service(TenantDatabaseAvailability::class, TenantDatabaseAvailability::class);
        $availability->suspendTenant($retail);
        $this->placements()->place($retail, Placement::dedicated(self::MOVED));

        $tester = $this->command('phil:tenancy:database:move');

        self::assertSame(0, $tester->execute(['tenant' => 'retail', 'target' => self::MOVED]));
        self::assertFalse($availability->isTenantSuspended($retail));
        self::assertStringContainsString('A move that was interrupted had left it suspended: it is resumed.', $tester->getDisplay());
    }

    public function testATenantWithRowsThatOtherTablesReferenceIsNotEmptied(): void
    {
        $this->seed();
        $retail = TenantId::fromString('retail');
        $this->notesOnInvoices(TestKernel::SHARED);
        $suspended = false;
        $this->placements()->onRead(2, function () use ($retail, &$suspended): void {
            $suspended = $this->service(TenantDatabaseAvailability::class, TenantDatabaseAvailability::class)->isTenantSuspended($retail);
        });

        $refused = $this->command('phil:tenancy:database:move');
        self::assertSame(1, $refused->execute(['tenant' => 'retail', 'target' => self::MOVED]));
        self::assertStringContainsString('The tables invoice_note are not tenant-scoped, but their rows reference rows of the tenant', $refused->getDisplay());
        self::assertFalse($suspended);
        self::assertSame(2, $this->notesIn(TestKernel::SHARED));
        self::assertTrue($this->placements()->placementOf($retail)->isShared());

        $kept = $this->command('phil:tenancy:database:move');
        self::assertSame(0, $kept->execute(['tenant' => 'retail', 'target' => self::MOVED, '--keep-source' => true]), $kept->getDisplay());

        // The way back replaces the rows of the tenant in the shared database, which the notes reference.
        foreach ([['target' => 'shared'], ['target' => 'shared', '--keep-source' => true], ['target' => self::MOVED, '--purge' => 'shared']] as $arguments) {
            $back = $this->command('phil:tenancy:database:move');
            self::assertSame(1, $back->execute(['tenant' => 'retail', ...$arguments]));
            self::assertStringContainsString('the database holds rows of the tenant already', $back->getDisplay());
        }

        self::assertSame(2, $this->notesIn(TestKernel::SHARED));
    }

    public function testTheRowsLeftInAFormerDatabaseArePurged(): void
    {
        $this->seed();
        $move = $this->command('phil:tenancy:database:move');
        self::assertSame(0, $move->execute(['tenant' => 'retail', 'target' => self::MOVED, '--keep-source' => true]));

        $purge = $this->command('phil:tenancy:database:move');
        self::assertSame(0, $purge->execute(['tenant' => 'retail', 'target' => self::MOVED, '--purge' => 'shared'], ['interactive' => false]), $purge->getDisplay());
        self::assertStringContainsString('invoice: 2 rows', $purge->getDisplay());
        self::assertStringContainsString('The rows of the tenant "retail" were deleted from shared.', $purge->getDisplay());
        self::assertSame(0, $this->countIn(TestKernel::SHARED, 'party', 'retail'));
        self::assertSame([], $this->labelsIn(TestKernel::SHARED, 'retail'));
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(self::MOVED, 'retail'));
    }

    public function testTheRowsMissingFromTheCurrentDatabaseArePurgedOnlyWhenConfirmed(): void
    {
        $this->seed();
        $move = $this->command('phil:tenancy:database:move');
        self::assertSame(0, $move->execute(['tenant' => 'retail', 'target' => self::MOVED, '--keep-source' => true]));
        $connection = $this->onDatabase(self::MOVED);
        $connection->executeStatement("DELETE FROM invoice_label WHERE invoice_id IN (SELECT id FROM invoice WHERE label = 'R-2')");
        $connection->executeStatement("DELETE FROM invoice WHERE label = 'R-2'");
        $connection->close();

        $purge = $this->command('phil:tenancy:database:move');
        self::assertSame(1, $purge->execute(['tenant' => 'retail', 'target' => self::MOVED, '--purge' => 'shared'], ['interactive' => false]));
        self::assertStringContainsString('These rows of shared are not in phil_tdb_moved', $purge->getDisplay());
        self::assertStringContainsString('Rows of the tenant "retail" in "shared" are missing from "phil_tdb_moved" (invoice: 1, invoice_label: 1): nothing was deleted.', $purge->getDisplay());
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(TestKernel::SHARED, 'retail'));

        $confirmed = $this->command('phil:tenancy:database:move');
        $confirmed->setInputs(['yes']);
        self::assertSame(0, $confirmed->execute(['tenant' => 'retail', 'target' => self::MOVED, '--purge' => 'shared']));
        self::assertSame([], $this->labelsIn(TestKernel::SHARED, 'retail'));
        self::assertSame(['R-1'], $this->labelsIn(self::MOVED, 'retail'));
    }

    public function testASignalBeforeTheTenantIsPlacedRollsTheMoveBack(): void
    {
        $this->seed();
        $tester = $this->command('phil:tenancy:database:move');
        $command = $this->moveCommand();
        // The move reads the placement again once the rows are compared.
        $this->placements()->onRead(3, static function () use ($command): void {
            self::assertFalse($command->handleSignal(15));
        });

        self::assertSame(143, $tester->execute(['tenant' => 'retail', 'target' => self::MOVED]), $tester->getDisplay());
        self::assertStringContainsString('The tenant "retail" was not moved to "phil_tdb_moved": the move was stopped by signal 15.', $tester->getDisplay());
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(TestKernel::SHARED, 'retail'));
        self::assertSame(0, $this->countIn(self::MOVED, 'party', 'retail'));
        self::assertTrue($this->placements()->placementOf(TenantId::fromString('retail'))->isShared());
        self::assertFalse($this->service(TenantDatabaseAvailability::class, TenantDatabaseAvailability::class)->isTenantSuspended(TenantId::fromString('retail')));
        self::assertSame(143, $command->handleSignal(15, 143), 'Without a move, the console decides.');
    }

    public function testASignalOnceTheTenantIsPlacedLetsTheMoveFinish(): void
    {
        $this->seed();
        $tester = $this->command('phil:tenancy:database:move');
        $command = $this->moveCommand();
        $this->placements()->onNextPlace(static function () use ($command): void {
            self::assertFalse($command->handleSignal(2));
        });

        self::assertSame(130, $tester->execute(['tenant' => 'retail', 'target' => self::MOVED]));
        self::assertStringContainsString('The tenant "retail" moved from shared to phil_tdb_moved.', $tester->getDisplay());
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(self::MOVED, 'retail'));
        self::assertSame([], $this->labelsIn(TestKernel::SHARED, 'retail'));
    }

    public function testAStopEndsTheWaitForTheRequestsAlreadyStarted(): void
    {
        $this->seed();
        $stop = new MoveStop();
        $stop->request(15);

        $start = hrtime(true);

        try {
            $this->mover(drain: 20)->move(TenantId::fromString('retail'), Placement::dedicated(self::MOVED), stop: $stop);
            self::fail('The move was not stopped.');
        } catch (TenantNotMoved $tenantNotMoved) {
            self::assertStringEndsWith('the move was stopped by signal 15.', $tenantNotMoved->getMessage());
        }

        self::assertLessThan(10_000_000_000, hrtime(true) - $start);
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(TestKernel::SHARED, 'retail'));
    }

    public function testTheMoveWaitsForTheRequestsAlreadyStarted(): void
    {
        $this->seed();
        $start = hrtime(true);

        self::assertTrue($this->mover(drain: 1)->move(TenantId::fromString('retail'), Placement::dedicated(self::MOVED))->moved());
        self::assertGreaterThan(1_000_000_000, hrtime(true) - $start);
    }

    public function testAMoveThatLostItsLockTouchesNothingMore(): void
    {
        $this->seed();
        $retail = TenantId::fromString('retail');
        $store = self::createStub(PersistingStoreInterface::class);
        $store->method('exists')->willReturn(false);
        $logger = new RecordingLogger();

        try {
            $this->mover(new MoveLocks($this->entityManager()->getConnection(), $this->router(), $store), $logger)->move($retail, Placement::dedicated(self::MOVED));
            self::fail('The move was not refused.');
        } catch (TenantNotMoved $tenantNotMoved) {
            self::assertStringEndsWith('the lock of the move was lost with its connection.', $tenantNotMoved->getMessage());
        }

        self::assertSame(['R-1', 'R-2'], $this->labelsIn(TestKernel::SHARED, 'retail'));
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(self::MOVED, 'retail'), 'They may be those of another move.');
        self::assertStringEndsWith('the rows copied were left there.', $logger->records[0][1]);
        self::assertTrue($this->mover()->move($retail, Placement::dedicated(self::MOVED))->moved(), 'The next move replaces them.');
    }

    public function testATenantPlacedElsewhereDuringTheMoveIsLeftThere(): void
    {
        $this->seed();
        $retail = TenantId::fromString('retail');
        $this->placements()->onRead(3, fn () => $this->placements()->place($retail, Placement::dedicated('phil_tdb_wholesale')));

        try {
            $this->mover()->move($retail, Placement::dedicated(self::MOVED));
            self::fail('The move was not refused.');
        } catch (TenantNotMoved $tenantNotMoved) {
            self::assertStringEndsWith('its placement changed while its rows were copied.', $tenantNotMoved->getMessage());
        }

        self::assertSame('phil_tdb_wholesale', $this->placements()->placementOf($retail)->database);
        self::assertSame(['R-1', 'R-2'], $this->labelsIn(TestKernel::SHARED, 'retail'));
    }

    /**
     * The queue on the connection that follows the tenant would be written to the database of each dedicated tenant,
     * where the worker, on the shared database, never reads it: the transport is refused before anything is written.
     */
    public function testATransportOnTheTenantConnectionIsRefused(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['transport' => 'doctrine://default']);
        $refusal = 'The Messenger transport "async" is on the Doctrine connection "default", which follows the active tenant to its database: a message sent in a tenant would be written there, where no worker reads it. Give the queue a connection of its own on the shared database, such as doctrine://messenger, or use Redis.';

        try {
            $this->in('wholesale', fn (): Envelope => $this->bus()->dispatch(new Ping('wholesale')));
            self::fail('The message was sent.');
        } catch (QueueFollowsTenant $queueFollowsTenant) {
            self::assertSame($refusal, $queueFollowsTenant->getMessage());
        }

        try {
            $this->command('messenger:setup-transports')->execute([]);
            self::fail('The transport was set up.');
        } catch (QueueFollowsTenant $queueFollowsTenant) {
            self::assertSame($refusal, $queueFollowsTenant->getMessage());
        }

        self::assertNull($this->messagesIn(TestKernel::DEDICATED['wholesale']));
        self::assertNull($this->messagesIn(TestKernel::SHARED));
    }

    public function testTheConnectionFollowsTheTenantUnderTheProfiler(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['transport' => 'doctrine://messenger', 'profiler' => true]);
        self::assertTrue(self::getContainer()->has('profiler'));
        $database = fn (): mixed => $this->entityManager()->getConnection()->fetchOne($this->entityManager()->getConnection()->getDatabasePlatform() instanceof PostgreSQLPlatform ? 'SELECT current_database()' : 'SELECT DATABASE()');

        self::assertSame(TestKernel::DEDICATED['wholesale'], $this->in('wholesale', $database));
        self::assertSame(TestKernel::SHARED, $this->in('retail', $database));
        self::assertSame(TestKernel::SHARED, $database());

        $this->in('wholesale', fn (): Envelope => $this->bus()->dispatch(new Ping('wholesale')));
        self::assertSame(1, $this->messagesIn(TestKernel::SHARED));
    }

    public function testAQueueOnAConnectionOfItsOwnStaysInTheSharedDatabase(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['transport' => 'doctrine://messenger']);

        $this->in('wholesale', fn (): Envelope => $this->bus()->dispatch(new Ping('wholesale')));

        self::assertNull($this->messagesIn(TestKernel::DEDICATED['wholesale']));
        self::assertSame(1, $this->messagesIn(TestKernel::SHARED));
        $received = [...$this->service('messenger.transport.async', TransportInterface::class)->get()];
        self::assertCount(1, $received);
        self::assertSame('wholesale', $received[0]->last(TenantStamp::class)?->tenant, 'The worker enters the tenant of the message.');
    }

    private function request(string $path, string $host): Response
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);
        $this->context()->leave();
        $response = $kernel->handle(Request::create('http://'.$host.$path));
        $this->service('services_resetter', ResetInterface::class)->reset();

        return $response;
    }

    /**
     * Serves a request as a worker does, without resetting the services: the kernel resets them as the next request
     * starts.
     */
    private function serve(string $path, string $host): Response
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(TerminableInterface::class, $kernel);
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);
        $this->service(ClearRecorder::class, ClearRecorder::class)->clears = [];
        $request = Request::create('http://'.$host.$path);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }

    /**
     * @param array{database: string, first: string, cached: ?string} $expected
     */
    private function assertWorkerRequest(string $tenant, string $run, array $expected): void
    {
        $response = $this->serve('/worker?run='.$run, $tenant.'.test');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame(
            ['identity_map' => 0, 'transactions' => 0, ...$expected],
            json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR),
            'Nothing of the request before, in the database, the entities, the transactions and the cache of the tenant.',
        );
        self::assertContains($tenant, $this->service(ClearRecorder::class, ClearRecorder::class)->clears, 'The entity manager was cleared as the tenant was entered.');
        $this->assertCleanAfterTerminate($tenant);
    }

    private function assertCleanAfterTerminate(string $tenant): void
    {
        $clears = $this->service(ClearRecorder::class, ClearRecorder::class)->clears;

        self::assertFalse($this->entityManager()->getConnection()->isTransactionActive(), \sprintf('No transaction of "%s" left open.', $tenant));
        self::assertNull($this->context()->current(), 'The tenant was left at kernel.terminate.');
        self::assertTrue($this->service(TenantDatabaseRouter::class, TenantDatabaseRouter::class)->current()->isShared(), 'The connection is back in the shared database.');
        self::assertNull(end($clears), 'The entity manager was cleared as the tenant was left.');
        self::assertSame(0, $this->entityManager()->getUnitOfWork()->size());
    }

    private function currenciesIn(string $database, string $code): int
    {
        $connection = $this->onDatabase($database);

        try {
            $count = $connection->fetchOne('SELECT COUNT(*) FROM currency WHERE code = ?', [$code]);

            return is_numeric($count) ? (int) $count : -1;
        } finally {
            $connection->close();
        }
    }

    private function router(): TenantDatabaseRouter
    {
        return $this->service(TenantDatabaseRouter::class, TenantDatabaseRouter::class);
    }

    /**
     * As in another process: a lock of a connection of its own.
     */
    private function locks(): MoveLocks
    {
        return new MoveLocks($this->entityManager()->getConnection(), $this->router());
    }

    private function mover(?MoveLocks $locks = null, ?LoggerInterface $logger = null, int $drain = 0): TenantMover
    {
        return new TenantMover($this->entityManager()->getConnection(), $this->router(), $this->entityManager(), $this->placements(), $this->service(TenantDatabaseAvailability::class, TenantDatabaseAvailability::class), $this->context(), $locks ?? $this->locks(), $drain, $logger);
    }

    private function moveCommand(): MoveTenantCommand
    {
        return $this->service(MoveTenantCommand::class, MoveTenantCommand::class);
    }

    /**
     * A connection that waits one second for a lock, not more.
     */
    private function impatient(string $database): Connection
    {
        $connection = $this->onDatabase($database);
        $connection->executeStatement($connection->getDatabasePlatform() instanceof PostgreSQLPlatform ? "SET lock_timeout = '1s'" : 'SET SESSION innodb_lock_wait_timeout = 1');

        return $connection;
    }

    /**
     * A table no entity maps, whose rows are deleted with the invoices they are about.
     */
    private function notesOnInvoices(string $database): void
    {
        $connection = $this->onDatabase($database);
        $connection->executeStatement('CREATE TABLE invoice_note (invoice_id INT NOT NULL PRIMARY KEY, FOREIGN KEY (invoice_id) REFERENCES invoice (id) ON DELETE CASCADE)');
        $connection->executeStatement("INSERT INTO invoice_note (invoice_id) SELECT id FROM invoice WHERE tenant_ref = 'retail'");
        $connection->close();
    }

    private function notesIn(string $database): int
    {
        $connection = $this->onDatabase($database);

        try {
            $count = $connection->fetchOne('SELECT COUNT(*) FROM invoice_note');

            return is_numeric($count) ? (int) $count : -1;
        } finally {
            $connection->close();
        }
    }

    /**
     * Runs work at the first line logged: the one that tells the tenant moved.
     *
     * @param Closure(): void $work
     */
    private function loggerThatWrites(Closure $work): RecordingLogger
    {
        return new RecordingLogger($work);
    }

    private function command(string $name): CommandTester
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        return new CommandTester(new Application($kernel)->find($name));
    }

    private function bus(): MessageBusInterface
    {
        return $this->service('messenger.default_bus', MessageBusInterface::class);
    }

    private function placements(): MemoryPlacements
    {
        return $this->service(MemoryPlacements::class, MemoryPlacements::class);
    }

    private static function text(mixed $value): mixed
    {
        return \is_resource($value) ? stream_get_contents($value) : $value;
    }
}
