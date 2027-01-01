<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Application\Distributions;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Infrastructure\Console\SendCommand;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponDeliveries;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\RecordingSender;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SendCommand::class)]
final class SendCommandTest extends TestCase
{
    private InMemoryCouponStore $store;

    private InMemoryCouponDeliveries $deliveries;

    private RecordingSender $sender;

    private CommandTester $tester;

    private string $path;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->store->addOffer(Offer::percentage('members', 10));

        $this->deliveries = new InMemoryCouponDeliveries();
        $this->sender = new RecordingSender();
        $path = tempnam(sys_get_temp_dir(), 'coupons');
        $this->path = false === $path ? self::fail('No temporary file.') : $path;

        $application = new Application();
        $application->addCommand(new SendCommand($this->distributions()));

        $this->tester = new CommandTester($application->find('phil:coupons:send'));
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testEachPersonOfTheFileGetsACodeNeverPrinted(): void
    {
        file_put_contents($this->path, " member-1 \n\nmember-2\n");

        self::assertSame(Command::SUCCESS, $this->tester->execute(['campaign' => 'winter', 'offer' => 'members', 'recipients' => $this->path, '--prefix' => 'hi', '--length' => '6', '--max-uses' => '2', '--ends-at' => '2026-12-31T23:59:59-05:00', '--label' => 'Winter']));
        self::assertSame("2 codes of the offer members sent for the campaign winter.\n", $this->tester->getDisplay());
        self::assertSame(['member-1', 'member-2'], array_column($this->sender->sent, 0));

        foreach ($this->sender->sent as [$recipient, $code]) {
            self::assertStringNotContainsString($code, $this->tester->getDisplay());
            self::assertMatchesRegularExpression('/^HI[ACDEFGHJKMNPQRTUVWXY34679]{6}$/D', $code);
            $coupon = $this->store->find(Code::of($code));
            self::assertSame($recipient, $coupon?->terms->customer);
            self::assertSame(2, $coupon->terms->maxUses);
            self::assertSame('Winter', $coupon->terms->label);
            self::assertEquals(Shop::at('2027-01-01 04:59:59 UTC'), $coupon->terms->endsAt);
        }
    }

    public function testTheCodesAlreadySentAreLeftAloneUnlessAskedFor(): void
    {
        $arguments = ['campaign' => 'winter', 'offer' => 'members', 'recipients' => $this->path];
        file_put_contents($this->path, "member-1\n");
        $this->tester->execute($arguments);
        file_put_contents($this->path, "member-1\nmember-2\nmember-2\n");

        self::assertSame(Command::SUCCESS, $this->tester->execute($arguments));
        self::assertSame("1 codes of the offer members sent for the campaign winter.\n1 already sent before were left alone; --resend sends them again.\n", $this->tester->getDisplay());
        self::assertSame(['member-1', 'member-2'], array_column($this->sender->sent, 0));

        self::assertSame(Command::SUCCESS, $this->tester->execute([...$arguments, '--resend' => true]));
        self::assertSame("2 codes of the offer members sent for the campaign winter.\n", $this->tester->getDisplay());
        self::assertSame(['member-1', 'member-2', 'member-1', 'member-2'], array_column($this->sender->sent, 0));
    }

    public function testTheDefaults(): void
    {
        file_put_contents($this->path, "member-1\n");

        self::assertSame(Command::SUCCESS, $this->tester->execute(['campaign' => 'winter', 'offer' => 'members', 'recipients' => $this->path]));

        $coupon = $this->store->find(Code::of($this->sender->sent[0][1]));
        self::assertNotNull($coupon);
        self::assertSame(10, \strlen($coupon->code->value));
        self::assertSame(1, $coupon->terms->maxUses);
        self::assertSame('member-1', $coupon->terms->customer);
        self::assertNull($coupon->terms->endsAt);
        self::assertNull($coupon->terms->label);
    }

    public function testSharedCodesWithoutLimit(): void
    {
        file_put_contents($this->path, "member-1\n");

        self::assertSame(Command::SUCCESS, $this->tester->execute(['campaign' => 'winter', 'offer' => 'members', 'recipients' => $this->path, '--max-uses' => '0', '--shared' => true]));

        $coupon = $this->store->find(Code::of($this->sender->sent[0][1]));
        self::assertNotNull($coupon);
        self::assertNull($coupon->terms->maxUses);
        self::assertNull($coupon->terms->customer);
    }

    public function testARefusalIsWrittenToTheErrorOutputEscaped(): void
    {
        file_put_contents($this->path, "member-1\n");

        self::assertSame(Command::FAILURE, $this->tester->execute(['campaign' => 'winter', 'offer' => '<members>', 'recipients' => $this->path], ['capture_stderr_separately' => true, 'decorated' => true]));
        self::assertSame('', $this->tester->getDisplay());
        self::assertStringContainsString('No offer is named <members>.', $this->tester->getErrorOutput());
    }

    public function testADateThatIsNotOneIsRefused(): void
    {
        file_put_contents($this->path, "member-1\n");

        self::assertSame(Command::FAILURE, $this->tester->execute(['campaign' => 'winter', 'offer' => 'members', 'recipients' => $this->path, '--ends-at' => 'soonish'], ['capture_stderr_separately' => true]));
        self::assertSame("\"soonish\" is not a date.\n", $this->tester->getErrorOutput());
        self::assertSame([], $this->sender->sent);
    }

    public function testAFileThatCannotBeReadIsRefused(): void
    {
        $output = new BufferedOutput();

        self::assertSame(Command::FAILURE, new SendCommand($this->distributions())($output, 'winter', 'members', sys_get_temp_dir()));
        self::assertSame(\sprintf("The file %s cannot be read.\n", sys_get_temp_dir()), $output->fetch());
    }

    private function distributions(): Distributions
    {
        return new Distributions($this->store, new Batches($this->store, new MockClock(Shop::NOW)), $this->sender, $this->deliveries);
    }
}
