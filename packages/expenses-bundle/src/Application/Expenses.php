<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Application;

use DateTimeImmutable;
use Phil\ExpensesBundle\Domain\Claim\ClaimKind;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Claim\ExpenseRepository;
use Phil\ExpensesBundle\Domain\Claim\JournalKind;
use Phil\ExpensesBundle\Domain\Claim\PublicExpense;
use Phil\ExpensesBundle\Domain\Claim\ReceiptFile;
use Phil\ExpensesBundle\Domain\Claim\Subtotal;
use Phil\ExpensesBundle\Domain\Event\ApprovalRecorded;
use Phil\ExpensesBundle\Domain\Event\ExpenseApproved;
use Phil\ExpensesBundle\Domain\Event\ExpenseEvent;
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
use Phil\ExpensesBundle\Domain\Policy\Distance;
use Phil\ExpensesBundle\Domain\Policy\ExpensePolicy;
use Phil\ExpensesBundle\Domain\Policy\MileageRate;
use Phil\ExpensesBundle\Domain\Policy\PolicyViolation;
use Phil\ExpensesBundle\Domain\Policy\ViolationKind;
use Phil\Money\Money;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;

/**
 * What happens to a claim: its requester writes it under the policy and submits it; reviewers other than its
 * requester approve, reject or return it; someone other than its requester pays it. Each change is staged in the
 * repository and written in the claim's journal, its event dispatched; the application flushes. When another request
 * changed the claim since it was read, the flush throws Doctrine's `OptimisticLockException` and writes nothing.
 *
 * Who may review or pay is the application's to decide, by its roles; the bundle refuses only what no role allows:
 * acting on one's own claim, and giving both approvals of one claim.
 */
final readonly class Expenses
{
    public function __construct(
        private ExpenseRepository $claims,
        private ExpensePolicy $policy,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    /**
     * The policy to show the requester before they submit: its text, categories and thresholds.
     */
    public function policy(): ExpensePolicy
    {
        return $this->policy;
    }

    public function draft(ClaimKind $kind, string $requester, string $title, ?string $payee, DateTimeImmutable $at): ExpenseClaim
    {
        $claim = ExpenseClaim::draft(Uuid::v7()->toRfc4122(), $kind, $requester, $title, $payee, $this->policy->currency, $at);
        $this->claims->add($claim);
        $this->record($claim, JournalKind::Drafted, $requester, $at);

        return $claim;
    }

    public function describe(string $id, string $requester, string $title, ?string $payee): ExpenseClaim
    {
        $claim = $this->get($id);
        $claim->describe($requester, $title, $payee);

        return $claim;
    }

    /**
     * Adds an amount spent, its recoverable taxes taken out of it at the rates of its category.
     */
    public function addLine(string $id, string $requester, string $category, DateTimeImmutable $incurredOn, string $description, Money $amount): ExpenseLine
    {
        $claim = $this->editable($id, $requester);

        if (!$amount->currency->equals($this->policy->currency)) {
            throw ExpenseRefused::invalid('amount', \sprintf('it is in %s', $this->policy->currency->code));
        }

        $tax = $this->policy->recoverableTax($this->policy->category($category), $amount);

        return $this->addTo($claim, ExpenseLine::spent($claim->id, $claim->nextLinePosition(), $category, $incurredOn, $description, $amount, $tax));
    }

    /**
     * Adds a distance driven, at the rate the policy publishes; an invoice holds none.
     */
    public function addMileage(string $id, string $requester, string $category, DateTimeImmutable $incurredOn, string $description, Distance $distance): ExpenseLine
    {
        $claim = $this->editable($id, $requester);
        $rate = $this->policy->mileage;

        if (ClaimKind::Invoice === $claim->kind || !$rate instanceof MileageRate) {
            throw ExpenseRefused::noMileage();
        }

        $this->policy->category($category);

        return $this->addTo($claim, ExpenseLine::driven($claim->id, $claim->nextLinePosition(), $category, $incurredOn, $description, $distance, $rate->amountFor($distance)));
    }

    /**
     * Removes a line and the receipts attached to it.
     */
    public function removeLine(string $id, string $requester, int $position): ExpenseClaim
    {
        $claim = $this->editable($id, $requester);
        $this->claims->removeLine($this->line($claim, $position));

        foreach ($this->claims->receiptsOf($claim->id) as $receipt) {
            if ($position === $receipt->line) {
                $this->claims->removeReceipt($receipt);
            }
        }

        $this->recount($claim);

        return $claim;
    }

    /**
     * Attaches a receipt to a line, or an invoice to the whole claim when `$line` is null.
     */
    public function attachReceipt(string $id, string $requester, ?int $line, ReceiptFile $file, DateTimeImmutable $at): Receipt
    {
        $claim = $this->editable($id, $requester);

        if (null !== $line) {
            $this->line($claim, $line);
        }

        $receipt = Receipt::of(Uuid::v7()->toRfc4122(), $claim->id, $line, $file, $at);
        $this->claims->addReceipt($receipt);
        $claim->receiptsChanged();

        return $receipt;
    }

    public function detachReceipt(string $id, string $requester, string $receiptId): ExpenseClaim
    {
        $claim = $this->editable($id, $requester);

        foreach ($this->claims->receiptsOf($claim->id) as $receipt) {
            if ($receipt->id === $receiptId) {
                $this->claims->removeReceipt($receipt);
                $claim->receiptsChanged();

                return $claim;
            }
        }

        throw ExpenseRefused::unknownReceipt($claim->id, $receiptId);
    }

    /**
     * What the claim breaks of the policy, to show its requester before they submit; none when it may be submitted.
     *
     * @return list<PolicyViolation>
     */
    public function check(string $id): array
    {
        $claim = $this->get($id);
        $lines = $this->claims->linesOf($claim->id);
        $receipts = $this->claims->receiptsOf($claim->id);

        if ([] === $lines) {
            return [new PolicyViolation(ViolationKind::NoLines)];
        }

        $violations = [];

        if (ClaimKind::Invoice === $claim->kind && [] === $receipts) {
            $violations[] = new PolicyViolation(ViolationKind::NoInvoice);
        }

        $withReceipt = array_map(static fn (Receipt $receipt): ?int => $receipt->line, $receipts);

        foreach ($lines as $line) {
            if (!$this->policy->hasCategory($line->category)) {
                $violations[] = new PolicyViolation(ViolationKind::UnknownCategory, $line->position);

                continue;
            }

            // An invoice's receipts are the invoice: one on the claim stands for every line of it.
            $hasReceipt = \in_array($line->position, $withReceipt, true) || (ClaimKind::Invoice === $claim->kind && [] !== $receipts);

            if (!$line->distance() instanceof Distance && !$hasReceipt && $this->policy->needsReceipt($line->amount())) {
                $violations[] = new PolicyViolation(ViolationKind::MissingReceipt, $line->position);
            }

            if ($this->policy->isAboveLimit($this->policy->category($line->category), $line->amount())) {
                $violations[] = new PolicyViolation(ViolationKind::AboveLimit, $line->position);
            }
        }

        return $violations;
    }

    /**
     * Submits the claim under the current policy, whose hash it keeps; refused with every violation when it breaks it.
     */
    public function submit(string $id, string $requester, DateTimeImmutable $at): ExpenseClaim
    {
        $claim = $this->editable($id, $requester);
        $violations = $this->check($claim->id);

        if ([] !== $violations) {
            throw ExpenseRefused::policyBroken($claim->id, $violations);
        }

        $required = $this->policy->requiredApprovals($claim->total());
        $claim->submit($this->policy->hash, $required, $at);
        $this->record($claim, JournalKind::Submitted, $requester, $at, $this->policy->hash);
        $this->dispatch(new ExpenseSubmitted($claim->id, $claim->requester, $claim->total(), $required, $at));

        return $claim;
    }

    public function approve(string $id, string $approver, DateTimeImmutable $at): ExpenseClaim
    {
        $claim = $this->get($id);

        if (!$claim->approve($approver, $at)) {
            $this->record($claim, JournalKind::Approval, $approver, $at);
            $this->dispatch(new ApprovalRecorded($claim->id, $claim->requester, $approver, $at));

            return $claim;
        }

        $this->record($claim, JournalKind::Approved, $approver, $at);
        $byAccount = [];
        $recoverable = Money::zero($claim->currency());

        foreach ($this->claims->linesOf($claim->id) as $line) {
            $account = $this->policy->hasCategory($line->category) ? $this->policy->category($line->category)->account ?? '' : '';
            $net = $line->amount()->subtract($line->recoverableTax());
            $byAccount[$account] = isset($byAccount[$account]) ? $byAccount[$account]->add($net) : $net;
            $recoverable = $recoverable->add($line->recoverableTax());
        }

        $this->dispatch(new ExpenseApproved($claim->id, $claim->requester, $claim->approvers(), $claim->total(), Subtotal::of($byAccount), $recoverable, $at));

        return $claim;
    }

    public function reject(string $id, string $reviewer, string $reason, DateTimeImmutable $at): ExpenseClaim
    {
        $this->checkReason($reason);
        $claim = $this->get($id);
        $claim->reject($reviewer, $at);
        $this->record($claim, JournalKind::Rejected, $reviewer, $at, $reason);
        $this->dispatch(new ExpenseRejected($claim->id, $claim->requester, $reviewer, $reason, $at));

        return $claim;
    }

    /**
     * Sends the claim back to its requester's draft with what to change; it is submitted again from the start.
     */
    public function returnToRequester(string $id, string $reviewer, string $reason, DateTimeImmutable $at): ExpenseClaim
    {
        $this->checkReason($reason);
        $claim = $this->get($id);
        $claim->returnToRequester($reviewer);
        $this->record($claim, JournalKind::Returned, $reviewer, $at, $reason);
        $this->dispatch(new ExpenseReturned($claim->id, $claim->requester, $reviewer, $reason, $at));

        return $claim;
    }

    public function withdraw(string $id, string $requester, DateTimeImmutable $at): ExpenseClaim
    {
        $claim = $this->get($id);
        $claim->withdraw($requester, $at);
        $this->record($claim, JournalKind::Withdrawn, $requester, $at);
        $this->dispatch(new ExpenseWithdrawn($claim->id, $claim->requester, $at));

        return $claim;
    }

    public function pay(string $id, string $payer, string $reference, DateTimeImmutable $at): ExpenseClaim
    {
        $claim = $this->get($id);
        $claim->pay($payer, $reference, $at);
        $this->record($claim, JournalKind::Paid, $payer, $at, $reference);
        $this->dispatch(new ExpensePaid($claim->id, $claim->requester, $payer, $reference, $claim->total(), $at));

        return $claim;
    }

    /**
     * Makes a new draft of the claim every `$months` months, for a rent or a subscription paid again and again.
     */
    public function repeat(string $id, string $requester, int $months, DateTimeImmutable $at): ExpenseClaim
    {
        $claim = $this->get($id);
        $claim->repeat($requester, $months, $at);
        $this->record($claim, JournalKind::Repeating, $requester, $at, (string) $months);

        return $claim;
    }

    public function stopRepeating(string $id, string $requester, DateTimeImmutable $at): ExpenseClaim
    {
        $claim = $this->get($id);
        $claim->expectRequester($requester);
        $claim->stopRepeating();
        $this->record($claim, JournalKind::RepeatStopped, $requester, $at);

        return $claim;
    }

    /**
     * Makes the new draft of each repeating claim that is due, with its lines dated on the occurrence and without
     * receipts: its requester adds the period's before submitting.
     *
     * @return int how many drafts were made
     */
    public function draftRepeats(DateTimeImmutable $at, int $limit): int
    {
        $due = $this->claims->dueToRepeat($at, $limit);

        foreach ($due as $source) {
            $occurrence = $source->nextOccurrence();
            \assert($occurrence instanceof DateTimeImmutable);
            $copy = ExpenseClaim::draft(Uuid::v7()->toRfc4122(), $source->kind, $source->requester, $source->title(), $source->payee(), $source->currency(), $at, $source->id);
            $this->claims->add($copy);

            foreach ($this->claims->linesOf($source->id) as $line) {
                $distance = $line->distance();
                $this->claims->addLine($distance instanceof Distance
                    ? ExpenseLine::driven($copy->id, $copy->nextLinePosition(), $line->category, $occurrence, $line->description, $distance, $line->amount())
                    : ExpenseLine::spent($copy->id, $copy->nextLinePosition(), $line->category, $occurrence, $line->description, $line->amount(), $line->recoverableTax()));
            }

            $copy->recount($source->total());
            $source->advanceOccurrence($at);
            $this->record($copy, JournalKind::Drafted, $source->requester, $at, $source->id);
            $this->dispatch(new RepeatDrafted($copy->id, $copy->requester, $source->id, $at));
        }

        return \count($due);
    }

    /**
     * The claims approved in `[$from, $until)`, as the public may read them.
     *
     * @return list<PublicExpense>
     */
    public function publicLedger(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $ledger = [];

        foreach ($this->claims->approvedBetween($from, $until) as $claim) {
            $approvedAt = $claim->approvedAt();
            \assert($approvedAt instanceof DateTimeImmutable);
            $byCategory = [];

            foreach ($this->claims->linesOf($claim->id) as $line) {
                $byCategory[$line->category] = isset($byCategory[$line->category]) ? $byCategory[$line->category]->add($line->amount()) : $line->amount();
            }

            $ledger[] = new PublicExpense($claim->id, $claim->kind, $claim->title(), $claim->total(), Subtotal::of($byCategory), $approvedAt, $claim->paidAt());
        }

        return $ledger;
    }

    public function get(string $id): ExpenseClaim
    {
        return $this->claims->find($id) ?? throw ExpenseRefused::unknown($id);
    }

    /**
     * @return list<ExpenseLine>
     */
    public function lines(string $id): array
    {
        return $this->claims->linesOf($this->get($id)->id);
    }

    /**
     * @return list<Receipt>
     */
    public function receipts(string $id): array
    {
        return $this->claims->receiptsOf($this->get($id)->id);
    }

    /**
     * @return list<JournalEntry>
     */
    public function journal(string $id): array
    {
        return $this->claims->journalOf($this->get($id)->id);
    }

    private function editable(string $id, string $requester): ExpenseClaim
    {
        $claim = $this->get($id);
        $claim->expectRequester($requester);
        $claim->expect(ClaimStatus::Draft, 'be changed');

        return $claim;
    }

    private function line(ExpenseClaim $claim, int $position): ExpenseLine
    {
        foreach ($this->claims->linesOf($claim->id) as $line) {
            if ($line->position === $position) {
                return $line;
            }
        }

        throw ExpenseRefused::unknownLine($claim->id, $position);
    }

    private function addTo(ExpenseClaim $claim, ExpenseLine $line): ExpenseLine
    {
        $this->claims->addLine($line);
        $this->recount($claim);

        return $line;
    }

    private function recount(ExpenseClaim $claim): void
    {
        $total = Money::zero($claim->currency());

        foreach ($this->claims->linesOf($claim->id) as $line) {
            $total = $total->add($line->amount());
        }

        $claim->recount($total);
    }

    private function checkReason(string $reason): void
    {
        if ('' === trim($reason) || mb_strlen($reason) > 255) {
            throw ExpenseRefused::invalid('reason', 'it is 1 to 255 characters');
        }
    }

    private function record(ExpenseClaim $claim, JournalKind $kind, string $actor, DateTimeImmutable $at, ?string $detail = null): void
    {
        $this->claims->record(new JournalEntry($claim->id, $claim->nextJournalLine(), $kind, $actor, $at, $detail));
    }

    private function dispatch(ExpenseEvent $event): void
    {
        $this->dispatcher?->dispatch($event);
    }
}
