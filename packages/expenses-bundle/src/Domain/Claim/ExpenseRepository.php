<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Claim;

use DateTimeImmutable;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Domain\Model\ExpenseLine;
use Phil\ExpensesBundle\Domain\Model\JournalEntry;
use Phil\ExpensesBundle\Domain\Model\Receipt;

/**
 * The claims, their lines, receipts and journals. Adding or removing stages a change; the application flushes its unit
 * of work.
 */
interface ExpenseRepository
{
    public function find(string $id): ?ExpenseClaim;

    public function add(ExpenseClaim $claim): void;

    /**
     * @return list<ExpenseClaim> the requester's claims, oldest first
     */
    public function ofRequester(string $requester): array;

    /**
     * @return list<ExpenseClaim> the claims in this status, oldest first
     */
    public function withStatus(ClaimStatus $status, int $limit): array;

    /**
     * @return list<ExpenseLine> the claim's lines, by position
     */
    public function linesOf(string $claimId): array;

    public function addLine(ExpenseLine $line): void;

    public function removeLine(ExpenseLine $line): void;

    /**
     * @return list<Receipt> the claim's receipts, in the order they were attached
     */
    public function receiptsOf(string $claimId): array;

    public function addReceipt(Receipt $receipt): void;

    public function removeReceipt(Receipt $receipt): void;

    /**
     * @return list<JournalEntry> the claim's journal, in the order it was written
     */
    public function journalOf(string $claimId): array;

    public function record(JournalEntry $entry): void;

    /**
     * The claims approved in `[$from, $until)`, paid or not, by their approval.
     *
     * @return list<ExpenseClaim>
     */
    public function approvedBetween(DateTimeImmutable $from, DateTimeImmutable $until): array;

    /**
     * The repeating claims whose next occurrence is at or before `$at`, the longest due first.
     *
     * @return list<ExpenseClaim>
     */
    public function dueToRepeat(DateTimeImmutable $at, int $limit): array;
}
