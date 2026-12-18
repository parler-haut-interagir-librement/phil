<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Functional;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Claim\ClaimKind;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Claim\ReceiptFile;
use Phil\ExpensesBundle\Domain\Claim\Subtotal;
use Phil\ExpensesBundle\Domain\Policy\Distance;
use Phil\ExpensesBundle\PhilExpensesBundle;
use Phil\ExpensesBundle\Tests\Functional\App\RecordingListener;
use Phil\ExpensesBundle\Tests\Functional\App\TestKernel;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The bundle in an application: a claim written, submitted, approved by another person, paid and published, stored by
 * Doctrine, with the events an application books it from; the daily command runs.
 */
#[CoversClass(PhilExpensesBundle::class)]
final class ExpenseFlowTest extends KernelTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAClaimIsSubmittedApprovedPaidAndPublished(): void
    {
        $kernel = self::bootKernel();
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $listener = self::getContainer()->get(RecordingListener::class);
        self::assertInstanceOf(RecordingListener::class, $listener);
        $expenses = self::getContainer()->get(Expenses::class);
        self::assertInstanceOf(Expenses::class, $expenses);
        $now = new DateTimeImmutable('2026-03-10');
        $cad = Currency::of('CAD');

        $claim = $expenses->draft(ClaimKind::Reimbursement, 'user-ada', 'Conference', null, $now);
        $expenses->addLine($claim->id, 'user-ada', 'meals', $now, 'Dinner', Money::ofDecimal('40.00', $cad));
        $expenses->attachReceipt($claim->id, 'user-ada', 1, new ReceiptFile('receipts/1.jpeg', 'dinner.jpeg', 'image/jpeg'), $now);
        $expenses->addMileage($claim->id, 'user-ada', 'travel', $now, 'To the venue', Distance::read('120'));
        $expenses->submit($claim->id, 'user-ada', $now);

        $entityManager->flush();
        $entityManager->clear();

        $expenses->approve($claim->id, 'user-bob', $now);
        $expenses->pay($claim->id, 'user-cy', 'Transfer 7', $now);

        $entityManager->flush();
        $entityManager->clear();

        self::assertSame([$claim->id], $listener->submitted);
        self::assertSame(['5100', '5200'], array_map(static fn (Subtotal $subtotal): string => $subtotal->code, $listener->approved[0]->byAccount));
        self::assertSame(ClaimStatus::Paid, $expenses->get($claim->id)->status());
        $ledger = $expenses->publicLedger(new DateTimeImmutable('2026-03-01'), new DateTimeImmutable('2026-04-01'));
        self::assertSame('124.00', $ledger[0]->total->toDecimal());

        $application = new Application($kernel);
        $tester = new CommandTester($application->find('phil:expenses:repeat'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('0 repeating claims drafted.', $tester->getDisplay());
    }
}
