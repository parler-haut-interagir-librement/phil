<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Infrastructure;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\FieldMapping;
use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Claim\ClaimKind;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Claim\JournalKind;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Domain\Model\ExpenseLine;
use Phil\ExpensesBundle\Domain\Model\JournalEntry;
use Phil\ExpensesBundle\Domain\Model\Receipt;
use Phil\ExpensesBundle\Domain\Policy\Distance;
use Phil\ExpensesBundle\Infrastructure\Doctrine\DoctrineExpenseRepository;
use Phil\ExpensesBundle\Tests\Unit\Support\Database;
use Phil\ExpensesBundle\Tests\Unit\Support\Policies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrineExpenseRepository::class)]
#[CoversClass(ExpenseClaim::class)]
#[CoversClass(ExpenseLine::class)]
#[CoversClass(Receipt::class)]
#[CoversClass(JournalEntry::class)]
final class DoctrineExpenseRepositoryTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineExpenseRepository $repository;

    private Expenses $expenses;

    protected function setUp(): void
    {
        $this->entityManager = Database::entityManager();
        $this->repository = new DoctrineExpenseRepository($this->entityManager);
        $this->expenses = new Expenses($this->repository, Policies::policy());
    }

    public function testAClaimIsStoredWithItsLinesReceiptsAndJournal(): void
    {
        $claim = $this->expenses->draft(ClaimKind::Invoice, 'ada', 'Printing', 'Print shop', Policies::at('2026-03-01'));
        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Catering', Policies::money('10.00'));
        $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Posters', Policies::money('300'));
        $this->expenses->attachReceipt($claim->id, 'ada', null, Policies::receipt('invoice.pdf'), Policies::at('2026-03-01'));
        $this->expenses->submit($claim->id, 'ada', Policies::at('2026-03-02'));

        $this->entityManager->flush();
        $this->entityManager->clear();

        $stored = $this->repository->find($claim->id);
        self::assertInstanceOf(ExpenseClaim::class, $stored);
        self::assertSame([ClaimKind::Invoice, ClaimStatus::Submitted, 31000, 'Print shop', Policies::policy()->hash], [$stored->kind, $stored->status(), $stored->total()->minorUnits, $stored->payee(), $stored->policyHash()]);
        self::assertSame([[1, 'meals', 1000, 131], [2, 'office', 30000, 0]], array_map(static fn (ExpenseLine $line): array => [$line->position, $line->category, $line->amount()->minorUnits, $line->recoverableTax()->minorUnits], $this->repository->linesOf($claim->id)));
        self::assertEquals(Policies::at('2026-03-01'), $this->repository->linesOf($claim->id)[0]->incurredOn);
        self::assertSame(['invoice.pdf'], array_map(static fn (Receipt $receipt): string => $receipt->name, $this->repository->receiptsOf($claim->id)));
        self::assertSame([1, 2], array_map(static fn (JournalEntry $entry): int => $entry->line, $this->repository->journalOf($claim->id)));
        self::assertNull($this->repository->find('nope'));
    }

    public function testWhatIsStagedIsReadAndWhatIsRemovedIsNot(): void
    {
        $claim = $this->expenses->draft(ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::at('2026-03-01'));
        $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Paper', Policies::money('5'));
        $this->expenses->addMileage($claim->id, 'ada', 'travel', Policies::at('2026-03-01'), 'Drive', Distance::read('10'));
        $this->expenses->attachReceipt($claim->id, 'ada', 1, Policies::receipt('paper.pdf'), Policies::at('2026-03-01'));

        $this->entityManager->flush();

        $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Ink', Policies::money('7'));
        $this->expenses->removeLine($claim->id, 'ada', 1);

        self::assertSame([2, 3], array_map(static fn (ExpenseLine $line): int => $line->position, $this->repository->linesOf($claim->id)));
        self::assertSame([], $this->repository->receiptsOf($claim->id));
        self::assertSame(1400, $claim->total()->minorUnits);

        $this->entityManager->flush();
        $this->entityManager->clear();
        self::assertSame([2, 3], array_map(static fn (ExpenseLine $line): int => $line->position, $this->repository->linesOf($claim->id)));
        self::assertSame(100, $this->repository->linesOf($claim->id)[0]->distance()?->tenths);
        self::assertSame(1400, $this->repository->find($claim->id)?->total()->minorUnits);
    }

    public function testAReceiptStagedAndRemovedIsNotRead(): void
    {
        $claim = $this->expenses->draft(ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::at('2026-03-01'));
        $receipt = $this->expenses->attachReceipt($claim->id, 'ada', null, Policies::receipt(), Policies::at('2026-03-01'));
        $this->expenses->detachReceipt($claim->id, 'ada', $receipt->id);

        self::assertSame([], $this->repository->receiptsOf($claim->id));
    }

    public function testTheClaimCountsTheChangesOfItsReceipts(): void
    {
        $claim = $this->expenses->draft(ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::at('2026-03-01'));
        $receipt = $this->expenses->attachReceipt($claim->id, 'ada', null, Policies::receipt(), Policies::at('2026-03-01'));
        $this->entityManager->flush();
        $this->expenses->detachReceipt($claim->id, 'ada', $receipt->id);
        $this->entityManager->flush();

        self::assertSame([[2, 2]], $this->entityManager->getConnection()->fetchAllNumeric('SELECT receipt_changes, version FROM phil_expense_claim'));
    }

    public function testTheReceiptsAreReadInTheOrderTheyWereAttached(): void
    {
        $claim = $this->expenses->draft(ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::at('2026-03-01'));
        $this->repository->addReceipt(Receipt::of('r-2', $claim->id, null, Policies::receipt('b.pdf'), Policies::at('2026-03-01')));
        $this->repository->addReceipt(Receipt::of('r-3', $claim->id, null, Policies::receipt('c.pdf'), Policies::at('2026-02-01')));
        $this->repository->addReceipt(Receipt::of('r-1', $claim->id, null, Policies::receipt('a.pdf'), Policies::at('2026-03-01')));
        $this->repository->addReceipt(Receipt::of('r-0', 'other', null, Policies::receipt('z.pdf'), Policies::at('2026-01-01')));

        self::assertSame(['r-3', 'r-1', 'r-2'], array_map(static fn (Receipt $receipt): string => $receipt->id, $this->repository->receiptsOf($claim->id)));
        $this->entityManager->flush();
        $this->entityManager->clear();
        self::assertSame(['r-3', 'r-1', 'r-2'], array_map(static fn (Receipt $receipt): string => $receipt->id, $this->repository->receiptsOf($claim->id)));
    }

    public function testTheLinesAndTheJournalAreReadInOrder(): void
    {
        $this->repository->addLine(ExpenseLine::spent('c-1', 2, 'office', Policies::at('2026-03-01'), 'B', Policies::money('1'), Policies::money('0')));
        $this->repository->addLine(ExpenseLine::spent('c-1', 1, 'office', Policies::at('2026-03-01'), 'A', Policies::money('1'), Policies::money('0')));
        $this->repository->addLine(ExpenseLine::spent('c-2', 1, 'office', Policies::at('2026-03-01'), 'Z', Policies::money('1'), Policies::money('0')));
        $this->repository->record(new JournalEntry('c-1', 2, JournalKind::Submitted, 'ada', Policies::at('2026-03-01')));
        $this->repository->record(new JournalEntry('c-1', 1, JournalKind::Drafted, 'ada', Policies::at('2026-03-01')));

        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->repository->addLine(ExpenseLine::spent('c-1', 0, 'office', Policies::at('2026-03-01'), 'Staged', Policies::money('1'), Policies::money('0')));
        $this->repository->record(new JournalEntry('c-1', 0, JournalKind::Drafted, 'ada', Policies::at('2026-03-01')));

        self::assertSame(['Staged', 'A', 'B'], array_map(static fn (ExpenseLine $line): string => $line->description, $this->repository->linesOf('c-1')));
        self::assertSame([0, 1, 2], array_map(static fn (JournalEntry $entry): int => $entry->line, $this->repository->journalOf('c-1')));
    }

    public function testTheModelsAreMapped(): void
    {
        self::assertSame($this->sorted([
            'id' => ['id', 36, false],
            'kind' => ['kind', 16, false],
            'requester' => ['requester', 255, false],
            'currency' => ['currency', 3, false],
            'createdAt' => ['created_at', null, false],
            'copiedFrom' => ['copied_from', 36, true],
            'title' => ['title', 255, false],
            'payee' => ['payee', 255, true],
            'status' => ['status', 16, false],
            'total' => ['total', null, false],
            'submittedAt' => ['submitted_at', null, true],
            'policyHash' => ['policy_hash', 64, true],
            'requiredApprovals' => ['required_approvals', null, false],
            'firstApprover' => ['first_approver', 255, true],
            'secondApprover' => ['second_approver', 255, true],
            'approvedAt' => ['approved_at', null, true],
            'decidedAt' => ['decided_at', null, true],
            'paidAt' => ['paid_at', null, true],
            'paidBy' => ['paid_by', 255, true],
            'paymentReference' => ['payment_reference', 255, true],
            'repeatMonths' => ['repeat_months', null, true],
            'repeatFrom' => ['repeat_from', null, true],
            'occurrences' => ['occurrences', null, false],
            'nextOccurrence' => ['next_occurrence', null, true],
            'lineCount' => ['line_count', null, false],
            'receiptChanges' => ['receipt_changes', null, false],
            'journalLength' => ['journal_length', null, false],
            'version' => ['version', null, false],
        ]), $this->columns(ExpenseClaim::class));
        self::assertSame($this->sorted([
            'claimId' => ['claim_id', 36, false],
            'position' => ['position', null, false],
            'category' => ['category', 64, false],
            'incurredOn' => ['incurred_on', null, false],
            'description' => ['description', 255, false],
            'amount' => ['amount', null, false],
            'currency' => ['currency', 3, false],
            'recoverableTax' => ['recoverable_tax', null, false],
            'distanceTenths' => ['distance_tenths', null, true],
        ]), $this->columns(ExpenseLine::class));
        self::assertSame($this->sorted([
            'id' => ['id', 36, false],
            'claimId' => ['claim_id', 36, false],
            'line' => ['line', null, true],
            'reference' => ['reference', 255, false],
            'name' => ['name', 255, false],
            'mediaType' => ['media_type', 32, false],
            'attachedAt' => ['attached_at', null, false],
        ]), $this->columns(Receipt::class));
        self::assertSame($this->sorted([
            'claimId' => ['claim_id', 36, false],
            'line' => ['line', null, false],
            'kind' => ['kind', 16, false],
            'actor' => ['actor', 255, false],
            'occurredAt' => ['occurred_at', null, false],
            'detail' => ['detail', 255, true],
        ]), $this->columns(JournalEntry::class));
    }

    /**
     * @param class-string $class
     *
     * @return array<string, array{string, int|null, bool}>
     */
    private function columns(string $class): array
    {
        return $this->sorted(array_map(
            static fn (FieldMapping $field): array => [$field->columnName, $field->length, true === $field->nullable],
            $this->entityManager->getClassMetadata($class)->fieldMappings,
        ));
    }

    /**
     * @param array<string, array{string, int|null, bool}> $columns
     *
     * @return array<string, array{string, int|null, bool}>
     */
    private function sorted(array $columns): array
    {
        ksort($columns);

        return $columns;
    }

    public function testARequestersClaimsAndTheClaimsOfAStatus(): void
    {
        $second = ExpenseClaim::draft('c-b', ClaimKind::Reimbursement, 'ada', 'Second', null, Policies::cad(), Policies::at('2026-03-02'));
        $first = ExpenseClaim::draft('c-a', ClaimKind::Reimbursement, 'ada', 'First', null, Policies::cad(), Policies::at('2026-03-01'));
        $tie = ExpenseClaim::draft('c-0', ClaimKind::Reimbursement, 'ada', 'Tie', null, Policies::cad(), Policies::at('2026-03-02'));
        $other = ExpenseClaim::draft('c-c', ClaimKind::Reimbursement, 'bob', 'Other', null, Policies::cad(), Policies::at('2026-03-01'));
        $submitted = ExpenseClaim::draft('c-d', ClaimKind::Reimbursement, 'bob', 'Sent', null, Policies::cad(), Policies::at('2026-02-01'));
        $submitted->submit('hash', 1, Policies::at('2026-03-01'));

        foreach ([$second, $first, $tie, $other, $submitted] as $claim) {
            $this->repository->add($claim);
        }

        $this->entityManager->flush();

        self::assertSame(['c-a', 'c-0', 'c-b'], array_map(static fn (ExpenseClaim $claim): string => $claim->id, $this->repository->ofRequester('ada')));
        self::assertSame(['c-a', 'c-c'], array_map(static fn (ExpenseClaim $claim): string => $claim->id, $this->repository->withStatus(ClaimStatus::Draft, 2)));
        self::assertSame(['c-d'], array_map(static fn (ExpenseClaim $claim): string => $claim->id, $this->repository->withStatus(ClaimStatus::Submitted, 10)));
    }

    public function testTheClaimsApprovedInAPeriod(): void
    {
        foreach (['c-1' => '2026-02-28 23:59:59', 'c-3' => '2026-03-01', 'c-2' => '2026-03-01', 'c-4' => '2026-03-31 23:59:59', 'c-5' => '2026-04-01'] as $id => $approvedAt) {
            $claim = ExpenseClaim::draft($id, ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::cad(), Policies::at('2026-01-01'));
            $claim->submit('hash', 1, Policies::at('2026-01-01'));
            $claim->approve('bob', Policies::at($approvedAt));
            $this->repository->add($claim);
        }

        $this->repository->add(ExpenseClaim::draft('c-6', ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::cad(), Policies::at('2026-03-10')));
        $this->entityManager->flush();

        self::assertSame(['c-2', 'c-3', 'c-4'], array_map(static fn (ExpenseClaim $claim): string => $claim->id, $this->repository->approvedBetween(Policies::at('2026-03-01'), Policies::at('2026-04-01'))));
    }

    public function testTheClaimsDueToRepeat(): void
    {
        foreach (['c-1' => '2026-01-01', 'c-3' => '2026-01-15', 'c-2' => '2026-01-15', 'c-4' => '2026-01-16'] as $id => $from) {
            $claim = ExpenseClaim::draft($id, ClaimKind::Reimbursement, 'ada', 'Rent', null, Policies::cad(), Policies::at('2026-01-01'));
            $claim->repeat('ada', 1, Policies::at($from));
            $this->repository->add($claim);
        }

        $this->repository->add(ExpenseClaim::draft('c-5', ClaimKind::Reimbursement, 'ada', 'Once', null, Policies::cad(), Policies::at('2026-01-01')));
        $this->entityManager->flush();

        self::assertSame(['c-1', 'c-2', 'c-3'], array_map(static fn (ExpenseClaim $claim): string => $claim->id, $this->repository->dueToRepeat(Policies::at('2026-02-15'), 10)));
        self::assertSame(['c-1', 'c-2'], array_map(static fn (ExpenseClaim $claim): string => $claim->id, $this->repository->dueToRepeat(Policies::at('2026-02-15'), 2)));
    }
}
