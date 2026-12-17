<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Infrastructure;

use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Claim\ClaimKind;
use Phil\ExpensesBundle\Domain\Policy\Distance;
use Phil\ExpensesBundle\Infrastructure\Console\RepeatCommand;
use Phil\ExpensesBundle\Infrastructure\Doctrine\DoctrineExpenseRepository;
use Phil\ExpensesBundle\Infrastructure\Privacy\ExpensePrivacy;
use Phil\ExpensesBundle\Tests\Unit\Support\Database;
use Phil\ExpensesBundle\Tests\Unit\Support\InMemoryExpenses;
use Phil\ExpensesBundle\Tests\Unit\Support\Policies;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

#[CoversClass(RepeatCommand::class)]
#[CoversClass(ExpensePrivacy::class)]
final class AdaptersTest extends TestCase
{
    public function testTheCommandDraftsTheDueRepetitionsInBatchesAndFlushes(): void
    {
        $entityManager = Database::entityManager();
        $repository = new DoctrineExpenseRepository($entityManager);
        $expenses = new Expenses($repository, Policies::policy());

        for ($rent = 0; $rent < 3; ++$rent) {
            $claim = $expenses->draft(ClaimKind::Reimbursement, 'ada', 'Rent', null, Policies::at('2026-01-01'));
            $expenses->repeat($claim->id, 'ada', 1, Policies::at('2026-01-01'));
        }

        $entityManager->flush();
        $command = new RepeatCommand($expenses, new MockClock(Policies::at('2026-02-01')), $entityManager, 2);
        $output = new BufferedOutput();

        self::assertSame(Command::SUCCESS, $command(new SymfonyStyle(new ArrayInput([]), $output)));
        self::assertStringContainsString('2 repeating claims drafted.', $output->fetch());

        $entityManager->clear();
        self::assertCount(5, $repository->ofRequester('ada'));
    }

    public function testTheAccessRequestHoldsThePersonsClaims(): void
    {
        $repository = new InMemoryExpenses();
        $expenses = new Expenses($repository, Policies::policy());
        $claim = $expenses->draft(ClaimKind::Reimbursement, 'user-ada', 'Trip', null, Policies::at('2026-03-01T10:00:00'));
        $expenses->addLine($claim->id, 'user-ada', 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('30.00'));
        $expenses->addMileage($claim->id, 'user-ada', 'travel', Policies::at('2026-03-02'), 'Drive', Distance::read('12.5'));
        $expenses->attachReceipt($claim->id, 'user-ada', 1, Policies::receipt('lunch.jpeg'), Policies::at('2026-03-01T11:00:00'));
        $expenses->submit($claim->id, 'user-ada', Policies::at('2026-03-02'));
        $expenses->approve($claim->id, 'user-bob', Policies::at('2026-03-03'));
        $expenses->pay($claim->id, 'user-cy', 'T-1', Policies::at('2026-03-04'));
        $expenses->draft(ClaimKind::Reimbursement, 'user-bob', 'Other', null, Policies::at('2026-03-01'));

        $draft = $expenses->draft(ClaimKind::Invoice, 'user-ada', 'Printing', 'Print shop', Policies::at('2026-03-05'));

        $privacy = new ExpensePrivacy($repository);

        self::assertSame('expenses', $privacy->module()->value);
        self::assertSame(['claims' => [[
            'claim' => $claim->id,
            'kind' => 'reimbursement',
            'title' => 'Trip',
            'payee' => null,
            'status' => 'paid',
            'total' => '38.75',
            'currency' => 'CAD',
            'created_at' => '2026-03-01T10:00:00+00:00',
            'submitted_at' => '2026-03-02T00:00:00+00:00',
            'paid_at' => '2026-03-04T00:00:00+00:00',
            'lines' => [
                ['category' => 'meals', 'incurred_on' => '2026-03-01', 'description' => 'Lunch', 'amount' => '30.00', 'distance' => null],
                ['category' => 'travel', 'incurred_on' => '2026-03-02', 'description' => 'Drive', 'amount' => '8.75', 'distance' => '12.5'],
            ],
            'receipts' => [['name' => 'lunch.jpeg', 'media_type' => 'application/pdf', 'attached_at' => '2026-03-01T11:00:00+00:00']],
        ], [
            'claim' => $draft->id,
            'kind' => 'invoice',
            'title' => 'Printing',
            'payee' => 'Print shop',
            'status' => 'draft',
            'total' => '0.00',
            'currency' => 'CAD',
            'created_at' => '2026-03-05T00:00:00+00:00',
            'submitted_at' => null,
            'paid_at' => null,
            'lines' => [],
            'receipts' => [],
        ]]], $privacy->export(DataSubject::fromString('user-ada')));
        self::assertSame([], $privacy->export(DataSubject::fromString('user-cy')));
    }
}
