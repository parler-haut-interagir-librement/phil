<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Infrastructure;

use DateInterval;
use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Event\ReleaseNoticeDue;
use Phil\PreordersBundle\Domain\PreorderState;
use Phil\PreordersBundle\Infrastructure\Console\ReleaseCommand;
use Phil\PreordersBundle\Infrastructure\Memory\InMemoryPreorderStore;
use Phil\PreordersBundle\Tests\Fixtures\DirectUnitOfWork;
use Phil\PreordersBundle\Tests\Fixtures\Orders;
use Phil\PreordersBundle\Tests\Fixtures\RecordingBilling;
use Phil\PreordersBundle\Tests\Fixtures\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ReleaseCommand::class)]
final class ReleaseCommandTest extends TestCase
{
    private Preorders $preorders;

    private RecordingBilling $billing;

    protected function setUp(): void
    {
        $dispatcher = new RecordingDispatcher();
        $this->billing = new RecordingBilling();
        $this->preorders = new Preorders(new InMemoryPreorderStore(), $this->billing, new DirectUnitOfWork(), new MockClock('2026-12-01 10:00:00'), $dispatcher, new DateInterval('PT0S'));
        $dispatcher->listener = function (object $event): void {
            if ($event instanceof ReleaseNoticeDue) {
                $this->preorders->confirmNotice($event->orderNumber);
            }
        };
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01'));

        foreach (['1', '2', '3'] as $number) {
            $this->preorders->place(Orders::placed($number), 'deck', Deposit::none());
        }
    }

    public function testItBillsEveryBatch(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['release' => 'deck', '--batch' => '2']));
        self::assertSame('Release "deck" out: 6 pre-orders told, billed or lapsed.', trim($tester->getDisplay()));
        self::assertSame(PreorderState::Billed, $this->preorders->find('3')?->state());
    }

    public function testItGivesUpARelease(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['release' => 'deck', '--cancel' => true]));
        self::assertSame('Release "deck" given up: 3 pre-orders cancelled or told again.', trim($tester->getDisplay()));
    }

    public function testItListsWhatFailedOnceTheOthersAreBilled(): void
    {
        $this->billing->failures = ['1' => new RuntimeException('<down>'), '3' => new RuntimeException('Refused.')];
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['release' => 'deck', '--batch' => '1']));
        self::assertSame([
            'Release "deck" out: 4 pre-orders told, billed or lapsed.',
            'Pre-order "1" failed: <down>',
            'Pre-order "3" failed: Refused.',
        ], explode("\n", trim($tester->getDisplay(true))));
        self::assertSame(PreorderState::Billed, $this->preorders->find('2')?->state());
    }

    public function testItListsTheCancellationsThatFailed(): void
    {
        $this->billing->failures = ['1' => new RuntimeException('Refused.')];
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['release' => 'deck', '--cancel' => true]));
        self::assertStringContainsString('2 pre-orders cancelled', $tester->getDisplay());
        self::assertStringContainsString('Pre-order "1" failed: Refused.', $tester->getDisplay());
    }

    public function testARefusalFails(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['release' => '<none>']));
        self::assertSame('No release "<none>" is announced.', trim($tester->getDisplay()));
        self::assertSame(Command::FAILURE, $tester->execute(['release' => 'deck', '--batch' => '0']));
        self::assertSame(PreorderState::Open, $this->preorders->find('1')?->state());
    }

    private function tester(): CommandTester
    {
        $application = new Application();
        $application->addCommand(new ReleaseCommand($this->preorders));

        return new CommandTester($application->find('phil:preorders:release'));
    }
}
