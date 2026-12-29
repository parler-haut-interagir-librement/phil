<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Tests\Functional\App\TestKernel;
use Phil\CommerceBundle\Tests\Functional\FunctionalTestCase;
use Phil\Money\Currency;
use Phil\Money\Money;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Two workers charge the same order under the same key on a real server, at once or one after the other was killed
 * between the processor's debit and the commit. The processor remembers no idempotency key: the store alone protects
 * the buyer.
 */
abstract class ServerOffSessionChargesTestCase extends FunctionalTestCase
{
    private const string DATABASE = 'PHIL_COMMERCE_TEST_DATABASE_URL';

    private string|false $previous = false;

    private string $ledger = '';

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    protected function setUp(): void
    {
        $url = getenv($this->variable());
        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }
        $this->previous = getenv(self::DATABASE);
        putenv(self::DATABASE.'='.$url);
        parent::setUp();
        $this->ledger = (string) tempnam(sys_get_temp_dir(), 'ledger');
        $entityManager = $this->service('doctrine.orm.entity_manager', EntityManagerInterface::class);
        $this->createSchema($entityManager);
        $price = Money::of(1_000, Currency::of('CAD'));
        $order = Order::open('2026-0001', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', $price, 'goods'), 1, $price);
        $order->place(new DateTimeImmutable('2026-12-29T09:00:00Z'));

        $entityManager->persist($order);
        $entityManager->flush();
    }

    protected function tearDown(): void
    {
        if ('' !== $this->ledger) {
            unlink($this->ledger);
            putenv(self::DATABASE.(false === $this->previous ? '' : '='.$this->previous));
        }
        parent::tearDown();
    }

    public function testTwoWorkersAtOnceChargeOnce(): void
    {
        $workers = [$this->worker('answered'), $this->worker('answered')];

        foreach ($workers as $worker) {
            $worker->start();
        }

        foreach ($workers as $worker) {
            $worker->wait();
            self::assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
        }

        self::assertSame($workers[0]->getOutput(), $workers[1]->getOutput());
        $this->assertOneDebit($workers[0]);
    }

    public function testAWorkerKilledOnceTheMoneyIsTakenIsTakenUp(): void
    {
        $killed = $this->worker('killed');

        try {
            $killed->run();
            self::fail('The worker survived.');
        } catch (ProcessSignaledException) {
            self::assertSame('', $killed->getOutput());
        }

        $second = $this->worker('answered');
        $second->mustRun();

        $this->assertOneDebit($second);
    }

    private function assertOneDebit(Process $worker): void
    {
        $debits = file($this->ledger, \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($debits);
        self::assertCount(1, $debits);
        self::assertSame($debits[0].' processing', $worker->getOutput());
    }

    private function worker(string $outcome): Process
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);

        return new Process([$php, __DIR__.'/charge-saved.php', $this->ledger, $outcome], env: [self::DATABASE => TestKernel::databaseUrl()]);
    }
}
