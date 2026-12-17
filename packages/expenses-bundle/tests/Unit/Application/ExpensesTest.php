<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Application;

use Phil\ExpensesBundle\Application\Expenses;
use Phil\ExpensesBundle\Domain\Claim\ClaimKind;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Claim\JournalKind;
use Phil\ExpensesBundle\Domain\Claim\Subtotal;
use Phil\ExpensesBundle\Domain\Event\ApprovalRecorded;
use Phil\ExpensesBundle\Domain\Event\ExpenseApproved;
use Phil\ExpensesBundle\Domain\Event\ExpensePaid;
use Phil\ExpensesBundle\Domain\Event\ExpenseRejected;
use Phil\ExpensesBundle\Domain\Event\ExpenseReturned;
use Phil\ExpensesBundle\Domain\Event\ExpenseSubmitted;
use Phil\ExpensesBundle\Domain\Event\ExpenseWithdrawn;
use Phil\ExpensesBundle\Domain\Event\RepeatDrafted;
use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Domain\Model\ExpenseLine;
use Phil\ExpensesBundle\Domain\Model\JournalEntry;
use Phil\ExpensesBundle\Domain\Model\Receipt;
use Phil\ExpensesBundle\Domain\Policy\Category;
use Phil\ExpensesBundle\Domain\Policy\Distance;
use Phil\ExpensesBundle\Domain\Policy\ExpensePolicy;
use Phil\ExpensesBundle\Domain\Policy\PolicyViolation;
use Phil\ExpensesBundle\Domain\Policy\ViolationKind;
use Phil\ExpensesBundle\Tests\Unit\Support\InMemoryExpenses;
use Phil\ExpensesBundle\Tests\Unit\Support\Policies;
use Phil\ExpensesBundle\Tests\Unit\Support\RecordingDispatcher;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Expenses::class)]
final class ExpensesTest extends TestCase
{
    private InMemoryExpenses $claims;

    private RecordingDispatcher $dispatcher;

    private Expenses $expenses;

    protected function setUp(): void
    {
        $this->claims = new InMemoryExpenses();
        $this->dispatcher = new RecordingDispatcher();
        $this->expenses = new Expenses($this->claims, Policies::policy(), $this->dispatcher);
    }

    public function testThePolicyIsShown(): void
    {
        self::assertSame(Policies::TEXT, $this->expenses->policy()->text);
    }

    public function testADraftIsStoredAndJournalled(): void
    {
        $claim = $this->expenses->draft(ClaimKind::Reimbursement, 'ada', 'Trip to Québec', null, Policies::at('2026-03-01'));

        self::assertSame($claim, $this->expenses->get($claim->id));
        self::assertSame(36, \strlen($claim->id));
        self::assertSame('CAD', $claim->currency);
        self::assertSame([[JournalKind::Drafted, 'ada', 1, null]], $this->journal($claim));
    }

    public function testADraftIsDescribedAgain(): void
    {
        $claim = $this->expenses->draft(ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::at('2026-03-01'));

        self::assertSame('Trip to Québec', $this->expenses->describe($claim->id, 'ada', 'Trip to Québec', null)->title());
    }

    public function testAnUnknownClaimIsRefused(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('No expense claim is known as "nope".');

        $this->expenses->get('nope');
    }

    public function testLinesAddUpWithTheirRecoverableTaxes(): void
    {
        $claim = $this->draft();
        $lunch = $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('10.00'));
        $drive = $this->expenses->addMileage($claim->id, 'ada', 'travel', Policies::at('2026-03-02'), 'Drive', Distance::read('12.5'));

        self::assertSame([1, 131], [$lunch->position, $lunch->recoverableTax()->minorUnits]);
        self::assertSame([2, 875, 125], [$drive->position, $drive->amount()->minorUnits, $drive->distance()?->tenths]);
        self::assertSame(1875, $claim->total()->minorUnits);
        self::assertSame([$lunch, $drive], $this->expenses->lines($claim->id));
    }

    public function testALineIsInThePolicysCurrency(): void
    {
        $claim = $this->draft();

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The amount is invalid: it is in CAD.');

        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Lunch', Money::ofDecimal('10', Currency::of('USD')));
    }

    public function testALineIsInACategoryOfThePolicy(): void
    {
        $claim = $this->draft();

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('No expense category is known as "gifts".');

        $this->expenses->addLine($claim->id, 'ada', 'gifts', Policies::at('2026-03-01'), 'Flowers', Policies::money('10'));
    }

    public function testMileageIsInACategoryOfThePolicy(): void
    {
        $claim = $this->draft();

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('No expense category is known as "gifts".');

        $this->expenses->addMileage($claim->id, 'ada', 'gifts', Policies::at('2026-03-01'), 'Drive', Distance::read('1'));
    }

    public function testAnInvoiceHoldsNoMileage(): void
    {
        $claim = $this->expenses->draft(ClaimKind::Invoice, 'ada', 'Printing', 'Print shop', Policies::at('2026-03-01'));

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('An invoice holds no mileage');

        $this->expenses->addMileage($claim->id, 'ada', 'travel', Policies::at('2026-03-01'), 'Drive', Distance::read('1'));
    }

    public function testWithoutARateThereIsNoMileage(): void
    {
        $expenses = new Expenses($this->claims, new ExpensePolicy(Policies::cad(), 'Text', [new Category('travel', 'Travel')]));
        $claim = $expenses->draft(ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::at('2026-03-01'));

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('An invoice holds no mileage');

        $expenses->addMileage($claim->id, 'ada', 'travel', Policies::at('2026-03-01'), 'Drive', Distance::read('1'));
    }

    public function testOnlyTheRequesterAddsALine(): void
    {
        $claim = $this->draft();

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('Only the requester');

        $this->expenses->addLine($claim->id, 'bob', 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('10'));
    }

    public function testASubmittedClaimTakesNoLine(): void
    {
        $claim = $this->submitted();

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('is submitted and cannot be changed');

        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('10'));
    }

    public function testALineIsRemovedWithItsReceiptsAndThePositionsAreNotReused(): void
    {
        $claim = $this->draft();
        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('30'));
        $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Paper', Policies::money('5'));
        $this->expenses->attachReceipt($claim->id, 'ada', 1, Policies::receipt('lunch.pdf'), Policies::at('2026-03-01'));

        $paper = $this->expenses->attachReceipt($claim->id, 'ada', 2, Policies::receipt('paper.pdf'), Policies::at('2026-03-01'));

        self::assertSame($claim, $this->expenses->removeLine($claim->id, 'ada', 1));
        self::assertSame([$paper], $this->expenses->receipts($claim->id));
        self::assertSame(500, $claim->total()->minorUnits);

        $added = $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Ink', Policies::money('7'));
        self::assertSame(3, $added->position);
        self::assertSame([2, 3], array_map(static fn (ExpenseLine $line): int => $line->position, $this->expenses->lines($claim->id)));
    }

    public function testAnUnknownLineIsRefused(): void
    {
        $claim = $this->draft();
        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('30'));

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The expense claim %s has no line 2.', $claim->id));

        $this->expenses->removeLine($claim->id, 'ada', 2);
    }

    public function testAReceiptIsAttachedToAnExistingLine(): void
    {
        $claim = $this->draft();

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('has no line 1');

        $this->expenses->attachReceipt($claim->id, 'ada', 1, Policies::receipt(), Policies::at('2026-03-01'));
    }

    public function testAReceiptIsAttachedAndDetached(): void
    {
        $claim = $this->draft();
        $receipt = $this->expenses->attachReceipt($claim->id, 'ada', null, Policies::receipt(), Policies::at('2026-03-01'));
        $kept = $this->expenses->attachReceipt($claim->id, 'ada', null, Policies::receipt('other.pdf'), Policies::at('2026-03-01'));

        self::assertSame([null, 36, $claim->id], [$receipt->line, \strlen($receipt->id), $receipt->claimId]);
        self::assertNotSame($receipt->id, $kept->id);
        self::assertSame($claim, $this->expenses->detachReceipt($claim->id, 'ada', $receipt->id));
        self::assertSame([$kept], $this->expenses->receipts($claim->id));

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The expense claim %s has no receipt %s.', $claim->id, $receipt->id));

        $this->expenses->detachReceipt($claim->id, 'ada', $receipt->id);
    }

    public function testOnlyTheRequesterDetachesAReceipt(): void
    {
        $claim = $this->draft();
        $receipt = $this->expenses->attachReceipt($claim->id, 'ada', null, Policies::receipt(), Policies::at('2026-03-01'));

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('Only the requester');

        $this->expenses->detachReceipt($claim->id, 'bob', $receipt->id);
    }

    public function testAClaimWithoutLinesBreaksThePolicy(): void
    {
        self::assertEquals([new PolicyViolation(ViolationKind::NoLines)], $this->expenses->check($this->draft()->id));
    }

    public function testEveryViolationIsChecked(): void
    {
        $claim = $this->draft();
        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Dinner', Policies::money('25.01'));
        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Coffee', Policies::money('25.00'));
        $this->expenses->addLine($claim->id, 'ada', 'travel', Policies::at('2026-03-01'), 'Train', Policies::money('500.01'));
        $this->expenses->attachReceipt($claim->id, 'ada', 3, Policies::receipt(), Policies::at('2026-03-01'));
        $this->expenses->addMileage($claim->id, 'ada', 'travel', Policies::at('2026-03-01'), 'Drive', Distance::read('1000'));

        $this->claims->addLine(ExpenseLine::spent($claim->id, $claim->nextLinePosition(), 'gifts', Policies::at('2026-03-01'), 'Flowers', Policies::money('600'), Policies::money('0')));

        self::assertEquals([
            new PolicyViolation(ViolationKind::MissingReceipt, 1),
            new PolicyViolation(ViolationKind::AboveLimit, 3),
            new PolicyViolation(ViolationKind::AboveLimit, 4),
            new PolicyViolation(ViolationKind::UnknownCategory, 5),
        ], $this->expenses->check($claim->id));
    }

    public function testTheLinesAfterOneOfAnUnknownCategoryAreChecked(): void
    {
        $claim = $this->draft();
        $this->claims->addLine(ExpenseLine::spent($claim->id, $claim->nextLinePosition(), 'gifts', Policies::at('2026-03-01'), 'Flowers', Policies::money('600'), Policies::money('0')));
        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Dinner', Policies::money('30'));

        self::assertEquals([new PolicyViolation(ViolationKind::UnknownCategory, 1), new PolicyViolation(ViolationKind::MissingReceipt, 2)], $this->expenses->check($claim->id));
    }

    public function testAnInvoiceIsItsOwnReceipt(): void
    {
        $claim = $this->expenses->draft(ClaimKind::Invoice, 'ada', 'Printing', 'Print shop', Policies::at('2026-03-01'));
        $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Posters', Policies::money('300'));

        self::assertEquals([new PolicyViolation(ViolationKind::NoInvoice), new PolicyViolation(ViolationKind::MissingReceipt, 1)], $this->expenses->check($claim->id));

        $this->expenses->attachReceipt($claim->id, 'ada', null, Policies::receipt('invoice.pdf'), Policies::at('2026-03-01'));
        self::assertSame([], $this->expenses->check($claim->id));
    }

    public function testAReimbursementsReceiptOnTheClaimCoversNoLine(): void
    {
        $claim = $this->draft();
        $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Paper', Policies::money('30'));
        $this->expenses->attachReceipt($claim->id, 'ada', null, Policies::receipt(), Policies::at('2026-03-01'));

        self::assertEquals([new PolicyViolation(ViolationKind::MissingReceipt, 1)], $this->expenses->check($claim->id));
    }

    public function testASubmissionKeepsThePolicyAndAsksForItsApprovals(): void
    {
        $claim = $this->draft();
        $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Chair', Policies::money('1000.01'));
        $this->expenses->attachReceipt($claim->id, 'ada', 1, Policies::receipt(), Policies::at('2026-03-01'));
        $this->expenses->submit($claim->id, 'ada', Policies::at('2026-03-02'));

        self::assertSame([ClaimStatus::Submitted, Policies::policy()->hash, 2], [$claim->status(), $claim->policyHash(), $claim->requiredApprovals()]);
        $submitted = $this->dispatcher->of(ExpenseSubmitted::class)[0];
        self::assertSame([$claim->id, 'ada', 100001, 2], [$submitted->claimId, $submitted->requester, $submitted->total->minorUnits, $submitted->requiredApprovals]);
        self::assertEquals(Policies::at('2026-03-02'), $submitted->occurredAt());
        self::assertSame([JournalKind::Submitted, 'ada', 2, Policies::policy()->hash], $this->journal($claim)[1]);
    }

    public function testAClaimBreakingThePolicyIsNotSubmitted(): void
    {
        $claim = $this->draft();

        try {
            $this->expenses->submit($claim->id, 'ada', Policies::at('2026-03-02'));
            self::fail('A claim without lines is submitted.');
        } catch (ExpenseRefused $expenseRefused) {
            self::assertEquals([new PolicyViolation(ViolationKind::NoLines)], $expenseRefused->violations());
        }

        self::assertSame(ClaimStatus::Draft, $claim->status());
        self::assertSame([], $this->dispatcher->events);
    }

    public function testOnlyTheRequesterSubmits(): void
    {
        $claim = $this->draft();

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('Only the requester');

        $this->expenses->submit($claim->id, 'bob', Policies::at('2026-03-02'));
    }

    public function testAnApprovalBooksTheNetAmountsByAccount(): void
    {
        $claim = $this->draft();
        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('10.00'));
        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Dinner', Policies::money('20.00'));
        $this->expenses->addMileage($claim->id, 'ada', 'travel', Policies::at('2026-03-01'), 'Drive', Distance::read('10'));
        $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Pens', Policies::money('3.00'));
        $this->expenses->attachReceipt($claim->id, 'ada', 2, Policies::receipt(), Policies::at('2026-03-01'));
        $this->expenses->submit($claim->id, 'ada', Policies::at('2026-03-02'));

        self::assertSame($claim, $this->expenses->approve($claim->id, 'bob', Policies::at('2026-03-03')));

        $approved = $this->dispatcher->of(ExpenseApproved::class)[0];
        self::assertSame([$claim->id, 'ada', ['bob'], 4000], [$approved->claimId, $approved->requester, $approved->approvers, $approved->total->minorUnits]);
        // 10.00 holds 1.31 of taxes, 20.00 holds 2.61; the office has no account.
        self::assertSame(['#' => 300, '#5100' => 2608, '#5200' => 700], $this->subtotals($approved->byAccount));
        self::assertSame(392, $approved->recoverableTax->minorUnits);
        self::assertSame('CAD', $approved->recoverableTax->currency->code);
        self::assertSame([JournalKind::Approved, 'bob', 3, null], $this->journal($claim)[2]);
        self::assertSame([], $this->dispatcher->of(ApprovalRecorded::class));
    }

    public function testABookingOfACategoryNoLongerInThePolicyHasNoAccount(): void
    {
        $claim = $this->submitted();
        $this->claims->addLine(ExpenseLine::spent($claim->id, $claim->nextLinePosition(), 'gifts', Policies::at('2026-03-01'), 'Flowers', Policies::money('4'), Policies::money('0')));
        $this->expenses->approve($claim->id, 'bob', Policies::at('2026-03-03'));

        self::assertSame(['#' => 400, '#5200' => 1001], $this->subtotals($this->dispatcher->of(ExpenseApproved::class)[0]->byAccount));
    }

    public function testTheFirstOfTwoApprovalsIsRecorded(): void
    {
        $claim = $this->draft();
        $this->expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Chair', Policies::money('1500'));
        $this->expenses->attachReceipt($claim->id, 'ada', 1, Policies::receipt(), Policies::at('2026-03-01'));
        $this->expenses->submit($claim->id, 'ada', Policies::at('2026-03-02'));
        $this->expenses->approve($claim->id, 'bob', Policies::at('2026-03-03'));

        $recorded = $this->dispatcher->of(ApprovalRecorded::class)[0];
        self::assertSame([$claim->id, 'bob', ClaimStatus::Submitted], [$recorded->claimId, $recorded->approver, $claim->status()]);
        self::assertSame([JournalKind::Approval, 'bob', 3, null], $this->journal($claim)[2]);
        self::assertCount(2, $this->dispatcher->events, 'Submitted, then the first approval only.');

        $this->expenses->approve($claim->id, 'cy', Policies::at('2026-03-04'));
        self::assertSame(['bob', 'cy'], $this->dispatcher->of(ExpenseApproved::class)[0]->approvers);
    }

    public function testARejectionTellsWhy(): void
    {
        $claim = $this->submitted();
        $this->expenses->reject($claim->id, 'bob', 'Not ours', Policies::at('2026-03-03'));

        $rejected = $this->dispatcher->of(ExpenseRejected::class)[0];
        self::assertSame([$claim->id, 'ada', 'bob', 'Not ours'], [$rejected->claimId, $rejected->requester, $rejected->reviewer, $rejected->reason]);
        self::assertSame([JournalKind::Rejected, 'bob', 3, 'Not ours'], $this->journal($claim)[2]);
        self::assertSame(ClaimStatus::Rejected, $claim->status());
    }

    public function testAReturnTellsWhatToChange(): void
    {
        $claim = $this->submitted();
        $this->expenses->returnToRequester($claim->id, 'bob', 'Add the receipt', Policies::at('2026-03-03'));

        $returned = $this->dispatcher->of(ExpenseReturned::class)[0];
        self::assertSame([$claim->id, 'ada', 'bob', 'Add the receipt'], [$returned->claimId, $returned->requester, $returned->reviewer, $returned->reason]);
        self::assertSame([JournalKind::Returned, 'bob', 3, 'Add the receipt'], $this->journal($claim)[2]);
        self::assertSame(ClaimStatus::Draft, $claim->status());
    }

    public function testAReasonIsGiven(): void
    {
        $claim = $this->submitted();

        foreach (['', ' ', str_repeat('é', 256)] as $reason) {
            foreach ([
                fn (): ExpenseClaim => $this->expenses->reject($claim->id, 'bob', $reason, Policies::at('2026-03-03')),
                fn (): ExpenseClaim => $this->expenses->returnToRequester($claim->id, 'bob', $reason, Policies::at('2026-03-03')),
            ] as $decision) {
                try {
                    $decision();
                    self::fail('A decision without a reason of 1 to 255 characters is taken.');
                } catch (ExpenseRefused $refused) {
                    self::assertSame('The reason is invalid: it is 1 to 255 characters.', $refused->getMessage());
                }
            }
        }

        $this->expenses->reject($claim->id, 'bob', str_repeat('é', 255), Policies::at('2026-03-03'));
        self::assertSame(ClaimStatus::Rejected, $claim->status());
    }

    public function testAWithdrawal(): void
    {
        $claim = $this->submitted();
        $this->expenses->withdraw($claim->id, 'ada', Policies::at('2026-03-03'));

        $withdrawn = $this->dispatcher->of(ExpenseWithdrawn::class)[0];
        self::assertSame([$claim->id, 'ada', ClaimStatus::Withdrawn], [$withdrawn->claimId, $withdrawn->requester, $claim->status()]);
        self::assertSame([JournalKind::Withdrawn, 'ada', 3, null], $this->journal($claim)[2]);
    }

    public function testAPayment(): void
    {
        $claim = $this->submitted();
        $this->expenses->approve($claim->id, 'bob', Policies::at('2026-03-03'));
        $this->expenses->pay($claim->id, 'cy', 'Transfer 42', Policies::at('2026-03-04'));

        $paid = $this->dispatcher->of(ExpensePaid::class)[0];
        self::assertSame([$claim->id, 'ada', 'cy', 'Transfer 42', 1001], [$paid->claimId, $paid->requester, $paid->payer, $paid->reference, $paid->total->minorUnits]);
        self::assertSame([JournalKind::Paid, 'cy', 4, 'Transfer 42'], $this->journal($claim)[3]);
    }

    public function testARepetitionIsJournalledAndStopped(): void
    {
        $claim = $this->submitted();
        $this->expenses->repeat($claim->id, 'ada', 3, Policies::at('2026-03-03'));

        self::assertEquals(Policies::at('2026-06-03'), $claim->nextOccurrence());
        self::assertSame([JournalKind::Repeating, 'ada', 3, '3'], $this->journal($claim)[2]);

        $this->expenses->stopRepeating($claim->id, 'ada', Policies::at('2026-03-04'));
        self::assertNull($claim->nextOccurrence());
        self::assertSame([JournalKind::RepeatStopped, 'ada', 4, null], $this->journal($claim)[3]);
    }

    public function testOnlyTheRequesterStopsARepetition(): void
    {
        $claim = $this->submitted();
        $this->expenses->repeat($claim->id, 'ada', 3, Policies::at('2026-03-03'));

        try {
            $this->expenses->stopRepeating($claim->id, 'bob', Policies::at('2026-03-04'));
            self::fail('Another person stops a repetition.');
        } catch (ExpenseRefused) {
            self::assertSame(3, $claim->repeatMonths());
        }
    }

    public function testTheDueRepetitionsMakeNewDrafts(): void
    {
        $claim = $this->draft();
        $this->expenses->addLine($claim->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('10.00'));
        $this->expenses->addMileage($claim->id, 'ada', 'travel', Policies::at('2026-03-01'), 'Drive', Distance::read('12.5'));
        $this->expenses->attachReceipt($claim->id, 'ada', 1, Policies::receipt(), Policies::at('2026-03-01'));
        $this->expenses->repeat($claim->id, 'ada', 1, Policies::at('2026-03-01'));

        $later = $this->draft();
        $this->expenses->repeat($later->id, 'ada', 1, Policies::at('2026-03-20'));

        self::assertSame(0, $this->expenses->draftRepeats(Policies::at('2026-03-31'), 10));
        self::assertSame(1, $this->expenses->draftRepeats(Policies::at('2026-04-02'), 10));

        $drafted = $this->dispatcher->of(RepeatDrafted::class)[0];
        $copy = $this->expenses->get($drafted->claimId);
        self::assertSame([$claim->id, 'ada'], [$drafted->repeatedFrom, $drafted->requester]);
        self::assertSame([ClaimStatus::Draft, $claim->id, 'Trip', 1875], [$copy->status(), $copy->copiedFrom, $copy->title(), $copy->total()->minorUnits]);
        self::assertEquals(Policies::at('2026-04-02'), $copy->createdAt);
        self::assertSame([], $this->expenses->receipts($copy->id));
        $lines = $this->expenses->lines($copy->id);
        self::assertSame([[1, 'meals', 'Lunch', 1000, 131, null], [2, 'travel', 'Drive', 875, 0, 125]], array_map(static fn (ExpenseLine $line): array => [$line->position, $line->category, $line->description, $line->amount()->minorUnits, $line->recoverableTax()->minorUnits, $line->distance()?->tenths], $lines));
        self::assertEquals(Policies::at('2026-04-01'), $lines[0]->incurredOn);
        self::assertSame([[JournalKind::Drafted, 'ada', 1, $claim->id]], $this->journal($copy));
        self::assertEquals(Policies::at('2026-05-01'), $claim->nextOccurrence());
        self::assertSame(3, $copy->nextLinePosition());
    }

    public function testTheRepetitionsAreDraftedInBatches(): void
    {
        for ($claim = 0; $claim < 3; ++$claim) {
            $this->expenses->repeat($this->draft()->id, 'ada', 1, Policies::at('2026-03-01'));
        }

        self::assertSame(2, $this->expenses->draftRepeats(Policies::at('2026-04-01'), 2));
        self::assertSame(1, $this->expenses->draftRepeats(Policies::at('2026-04-01'), 2));
    }

    public function testThePublicLedgerShowsTheApprovedAmountsByCategory(): void
    {
        $first = $this->submitted();
        $this->expenses->addLine($this->draft()->id, 'ada', 'office', Policies::at('2026-03-01'), 'Paper', Policies::money('5'));
        $this->expenses->approve($first->id, 'bob', Policies::at('2026-03-03'));
        $this->expenses->pay($first->id, 'cy', 'T-1', Policies::at('2026-03-05'));

        $second = $this->draft();
        $this->expenses->addLine($second->id, 'ada', 'office', Policies::at('2026-03-01'), 'Ink', Policies::money('4'));
        $this->expenses->addLine($second->id, 'ada', 'meals', Policies::at('2026-03-01'), 'Lunch', Policies::money('6'));
        $this->expenses->addLine($second->id, 'ada', 'office', Policies::at('2026-03-01'), 'Pens', Policies::money('2'));
        $this->expenses->submit($second->id, 'ada', Policies::at('2026-03-06'));
        $this->expenses->approve($second->id, 'bob', Policies::at('2026-03-07'));

        $late = $this->submitted();
        $this->expenses->approve($late->id, 'bob', Policies::at('2026-04-01'));

        $ledger = $this->expenses->publicLedger(Policies::at('2026-03-03'), Policies::at('2026-04-01'));

        self::assertCount(2, $ledger);
        self::assertSame([$first->id, ClaimKind::Reimbursement, 'Trip', 1001, ['#travel' => 1001]], [$ledger[0]->id, $ledger[0]->kind, $ledger[0]->title, $ledger[0]->total->minorUnits, $this->subtotals($ledger[0]->byCategory)]);
        self::assertEquals([Policies::at('2026-03-03'), Policies::at('2026-03-05')], [$ledger[0]->approvedAt, $ledger[0]->paidAt]);
        self::assertSame(['#meals' => 600, '#office' => 600], $this->subtotals($ledger[1]->byCategory));
        self::assertNull($ledger[1]->paidAt);
    }

    public function testTheJournalIsRead(): void
    {
        $claim = $this->submitted();

        self::assertSame([1, 2], array_map(static fn (JournalEntry $entry): int => $entry->line, $this->expenses->journal($claim->id)));
        self::assertSame([], array_map(static fn (Receipt $receipt): string => $receipt->id, $this->expenses->receipts($claim->id)));
    }

    public function testWithoutADispatcherNothingIsDispatched(): void
    {
        $expenses = new Expenses($this->claims, Policies::policy());
        $claim = $expenses->draft(ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::at('2026-03-01'));
        $expenses->addLine($claim->id, 'ada', 'office', Policies::at('2026-03-01'), 'Pens', Policies::money('3'));
        $expenses->submit($claim->id, 'ada', Policies::at('2026-03-02'));

        self::assertSame(ClaimStatus::Submitted, $claim->status());
        self::assertSame([], $this->dispatcher->events);
    }

    private function draft(): ExpenseClaim
    {
        return $this->expenses->draft(ClaimKind::Reimbursement, 'ada', 'Trip', null, Policies::at('2026-03-01'));
    }

    /**
     * A claim of a drive of 10.01 $, submitted.
     */
    private function submitted(): ExpenseClaim
    {
        $claim = $this->draft();
        $this->expenses->addMileage($claim->id, 'ada', 'travel', Policies::at('2026-03-01'), 'Drive', Distance::read('14.3'));
        $this->expenses->submit($claim->id, 'ada', Policies::at('2026-03-02'));

        return $claim;
    }

    /**
     * @param list<Subtotal> $subtotals
     *
     * @return array<string, int>
     */
    private function subtotals(array $subtotals): array
    {
        $amounts = [];

        foreach ($subtotals as $subtotal) {
            self::assertSame('CAD', $subtotal->amount->currency->code);
            $amounts['#'.$subtotal->code] = $subtotal->amount->minorUnits;
        }

        return $amounts;
    }

    /**
     * @return list<array{JournalKind, string, int, string|null}>
     */
    private function journal(ExpenseClaim $claim): array
    {
        return array_map(static fn (JournalEntry $entry): array => [$entry->kind, $entry->actor, $entry->line, $entry->detail], $this->expenses->journal($claim->id));
    }
}
