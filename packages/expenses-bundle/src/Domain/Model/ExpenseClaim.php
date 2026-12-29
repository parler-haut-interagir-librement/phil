<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ExpensesBundle\Domain\Claim\ClaimKind;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * A claim of expenses by one requester, the person the application knows by an identifier: paid back to them, or paid
 * to the supplier of an invoice they bring.
 *
 * It is written as a draft, submitted under the policy whose hash it keeps, approved by someone other than its
 * requester — twice, by two different people, above the policy's threshold —, then paid. A reviewer may reject it or
 * return it to its requester for a change; its requester may withdraw it before a decision.
 */
#[ORM\Entity]
#[ORM\Table(name: 'phil_expense_claim')]
#[ORM\Index(columns: ['requester'])]
#[ORM\Index(columns: ['approved_at'])]
#[ORM\Index(columns: ['next_occurrence'])]
final class ExpenseClaim
{
    #[ORM\Column(name: 'status', length: 16, enumType: ClaimStatus::class)]
    private ClaimStatus $status = ClaimStatus::Draft;

    /** The sum of its lines, in minor units of its currency, kept for the public ledger. */
    #[ORM\Column(name: 'total', type: 'bigint')]
    private int $total = 0;

    #[ORM\Column(name: 'submitted_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $submittedAt = null;

    /** The SHA-256 of the policy's text when the requester submitted it: the rules they were shown. */
    #[ORM\Column(name: 'policy_hash', length: 64, nullable: true)]
    private ?string $policyHash = null;

    #[ORM\Column(name: 'required_approvals', type: 'smallint')]
    private int $requiredApprovals = 1;

    #[ORM\Column(name: 'first_approver', length: 255, nullable: true)]
    private ?string $firstApprover = null;

    #[ORM\Column(name: 'second_approver', length: 255, nullable: true)]
    private ?string $secondApprover = null;

    #[ORM\Column(name: 'approved_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $approvedAt = null;

    #[ORM\Column(name: 'decided_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $decidedAt = null;

    #[ORM\Column(name: 'paid_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $paidAt = null;

    #[ORM\Column(name: 'paid_by', length: 255, nullable: true)]
    private ?string $paidBy = null;

    #[ORM\Column(name: 'payment_reference', length: 255, nullable: true)]
    private ?string $paymentReference = null;

    /** How many months apart a new draft is made from this claim; none is when null. */
    #[ORM\Column(name: 'repeat_months', type: 'smallint', nullable: true)]
    private ?int $repeatMonths = null;

    /** The day repeating began: each occurrence is counted from it, so the 31st stays the end of every month. */
    #[ORM\Column(name: 'repeat_from', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $repeatFrom = null;

    #[ORM\Column(name: 'occurrences', type: 'integer')]
    private int $occurrences = 0;

    #[ORM\Column(name: 'next_occurrence', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $nextOccurrence = null;

    /** Positions are never reused: a line removed leaves a gap, so the journal and receipts keep naming the right one. */
    #[ORM\Column(name: 'line_count', type: 'integer')]
    private int $lineCount = 0;

    /** A receipt is a row of another table: attaching or detaching one moves the version of the claim through this count. */
    #[ORM\Column(name: 'receipt_changes', type: 'integer', options: ['default' => 0])]
    private int $receiptChanges = 0;

    #[ORM\Column(name: 'journal_length', type: 'integer')]
    private int $journalLength = 0;

    /** Of two requests that read the same claim, only the first writes: what was submitted is what was checked. */
    #[ORM\Version]
    #[ORM\Column(name: 'version', type: 'integer')]
    private int $version = 1;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36)]
        public readonly string $id,
        #[ORM\Column(name: 'kind', length: 16, enumType: ClaimKind::class)]
        public readonly ClaimKind $kind,
        #[ORM\Column(name: 'requester', length: 255)]
        public readonly string $requester,
        #[ORM\Column(name: 'currency', length: 3)]
        public readonly string $currency,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'copied_from', length: 36, nullable: true)]
        public readonly ?string $copiedFrom,
        #[ORM\Column(name: 'title', length: 255)]
        private string $title,
        #[ORM\Column(name: 'payee', length: 255, nullable: true)]
        private ?string $payee
    ) {
    }

    public static function draft(string $id, ClaimKind $kind, string $requester, string $title, ?string $payee, Currency $currency, DateTimeImmutable $at, ?string $copiedFrom = null): self
    {
        self::checkPerson($requester, 'requester');
        self::checkDescription($kind, $title, $payee);

        return new self($id, $kind, $requester, $currency->code, $at, $copiedFrom, $title, $payee);
    }

    public function describe(string $requester, string $title, ?string $payee): void
    {
        $this->expectRequester($requester);
        $this->expect(ClaimStatus::Draft, 'be changed');
        self::checkDescription($this->kind, $title, $payee);
        $this->title = $title;
        $this->payee = $payee;
    }

    public function expectRequester(string $person): void
    {
        if ($person !== $this->requester) {
            throw ExpenseRefused::notTheRequester($this->id);
        }
    }

    public function expect(ClaimStatus $status, string $action): void
    {
        if ($status !== $this->status) {
            throw ExpenseRefused::status($this->id, $this->status, $action);
        }
    }

    public function submit(string $policyHash, int $requiredApprovals, DateTimeImmutable $at): void
    {
        $this->expect(ClaimStatus::Draft, 'be submitted');
        $this->status = ClaimStatus::Submitted;
        $this->submittedAt = $at;
        $this->policyHash = $policyHash;
        $this->requiredApprovals = $requiredApprovals;
    }

    /**
     * @return bool whether this approval was the last one the claim needed
     */
    public function approve(string $approver, DateTimeImmutable $at): bool
    {
        self::checkPerson($approver, 'approver');
        $this->expect(ClaimStatus::Submitted, 'be approved');
        $this->expectSomeoneElse($approver, 'approve');

        if ($approver === $this->firstApprover) {
            throw ExpenseRefused::conflictOfInterest($this->id, 'its second approval comes from another person than its first');
        }

        if (null === $this->firstApprover) {
            $this->firstApprover = $approver;
        } else {
            $this->secondApprover = $approver;
        }

        if ($this->approvals() < $this->requiredApprovals) {
            return false;
        }

        $this->status = ClaimStatus::Approved;
        $this->approvedAt = $at;
        $this->decidedAt = $at;

        return true;
    }

    public function reject(string $reviewer, DateTimeImmutable $at): void
    {
        self::checkPerson($reviewer, 'reviewer');
        $this->expect(ClaimStatus::Submitted, 'be rejected');
        $this->expectSomeoneElse($reviewer, 'reject');
        $this->status = ClaimStatus::Rejected;
        $this->decidedAt = $at;
    }

    /**
     * Sends the claim back to its draft for a change; the approvals it had are dropped, since it will change.
     */
    public function returnToRequester(string $reviewer): void
    {
        self::checkPerson($reviewer, 'reviewer');
        $this->expect(ClaimStatus::Submitted, 'be returned');
        $this->expectSomeoneElse($reviewer, 'return');
        $this->status = ClaimStatus::Draft;
        $this->submittedAt = null;
        $this->policyHash = null;
        $this->firstApprover = null;
        $this->secondApprover = null;
    }

    public function withdraw(string $requester, DateTimeImmutable $at): void
    {
        $this->expectRequester($requester);

        if (ClaimStatus::Draft !== $this->status && ClaimStatus::Submitted !== $this->status) {
            throw ExpenseRefused::status($this->id, $this->status, 'be withdrawn');
        }

        $this->status = ClaimStatus::Withdrawn;
        $this->decidedAt = $at;
        $this->stopRepeating();
    }

    public function pay(string $payer, string $reference, DateTimeImmutable $at): void
    {
        self::checkPerson($payer, 'payer');

        if ('' === trim($reference) || mb_strlen($reference) > 255) {
            throw ExpenseRefused::invalid('payment reference', 'it is 1 to 255 characters');
        }

        $this->expect(ClaimStatus::Approved, 'be paid');
        $this->expectSomeoneElse($payer, 'pay');
        $this->status = ClaimStatus::Paid;
        $this->paidAt = $at;
        $this->paidBy = $payer;
        $this->paymentReference = $reference;
    }

    /**
     * Makes a new draft of this claim every `$months` months, the first one `$months` months after `$at`.
     */
    public function repeat(string $requester, int $months, DateTimeImmutable $at): void
    {
        $this->expectRequester($requester);

        if ($months < 1 || $months > 12) {
            throw ExpenseRefused::invalid('repetition', 'it is every 1 to 12 months');
        }

        if (ClaimStatus::Withdrawn === $this->status || ClaimStatus::Rejected === $this->status) {
            throw ExpenseRefused::status($this->id, $this->status, 'be repeated');
        }

        $this->repeatMonths = $months;
        $this->repeatFrom = $at;
        $this->occurrences = 1;
        $this->nextOccurrence = $this->addMonths($at, $months);
    }

    public function stopRepeating(): void
    {
        $this->repeatMonths = null;
        $this->repeatFrom = null;
        $this->nextOccurrence = null;
    }

    /**
     * Moves the next occurrence past `$at`, after a new draft was made for the one due.
     */
    public function advanceOccurrence(DateTimeImmutable $at): void
    {
        if (null === $this->repeatMonths) {
            return;
        }

        // Set together with the months by repeat(), cleared together by stopRepeating().
        \assert($this->repeatFrom instanceof DateTimeImmutable);

        do {
            $this->nextOccurrence = $this->addMonths($this->repeatFrom, $this->repeatMonths * ++$this->occurrences);
        } while ($this->nextOccurrence <= $at);
    }

    public function recount(Money $total): void
    {
        $this->total = $total->minorUnits;
    }

    public function receiptsChanged(): void
    {
        ++$this->receiptChanges;
    }

    public function nextLinePosition(): int
    {
        return ++$this->lineCount;
    }

    public function nextJournalLine(): int
    {
        return ++$this->journalLength;
    }

    public function currency(): Currency
    {
        return Currency::of($this->currency);
    }

    public function total(): Money
    {
        return Money::of($this->total, $this->currency());
    }

    public function title(): string
    {
        return $this->title;
    }

    public function payee(): ?string
    {
        return $this->payee;
    }

    public function status(): ClaimStatus
    {
        return $this->status;
    }

    public function submittedAt(): ?DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function policyHash(): ?string
    {
        return $this->policyHash;
    }

    public function requiredApprovals(): int
    {
        return $this->requiredApprovals;
    }

    /**
     * @return list<string> who approved it, in order
     */
    public function approvers(): array
    {
        if (null === $this->firstApprover) {
            return [];
        }

        return null === $this->secondApprover ? [$this->firstApprover] : [$this->firstApprover, $this->secondApprover];
    }

    public function approvedAt(): ?DateTimeImmutable
    {
        return $this->approvedAt;
    }

    public function decidedAt(): ?DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function paidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function paidBy(): ?string
    {
        return $this->paidBy;
    }

    public function paymentReference(): ?string
    {
        return $this->paymentReference;
    }

    public function repeatMonths(): ?int
    {
        return $this->repeatMonths;
    }

    public function nextOccurrence(): ?DateTimeImmutable
    {
        return $this->nextOccurrence;
    }

    private function approvals(): int
    {
        return \count($this->approvers());
    }

    private function expectSomeoneElse(string $person, string $action): void
    {
        if ($person === $this->requester) {
            throw ExpenseRefused::conflictOfInterest($this->id, \sprintf('its requester does not %s it', $action));
        }
    }

    /**
     * The same day `$months` later, or the last day of that month when it is shorter: never the overflow of PHP, which
     * makes the 31st of January plus a month the 3rd of March.
     */
    private function addMonths(DateTimeImmutable $from, int $months): DateTimeImmutable
    {
        $month = $from->modify('first day of this month')->modify(\sprintf('+%d months', $months));

        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), min((int) $from->format('j'), (int) $month->format('t')));
    }

    private static function checkPerson(string $person, string $role): void
    {
        if ('' === $person || \strlen($person) > 255) {
            throw ExpenseRefused::invalid($role, 'it is identified by 1 to 255 bytes');
        }
    }

    private static function checkDescription(ClaimKind $kind, string $title, ?string $payee): void
    {
        if ('' === trim($title) || mb_strlen($title) > 255) {
            throw ExpenseRefused::invalid('title', 'it is 1 to 255 characters');
        }

        if (ClaimKind::Invoice === $kind && null === $payee) {
            throw ExpenseRefused::invalid('payee', 'an invoice names the supplier it pays');
        }

        if (null !== $payee && ('' === trim($payee) || mb_strlen($payee) > 255)) {
            throw ExpenseRefused::invalid('payee', 'it is 1 to 255 characters');
        }
    }
}
