<?php

declare(strict_types=1);

namespace Phil\InvoicingBundle\Tests\Unit\Infrastructure;

use Phil\InvoicingBundle\Application\InvoiceDesk;
use Phil\InvoicingBundle\Domain\ValueObject\Customer;
use Phil\InvoicingBundle\Domain\ValueObject\InvoiceLine;
use Phil\InvoicingBundle\Domain\ValueObject\PaymentTerms;
use Phil\InvoicingBundle\Domain\ValueObject\ReminderPolicy;
use Phil\InvoicingBundle\Infrastructure\Console\RemindCommand;
use Phil\InvoicingBundle\Infrastructure\Memory\ImmediateTransactions;
use Phil\InvoicingBundle\Infrastructure\Memory\InMemoryInvoiceRepository;
use Phil\InvoicingBundle\Infrastructure\Memory\SequentialInvoiceNumbers;
use Phil\InvoicingBundle\Tests\Fixture\RecordingSender;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(RemindCommand::class)]
final class RemindCommandTest extends TestCase
{
    public function testTheRunIsReported(): void
    {
        $tester = $this->tester(['INV-00000002']);

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertSame("INV-00000002 not reminded: The mail server is down.\n1 reminded, 1 failed.\n", $tester->getDisplay());
    }

    public function testARunWithoutFailureSucceeds(): void
    {
        $tester = $this->tester([]);

        self::assertSame(Command::SUCCESS, $tester->execute(['--limit' => '1']));
        self::assertSame("1 reminded, 0 failed.\n", $tester->getDisplay());
    }

    public function testALimitBelowOneIsRefused(): void
    {
        $tester = $this->tester([]);

        self::assertSame(Command::INVALID, $tester->execute(['--limit' => '0']));
        self::assertSame("The limit is 1 or more.\n", $tester->getDisplay());
    }

    /**
     * @param list<string> $failing
     */
    private function tester(array $failing): CommandTester
    {
        $clock = new MockClock('2026-11-01');
        $desk = new InvoiceDesk(new InMemoryInvoiceRepository(), new SequentialInvoiceNumbers(), new ImmediateTransactions(), $clock, PaymentTerms::net(30), ReminderPolicy::of(), new RecordingSender($failing));

        for ($i = 0; $i < 2; ++$i) {
            $id = $desk->draft(Customer::of('C-1', 'Ann'), Currency::of('CAD'))->id;
            $desk->addLine($id, InvoiceLine::of('Thing', 1, Money::of(100, Currency::of('CAD'))));
            $desk->issue($id);
        }

        $clock->modify('2027-01-01');
        $application = new Application();
        $application->addCommand(new RemindCommand($desk));

        return new CommandTester($application->find('phil:invoicing:remind'));
    }
}
