<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\TenancyBundle\Infrastructure\Messenger\TenantMiddleware;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\RollBackOpenTransactions;
use Phil\TenancyDatabaseBundle\Infrastructure\Messenger\RollBackOpenTransactionsMiddleware;
use Phil\TenancyDatabaseBundle\Tests\Integration\Pool\PoolKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * A pool of two processes, as `messenger:consume --concurrency=2` runs one, each handed a share of messages of two
 * tenants mixed together, some without a stamp, one leaving its transaction open, one failing with its transaction
 * open, one whose handler enters a tenant itself; the services are never reset between messages, as with
 * `--no-reset`. No message writes in the name of another tenant, none is lost in the transaction another left open,
 * and none fails behind the locks of another.
 *
 * Skipped where PHP cannot start a process, or has no SQLite.
 */
#[CoversClass(TenantMiddleware::class)]
#[CoversClass(RollBackOpenTransactionsMiddleware::class)]
#[CoversClass(RollBackOpenTransactions::class)]
final class ConcurrencyPoolTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('The pool of processes needs pdo_sqlite.');
        }

        if (!\function_exists('proc_open') || false === new PhpExecutableFinder()->find(false)) {
            self::markTestSkipped('The pool of processes needs proc_open() and a PHP executable to start its children.');
        }

        $file = tempnam(sys_get_temp_dir(), 'phil-tenancy-database-pool-');
        self::assertIsString($file);
        $this->file = $file;
        $_SERVER[PoolKernel::DATABASE_VARIABLE] = $file;

        $this->database()->executeStatement('CREATE TABLE pool_write (label VARCHAR(16) PRIMARY KEY, tenant VARCHAR(64) NOT NULL)');

        // The container is compiled once, before the children boot it side by side.
        $kernel = new PoolKernel('test', false);
        $kernel->boot();
        $kernel->shutdown();
    }

    #[Override]
    protected function tearDown(): void
    {
        unset($_SERVER[PoolKernel::DATABASE_VARIABLE]);

        if (isset($this->file) && is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testNoMessageOfThePoolWritesInTheNameOfAnotherTenant(): void
    {
        $children = [
            $this->child([
                ['label' => 'a1', 'tenant' => 'retail', 'leaveOpen' => true],
                ['label' => 'b1', 'tenant' => 'wholesale'],
                ['label' => 'n1', 'tenant' => null, 'enter' => 'retail'],
                ['label' => 'n2', 'tenant' => null],
                ['label' => 'b2', 'tenant' => 'wholesale'],
            ]),
            $this->child([
                ['label' => 'b3', 'tenant' => 'wholesale', 'leaveOpen' => true, 'fail' => true],
                ['label' => 'a2', 'tenant' => 'retail'],
                ['label' => 'a3', 'tenant' => 'retail'],
                ['label' => 'n3', 'tenant' => null],
            ]),
        ];

        foreach ($children as $child) {
            $child->start(null, [PoolKernel::DATABASE_VARIABLE => PoolKernel::database()]);
        }

        $outcomes = [];

        foreach ($children as $child) {
            $child->wait();
            self::assertTrue($child->isSuccessful(), $child->getErrorOutput());
            $share = json_decode($child->getOutput(), true, 2, \JSON_THROW_ON_ERROR);
            self::assertIsArray($share);
            $outcomes += $share;
        }

        ksort($outcomes);
        self::assertSame([
            'a1' => 'handled',
            'a2' => 'handled',
            'a3' => 'handled',
            'b1' => 'handled',
            'b2' => 'handled',
            'b3' => 'failed: The handler failed after writing.',
            'n1' => 'handled',
            'n2' => 'handled',
            'n3' => 'handled',
        ], $outcomes, 'Each message is handled, or fails with the failure of its own handler.');

        // The rows of a1 and b3 were rolled back with the transaction their handler left open; every other row is written
        // in the tenant of its own message, and a message without a stamp after one whose handler entered a tenant is
        // handled in none.
        self::assertSame([
            'a2' => 'retail',
            'a3' => 'retail',
            'b1' => 'wholesale',
            'b2' => 'wholesale',
            'n1' => 'retail',
            'n2' => '',
            'n3' => '',
        ], $this->database()->fetchAllKeyValue('SELECT label, tenant FROM pool_write ORDER BY label'));
    }

    /**
     * @param list<array{label: string, tenant: ?string, leaveOpen?: bool, fail?: bool, enter?: string}> $share
     */
    private function child(array $share): Process
    {
        $php = new PhpExecutableFinder()->find(false);
        \assert(\is_string($php));

        $process = new Process([$php, __DIR__.'/Pool/child.php', json_encode($share, \JSON_THROW_ON_ERROR)]);
        $process->setTimeout(60);

        return $process;
    }

    private function database(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => PoolKernel::database()]);
    }
}
