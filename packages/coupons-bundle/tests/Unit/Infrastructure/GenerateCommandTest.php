<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Infrastructure\Console\GenerateCommand;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(GenerateCommand::class)]
final class GenerateCommandTest extends TestCase
{
    private InMemoryCouponStore $store;

    private CommandTester $tester;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->store->addOffer(Offer::percentage('partners', 10));

        $application = new Application();
        $application->addCommand(new GenerateCommand(new Batches($this->store, new MockClock(Shop::NOW))));

        $this->tester = new CommandTester($application->find('phil:coupons:generate'));
    }

    public function testTheCodesAreWrittenOnePerLine(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['offer' => 'partners', 'count' => '3', '--prefix' => 'pa', '--length' => '6', '--max-uses' => '2', '--ends-at' => '2026-12-31T23:59:59-05:00', '--label' => 'Partner A'], ['capture_stderr_separately' => true]));

        $lines = explode("\n", trim($this->tester->getDisplay()));
        self::assertCount(3, $lines);

        foreach ($lines as $line) {
            self::assertMatchesRegularExpression('/^PA[ACDEFGHJKMNPQRTUVWXY34679]{6}$/D', $line);
            $coupon = $this->store->find(Code::of($line));
            self::assertSame(2, $coupon?->terms->maxUses);
            self::assertSame('Partner A', $coupon->terms->label);
            self::assertEquals(Shop::at('2027-01-01 04:59:59 UTC'), $coupon->terms->endsAt);
        }

        self::assertSame("3 codes for the offer partners; the format allows 244140625 distinct codes.\n", $this->tester->getErrorOutput());
    }

    public function testTheDefaults(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['offer' => 'partners', 'count' => '1'], ['capture_stderr_separately' => true]));

        $code = trim($this->tester->getDisplay());
        self::assertSame(8, \strlen($code));
        $coupon = $this->store->find(Code::of($code));
        self::assertSame(1, $coupon?->terms->maxUses);
        self::assertNull($coupon->terms->endsAt);
        self::assertNull($coupon->terms->label);
    }

    public function testNoLimitOfUses(): void
    {
        $this->tester->execute(['offer' => 'partners', 'count' => '1', '--max-uses' => '0'], ['capture_stderr_separately' => true]);

        self::assertNull($this->store->find(Code::of(trim($this->tester->getDisplay())))?->terms->maxUses);
    }

    public function testARefusalIsWrittenOnTheErrorOutput(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(['offer' => 'winter', 'count' => '1'], ['capture_stderr_separately' => true]));

        self::assertSame('', $this->tester->getDisplay());
        self::assertSame("No offer is named winter.\n", $this->tester->getErrorOutput());
    }

    public function testARefusalIsNeverReadAsTags(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(['offer' => '<info>x</info>', 'count' => '1'], ['capture_stderr_separately' => true]));

        self::assertSame("No offer is named <info>x</info>.\n", $this->tester->getErrorOutput());
    }

    public function testADateThatCannotBeIsRefused(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(['offer' => 'partners', 'count' => '1', '--ends-at' => 'someday'], ['capture_stderr_separately' => true]));

        self::assertSame("\"someday\" is not a date.\n", $this->tester->getErrorOutput());
    }

    public function testAnOutputWithoutErrorOutputGetsEverything(): void
    {
        $output = new BufferedOutput(decorated: true);
        $command = new GenerateCommand(new Batches($this->store, new MockClock(Shop::NOW)));

        self::assertSame(Command::FAILURE, $command($output, 'winter', 1));
        self::assertSame("\e[37;41mNo offer is named winter.\e[39;49m\n", $output->fetch());
    }
}
