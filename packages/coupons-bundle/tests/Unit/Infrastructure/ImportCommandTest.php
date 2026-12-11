<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CouponsBundle\Application\Imports;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Infrastructure\Console\ImportCommand;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ImportCommand::class)]
final class ImportCommandTest extends TestCase
{
    private InMemoryCouponStore $store;

    private CommandTester $tester;

    private string $path;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->store->addOffer(Offer::percentage('partners', 10));

        $path = tempnam(sys_get_temp_dir(), 'coupons');
        $this->path = false === $path ? self::fail('No temporary file.') : $path;

        $application = new Application();
        $application->addCommand(new ImportCommand(new Imports($this->store, new MockClock(Shop::NOW))));

        $this->tester = new CommandTester($application->find('phil:coupons:import'));
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testTheCodesOfTheFileAreImported(): void
    {
        file_put_contents($this->path, "code;max_uses;label\nABCD2345;2;\nEFGH2345;;Own\n");

        self::assertSame(Command::SUCCESS, $this->tester->execute(['offer' => 'partners', 'file' => $this->path, '--delimiter' => ';', '--label' => 'Partner A'], ['capture_stderr_separately' => true]));
        self::assertSame("2 codes imported for the offer partners.\n", $this->tester->getDisplay());
        self::assertSame(2, $this->store->find(Code::of('ABCD2345'))?->terms->maxUses);
        self::assertSame('Partner A', $this->store->find(Code::of('ABCD2345'))->terms->label);
        self::assertSame('Own', $this->store->find(Code::of('EFGH2345'))?->terms->label);
    }

    public function testATabIsWrittenAsItIsTyped(): void
    {
        file_put_contents($this->path, "code\tlabel\nABCD2345\tA\n");

        self::assertSame(Command::SUCCESS, $this->tester->execute(['offer' => 'partners', 'file' => $this->path, '--delimiter' => '\t']));
        self::assertSame('A', $this->store->find(Code::of('ABCD2345'))?->terms->label);
    }

    public function testATrialAddsNothing(): void
    {
        file_put_contents($this->path, "code\nABCD2345\n");

        self::assertSame(Command::SUCCESS, $this->tester->execute(['offer' => 'partners', 'file' => $this->path, '--dry-run' => true]));
        self::assertSame("1 codes for the offer partners can be imported; none was added.\n", $this->tester->getDisplay());
        self::assertNull($this->store->find(Code::of('ABCD2345')));
    }

    public function testARefusalIsWrittenToTheErrorOutputEscaped(): void
    {
        file_put_contents($this->path, "code\nABCD2345\n");

        self::assertSame(Command::FAILURE, $this->tester->execute(['offer' => '<partners>', 'file' => $this->path], ['capture_stderr_separately' => true, 'decorated' => true]));
        self::assertSame('', $this->tester->getDisplay());
        self::assertStringContainsString('No offer is named <partners>.', $this->tester->getErrorOutput());
    }

    public function testARefusalWithoutAnErrorOutputGoesToTheOutput(): void
    {
        $output = new BufferedOutput();

        self::assertSame(Command::FAILURE, new ImportCommand(new Imports($this->store, new MockClock(Shop::NOW)))($output, 'partners', '/nowhere/codes.csv'));
        self::assertSame("The file /nowhere/codes.csv cannot be read.\n", $output->fetch());
    }
}
