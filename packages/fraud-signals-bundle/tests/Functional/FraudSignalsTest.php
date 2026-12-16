<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Tests\Functional;

use Override;
use Phil\FraudSignals\Decision;
use Phil\FraudSignals\FraudAssessor;
use Phil\FraudSignals\Submission;
use Phil\FraudSignalsBundle\Infrastructure\Cache\CacheCounterStore;
use Phil\FraudSignalsBundle\Infrastructure\Console\FetchListsCommand;
use Phil\FraudSignalsBundle\Infrastructure\DependencyInjection\FraudSignalsServices;
use Phil\FraudSignalsBundle\Infrastructure\Lists\ListFiles;
use Phil\FraudSignalsBundle\PhilFraudSignalsBundle;
use Phil\FraudSignalsBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The bundle in an application: the command downloads the list into the project, then the assessor reads it, counts in
 * the application's cache under its lock, and observes as the recipe does.
 */
#[CoversClass(PhilFraudSignalsBundle::class)]
#[CoversClass(FraudSignalsServices::class)]
#[CoversClass(CacheCounterStore::class)]
#[CoversClass(FetchListsCommand::class)]
#[CoversClass(ListFiles::class)]
final class FraudSignalsTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        new Filesystem()->remove($kernel->root().'/lists');
    }

    public function testTheListIsDownloadedThenTheAssessorObserves(): void
    {
        $kernel = self::$kernel;
        self::assertInstanceOf(TestKernel::class, $kernel);
        $tester = new CommandTester(new Application($kernel)->find(FetchListsCommand::NAME));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringEqualsFile($kernel->root().'/lists/ip.tor.txt', "192.0.2.0/24\n");

        $assessor = self::getContainer()->get(FraudAssessor::class);
        self::assertInstanceOf(FraudAssessor::class, $assessor);
        $order = Submission::order(ip: '192.0.2.9', billingCountry: 'CA', shippingCountry: 'US', shippingAddress: '1 Main St', cardAttempts: 5);

        $first = $assessor->assess($order);
        self::assertSame(['country.billing-shipping', 'card.attempts', 'ip.tor'], $first->signals());

        $second = $assessor->assess($order);
        self::assertSame(['country.billing-shipping', 'card.attempts', 'velocity.shipping-address', 'ip.tor'], $second->signals());
        self::assertSame(Decision::Accept, $second->decision);
        self::assertSame(Decision::Hold, $second->wouldBe);
    }
}
