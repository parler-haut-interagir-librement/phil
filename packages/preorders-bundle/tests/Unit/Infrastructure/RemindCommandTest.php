<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\Deposit;
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Infrastructure\Console\RemindCommand;
use Phil\PreordersBundle\Infrastructure\Memory\InMemoryPreorderStore;
use Phil\PreordersBundle\Tests\Fixtures\DirectUnitOfWork;
use Phil\PreordersBundle\Tests\Fixtures\Orders;
use Phil\PreordersBundle\Tests\Fixtures\RecordingBilling;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(RemindCommand::class)]
final class RemindCommandTest extends TestCase
{
    private MockClock $clock;

    private Preorders $preorders;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-01 10:00:00');
        $this->preorders = new Preorders(new InMemoryPreorderStore(), new RecordingBilling(), new DirectUnitOfWork(), $this->clock);
        $this->preorders->announce('deck', new DateTimeImmutable('2027-03-01'), new DateTimeImmutable('2027-02-01'));

        foreach (['1', '2', '3'] as $number) {
            $this->preorders->place(Orders::placed($number), 'deck', Deposit::none());
        }
    }

    public function testItRemindsEveryBatchOnce(): void
    {
        $tester = $this->tester();
        $this->clock->modify('2027-01-20');

        self::assertSame(Command::SUCCESS, $tester->execute(['release' => 'deck', '--batch' => '2']));
        self::assertSame('Release "deck": 3 buyers reminded.', trim($tester->getDisplay()));
        self::assertEquals($this->clock->now(), $this->preorders->find('3')?->remindedAt());

        self::assertSame(Command::SUCCESS, $tester->execute(['release' => 'deck']));
        self::assertSame('Release "deck": 0 buyers reminded.', trim($tester->getDisplay()));
    }

    public function testARefusalFails(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['release' => '<none>']));
        self::assertSame('No release "<none>" is announced.', trim($tester->getDisplay()));
        self::assertSame(Command::FAILURE, $tester->execute(['release' => 'deck', '--batch' => '0']));
    }

    private function tester(): CommandTester
    {
        $application = new Application();
        $application->addCommand(new RemindCommand($this->preorders));

        return new CommandTester($application->find('phil:preorders:remind'));
    }
}
