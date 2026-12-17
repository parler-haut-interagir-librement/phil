<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Domain;

use Phil\ExpensesBundle\Domain\Claim\ClaimKind;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Tests\Unit\Support\Policies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpenseClaim::class)]
#[CoversClass(ExpenseRefused::class)]
final class ExpenseClaimTest extends TestCase
{
    public function testADraft(): void
    {
        $claim = ExpenseClaim::draft('c-1', ClaimKind::Invoice, 'ada', 'Printing', 'Print shop', Policies::cad(), Policies::at('2026-03-01'), 'c-0');

        self::assertSame(['c-1', ClaimKind::Invoice, 'ada', 'CAD', 'c-0'], [$claim->id, $claim->kind, $claim->requester, $claim->currency, $claim->copiedFrom]);
        self::assertSame(['Printing', 'Print shop', ClaimStatus::Draft], [$claim->title(), $claim->payee(), $claim->status()]);
        self::assertEquals(Policies::at('2026-03-01'), $claim->createdAt);
        self::assertTrue($claim->total()->isZero());
        self::assertSame('CAD', $claim->total()->currency->code);
        self::assertSame(1, $claim->requiredApprovals());
        self::assertSame([], $claim->approvers());
        self::assertNull($claim->submittedAt());
        self::assertNull($claim->policyHash());
        self::assertNull($claim->repeatMonths());
        self::assertNull($claim->nextOccurrence());
        self::assertSame('CAD', $claim->currency()->code);
        self::assertSame([1, 2], [$claim->nextLinePosition(), $claim->nextLinePosition()]);
        self::assertSame([1, 2], [$claim->nextJournalLine(), $claim->nextJournalLine()]);
    }

    public function testTheLongestDraft(): void
    {
        $claim = ExpenseClaim::draft('c-1', ClaimKind::Reimbursement, str_repeat('a', 255), str_repeat('é', 255), str_repeat('é', 255), Policies::cad(), Policies::at('2026-03-01'));

        self::assertSame(255, mb_strlen($claim->title()));
        self::assertNull($claim->copiedFrom);
    }

    /**
     * @return iterable<string, array{ClaimKind, string, string, string|null, string}>
     */
    public static function wrongDrafts(): iterable
    {
        yield 'no requester' => [ClaimKind::Reimbursement, '', 'Taxi', null, 'The requester is invalid'];
        yield 'a requester too long' => [ClaimKind::Reimbursement, str_repeat('a', 256), 'Taxi', null, 'The requester is invalid'];
        yield 'a blank title' => [ClaimKind::Reimbursement, 'ada', ' ', null, 'The title is invalid'];
        yield 'a title too long' => [ClaimKind::Reimbursement, 'ada', str_repeat('é', 256), null, 'The title is invalid'];
        yield 'an invoice without its supplier' => [ClaimKind::Invoice, 'ada', 'Printing', null, 'The payee is invalid: an invoice names the supplier it pays.'];
        yield 'a blank payee' => [ClaimKind::Reimbursement, 'ada', 'Taxi', ' ', 'The payee is invalid: it is 1 to 255 characters.'];
        yield 'a payee too long' => [ClaimKind::Invoice, 'ada', 'Printing', str_repeat('é', 256), 'The payee is invalid'];
    }

    #[DataProvider('wrongDrafts')]
    public function testAWrongDraftIsRefused(ClaimKind $kind, string $requester, string $title, ?string $payee, string $message): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains($message);

        ExpenseClaim::draft('c-1', $kind, $requester, $title, $payee, Policies::cad(), Policies::at('2026-03-01'));
    }

    public function testOnlyTheRequesterDescribesTheirDraft(): void
    {
        $claim = $this->claim();
        $claim->describe('ada', 'Conference', 'Venue');

        self::assertSame(['Conference', 'Venue'], [$claim->title(), $claim->payee()]);

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('Only the requester of the expense claim c-1 may change it.');

        $claim->describe('bob', 'Mine', null);
    }

    public function testTheRequesterAndTheStatusAreExpected(): void
    {
        $claim = self::claim();
        $claim->expectRequester('ada');
        $claim->expect(ClaimStatus::Draft, 'be read');

        try {
            $claim->expect(ClaimStatus::Paid, 'be read');
            self::fail('A draft is expected paid.');
        } catch (ExpenseRefused $expenseRefused) {
            self::assertSame('The expense claim c-1 is draft and cannot be read.', $expenseRefused->getMessage());
        }

        $this->expectException(ExpenseRefused::class);

        $claim->expectRequester('bob');
    }

    public function testADescriptionIsChecked(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The title is invalid');

        $this->claim()->describe('ada', '', null);
    }

    public function testASubmittedClaimIsNotDescribed(): void
    {
        $claim = $this->submitted();

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The expense claim c-1 is submitted and cannot be changed.');

        $claim->describe('ada', 'Other', null);
    }

    public function testASubmissionKeepsThePolicyAndTheApprovalsNeeded(): void
    {
        $claim = $this->claim();
        $claim->submit('hash', 2, Policies::at('2026-03-02'));

        self::assertSame([ClaimStatus::Submitted, 'hash', 2], [$claim->status(), $claim->policyHash(), $claim->requiredApprovals()]);
        self::assertEquals(Policies::at('2026-03-02'), $claim->submittedAt());

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('is submitted and cannot be submitted');

        $claim->submit('hash', 1, Policies::at('2026-03-02'));
    }

    public function testOneApprovalSuffices(): void
    {
        $claim = $this->submitted();

        self::assertTrue($claim->approve('bob', Policies::at('2026-03-03')));
        self::assertSame([ClaimStatus::Approved, ['bob']], [$claim->status(), $claim->approvers()]);
        self::assertEquals(Policies::at('2026-03-03'), $claim->approvedAt());
        self::assertEquals(Policies::at('2026-03-03'), $claim->decidedAt());
    }

    public function testTwoApprovalsComeFromTwoPeople(): void
    {
        $claim = $this->submitted(2);

        self::assertFalse($claim->approve('bob', Policies::at('2026-03-03')));
        self::assertSame([ClaimStatus::Submitted, ['bob']], [$claim->status(), $claim->approvers()]);
        self::assertNull($claim->approvedAt());

        try {
            $claim->approve('bob', Policies::at('2026-03-03'));
            self::fail('The same person approves twice.');
        } catch (ExpenseRefused $expenseRefused) {
            self::assertSame('The expense claim c-1 needs someone else: its second approval comes from another person than its first.', $expenseRefused->getMessage());
        }

        self::assertTrue($claim->approve('cy', Policies::at('2026-03-04')));
        self::assertSame([ClaimStatus::Approved, ['bob', 'cy']], [$claim->status(), $claim->approvers()]);
        self::assertEquals(Policies::at('2026-03-04'), $claim->approvedAt());
    }

    public function testNobodyApprovesTheirOwnClaim(): void
    {
        $claim = $this->submitted();

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The expense claim c-1 needs someone else: its requester does not approve it.');

        $claim->approve('ada', Policies::at('2026-03-03'));
    }

    public function testADraftIsNotApproved(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('is draft and cannot be approved');

        $this->claim()->approve('bob', Policies::at('2026-03-03'));
    }

    public function testAnApproverIsIdentified(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The approver is invalid');

        $this->submitted()->approve('', Policies::at('2026-03-03'));
    }

    public function testARejection(): void
    {
        $claim = $this->submitted();
        $claim->reject('bob', Policies::at('2026-03-03'));

        self::assertSame(ClaimStatus::Rejected, $claim->status());
        self::assertEquals(Policies::at('2026-03-03'), $claim->decidedAt());
        self::assertNull($claim->approvedAt());
    }

    public function testNobodyRejectsTheirOwnClaim(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('its requester does not reject it');

        $this->submitted()->reject('ada', Policies::at('2026-03-03'));
    }

    public function testOnlyASubmittedClaimIsRejected(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('is draft and cannot be rejected');

        $this->claim()->reject('bob', Policies::at('2026-03-03'));
    }

    public function testAReviewerIsIdentified(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The reviewer is invalid');

        $this->submitted()->reject(str_repeat('b', 256), Policies::at('2026-03-03'));
    }

    public function testAReturnDropsTheSubmissionAndItsApprovals(): void
    {
        $claim = $this->submitted(2);
        $claim->approve('bob', Policies::at('2026-03-03'));
        $claim->returnToRequester('cy');

        self::assertSame([ClaimStatus::Draft, [], null, null], [$claim->status(), $claim->approvers(), $claim->submittedAt(), $claim->policyHash()]);

        $claim->submit('hash', 2, Policies::at('2026-03-05'));
        self::assertFalse($claim->approve('bob', Policies::at('2026-03-06')));
    }

    public function testNobodyReturnsTheirOwnClaim(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('its requester does not return it');

        $this->submitted()->returnToRequester('ada');
    }

    public function testOnlyASubmittedClaimIsReturned(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('is draft and cannot be returned');

        $this->claim()->returnToRequester('bob');
    }

    public function testAReturnerIsIdentified(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The reviewer is invalid');

        $this->submitted()->returnToRequester('');
    }

    public function testADraftOrASubmittedClaimIsWithdrawnByItsRequester(): void
    {
        $draft = $this->claim();
        $draft->repeat('ada', 1, Policies::at('2026-03-01'));
        $draft->withdraw('ada', Policies::at('2026-03-02'));

        $submitted = $this->submitted();
        $submitted->withdraw('ada', Policies::at('2026-03-03'));

        self::assertSame([ClaimStatus::Withdrawn, ClaimStatus::Withdrawn], [$draft->status(), $submitted->status()]);
        self::assertEquals(Policies::at('2026-03-02'), $draft->decidedAt());
        self::assertNull($draft->repeatMonths());
        self::assertNull($draft->nextOccurrence());
    }

    public function testAnotherPersonDoesNotWithdraw(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('Only the requester');

        $this->submitted()->withdraw('bob', Policies::at('2026-03-03'));
    }

    public function testADecidedClaimIsNotWithdrawn(): void
    {
        $claim = $this->submitted();
        $claim->approve('bob', Policies::at('2026-03-03'));

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The expense claim c-1 is approved and cannot be withdrawn.');

        $claim->withdraw('ada', Policies::at('2026-03-04'));
    }

    public function testAPayment(): void
    {
        $claim = $this->approved();
        $claim->pay('cy', str_repeat('é', 255), Policies::at('2026-03-05'));

        self::assertSame([ClaimStatus::Paid, 'cy', 255], [$claim->status(), $claim->paidBy(), mb_strlen((string) $claim->paymentReference())]);
        self::assertEquals(Policies::at('2026-03-05'), $claim->paidAt());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function wrongPayments(): iterable
    {
        yield 'by the requester' => ['ada', 'T-1', 'its requester does not pay it'];
        yield 'by nobody' => ['', 'T-1', 'The payer is invalid'];
        yield 'without a reference' => ['cy', ' ', 'The payment reference is invalid'];
        yield 'with a reference too long' => ['cy', str_repeat('é', 256), 'The payment reference is invalid'];
    }

    #[DataProvider('wrongPayments')]
    public function testAWrongPaymentIsRefused(string $payer, string $reference, string $message): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->approved()->pay($payer, $reference, Policies::at('2026-03-05'));
    }

    public function testOnlyAnApprovedClaimIsPaid(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('is submitted and cannot be paid');

        $this->submitted()->pay('cy', 'T-1', Policies::at('2026-03-05'));
    }

    public function testARepetition(): void
    {
        $claim = $this->claim();
        $claim->repeat('ada', 1, Policies::at('2026-01-31'));

        self::assertSame(1, $claim->repeatMonths());
        self::assertEquals(Policies::at('2026-02-28'), $claim->nextOccurrence());

        $claim->advanceOccurrence(Policies::at('2026-02-28'));
        self::assertEquals(Policies::at('2026-03-31'), $claim->nextOccurrence());

        $claim->repeat('ada', 12, Policies::at('2026-01-15'));
        self::assertEquals(Policies::at('2027-01-15'), $claim->nextOccurrence());

        $claim->stopRepeating();
        self::assertNull($claim->repeatMonths());
        self::assertNull($claim->nextOccurrence());
        $claim->advanceOccurrence(Policies::at('2028-01-01'));
        self::assertNull($claim->nextOccurrence());
    }

    public function testAnOccurrenceKeepsItsTimeOfDay(): void
    {
        $claim = $this->claim();
        $claim->repeat('ada', 2, Policies::at('2026-12-31 13:45:10'));

        self::assertEquals(Policies::at('2027-02-28 13:45:10'), $claim->nextOccurrence());
    }

    public function testTheNextOccurrenceMovesPastNow(): void
    {
        $claim = $this->claim();
        $claim->advanceOccurrence(Policies::at('2026-12-01'));
        self::assertNull($claim->nextOccurrence());

        $claim->repeat('ada', 1, Policies::at('2026-01-15'));
        $claim->advanceOccurrence(Policies::at('2026-02-15'));
        self::assertEquals(Policies::at('2026-03-15'), $claim->nextOccurrence());

        $claim->advanceOccurrence(Policies::at('2026-06-20'));
        self::assertEquals(Policies::at('2026-07-15'), $claim->nextOccurrence());

        // An occurrence falling on the instant given is due already: the next one is after it.
        $claim->advanceOccurrence(Policies::at('2026-08-15'));
        self::assertEquals(Policies::at('2026-09-15'), $claim->nextOccurrence());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function wrongMonths(): iterable
    {
        yield 'none' => [0];
        yield 'over a year' => [13];
    }

    #[DataProvider('wrongMonths')]
    public function testARepetitionIsOneToTwelveMonths(int $months): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('The repetition is invalid: it is every 1 to 12 months.');

        $this->claim()->repeat('ada', $months, Policies::at('2026-01-15'));
    }

    public function testOnlyTheRequesterRepeats(): void
    {
        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('Only the requester');

        $this->claim()->repeat('bob', 1, Policies::at('2026-01-15'));
    }

    public function testARejectedClaimIsNotRepeated(): void
    {
        $claim = $this->submitted();
        $claim->reject('bob', Policies::at('2026-03-03'));

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('is rejected and cannot be repeated');

        $claim->repeat('ada', 1, Policies::at('2026-03-04'));
    }

    public function testAWithdrawnClaimIsNotRepeated(): void
    {
        $claim = $this->claim();
        $claim->withdraw('ada', Policies::at('2026-03-03'));

        $this->expectException(ExpenseRefused::class);
        $this->expectExceptionMessageIsOrContains('is withdrawn and cannot be repeated');

        $claim->repeat('ada', 1, Policies::at('2026-03-04'));
    }

    public function testAPaidClaimIsRepeated(): void
    {
        $claim = $this->approved();
        $claim->pay('cy', 'T-1', Policies::at('2026-03-05'));
        $claim->repeat('ada', 3, Policies::at('2026-03-05'));

        self::assertEquals(Policies::at('2026-06-05'), $claim->nextOccurrence());
    }

    public function testTheTotalIsCounted(): void
    {
        $claim = $this->claim();
        $claim->recount(Policies::money('12.34'));

        self::assertSame(1234, $claim->total()->minorUnits);
    }

    private function claim(): ExpenseClaim
    {
        return ExpenseClaim::draft('c-1', ClaimKind::Reimbursement, 'ada', 'Taxi', null, Policies::cad(), Policies::at('2026-03-01'));
    }

    private function submitted(int $approvals = 1): ExpenseClaim
    {
        $claim = $this->claim();
        $claim->submit('hash', $approvals, Policies::at('2026-03-02'));

        return $claim;
    }

    private function approved(): ExpenseClaim
    {
        $claim = $this->submitted();
        $claim->approve('bob', Policies::at('2026-03-03'));

        return $claim;
    }
}
