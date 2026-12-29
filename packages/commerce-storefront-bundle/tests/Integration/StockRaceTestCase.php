<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceLogisticsBundle\Application\Stock;
use Phil\CommerceLogisticsBundle\Domain\Model\Location;
use Phil\CommerceStorefrontBundle\Tests\Fixtures\Shop;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Buyers who place their orders at the same moment, each in a process and a connection of its own.
 */
abstract class StockRaceTestCase extends TestCase
{
    private const int BUYERS = 6;

    private ?TestKernel $kernel = null;

    /**
     * The variable that holds the database's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    public function testBuyersOfTheLastUnitsAreServedOrRefusedAndNothingIsOversold(): void
    {
        $this->stock(['MAP' => 2]);

        $ends = $this->race(array_fill(0, self::BUYERS, ['MAP']));

        self::assertSame(['placed', 'placed', 'refused', 'refused', 'refused', 'refused'], $ends);
        self::assertSame([[2, 2]], $this->levels());
    }

    public function testBuyersOfAWellStockedProductAreAllServed(): void
    {
        $this->stock(['DICE' => 50, 'MAP' => 50]);

        // The same two products in either order: neither buyer waits for the other forever.
        $ends = $this->race(array_map(static fn (int $buyer): array => 0 === $buyer % 2 ? ['MAP', 'DICE'] : ['DICE', 'MAP'], range(1, self::BUYERS)));

        self::assertSame(array_fill(0, self::BUYERS, 'placed'), $ends);
        self::assertSame([[50, self::BUYERS], [50, self::BUYERS]], $this->levels());
    }

    /**
     * @param array<string, int> $units SKU → units on the shelf
     */
    private function stock(array $units): void
    {
        $this->kernel = new TestKernel(TestKernel::STOCKED, false, $this->url());
        $this->kernel->boot();
        $this->kernel->resetDatabase();

        $entityManager = $this->entityManager();
        Shop::seed($entityManager);
        $entityManager->persist(Location::of('shop', 'Shop'));
        $entityManager->flush();

        $stock = $this->kernel->getContainer()->get(Stock::class);
        self::assertInstanceOf(Stock::class, $stock);

        foreach ($units as $sku => $quantity) {
            $stock->receive($sku, 'shop', $quantity, new DateTimeImmutable());
        }

        $entityManager->flush();
    }

    /**
     * @param list<list<string>> $buyers the SKUs each one buys
     *
     * @return list<string> how each one ended, sorted
     */
    private function race(array $buyers): array
    {
        $running = [];

        foreach ($buyers as $skus) {
            $input = new InputStream();
            $process = new Process([\PHP_BINARY, __DIR__.'/../Fixtures/buyer.php', $this->url(), ...$skus], input: $input);
            $process->start();
            $running[] = [$process, $input];
        }

        foreach ($running as [$process]) {
            self::assertTrue($process->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'ready')), $process->getOutput().$process->getErrorOutput());
        }

        foreach ($running as [, $input]) {
            $input->write("go\n");
            $input->close();
        }

        $ends = [];

        foreach ($running as [$process]) {
            $process->wait();
            $ends[] = trim(substr($process->getOutput(), \strlen("ready\n")));
        }

        sort($ends);

        return $ends;
    }

    /**
     * @return list<list<int>> the units on hand and reserved of each level, by SKU
     */
    private function levels(): array
    {
        $rows = $this->entityManager()->getConnection()->fetchAllNumeric('SELECT on_hand, reserved FROM phil_commerce_logistics_stock_level ORDER BY sku');

        return array_map(static fn (array $row): array => array_map(static fn (mixed $units): int => is_numeric($units) ? (int) $units : -1, $row), $rows);
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = $this->kernel?->getContainer()->get('test.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function url(): string
    {
        $url = getenv($this->variable());

        return \is_string($url) && '' !== $url ? $url : self::markTestSkipped('No database to test on (phil-dev services up).');
    }
}
