<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Tests\Unit\Support;

use DateTimeImmutable;
use Override;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Claim\ExpenseRepository;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Domain\Model\ExpenseLine;
use Phil\ExpensesBundle\Domain\Model\JournalEntry;
use Phil\ExpensesBundle\Domain\Model\Receipt;

/**
 * The repository in memory, with the selections of the Doctrine adapter.
 */
final class InMemoryExpenses implements ExpenseRepository
{
    /** @var array<string, ExpenseClaim> */
    public array $claims = [];

    /** @var list<ExpenseLine> */
    public array $lines = [];

    /** @var list<Receipt> */
    public array $receipts = [];

    /** @var list<JournalEntry> */
    public array $journal = [];

    #[Override]
    public function find(string $id): ?ExpenseClaim
    {
        return $this->claims[$id] ?? null;
    }

    #[Override]
    public function add(ExpenseClaim $claim): void
    {
        $this->claims[$claim->id] = $claim;
    }

    #[Override]
    public function ofRequester(string $requester): array
    {
        return array_values(array_filter($this->claims, static fn (ExpenseClaim $claim): bool => $claim->requester === $requester));
    }

    #[Override]
    public function withStatus(ClaimStatus $status, int $limit): array
    {
        return \array_slice(array_values(array_filter($this->claims, static fn (ExpenseClaim $claim): bool => $claim->status() === $status)), 0, $limit);
    }

    #[Override]
    public function linesOf(string $claimId): array
    {
        $lines = array_values(array_filter($this->lines, static fn (ExpenseLine $line): bool => $line->claimId === $claimId));
        usort($lines, static fn (ExpenseLine $a, ExpenseLine $b): int => $a->position <=> $b->position);

        return $lines;
    }

    #[Override]
    public function addLine(ExpenseLine $line): void
    {
        $this->lines[] = $line;
    }

    #[Override]
    public function removeLine(ExpenseLine $line): void
    {
        $this->lines = array_values(array_filter($this->lines, static fn (ExpenseLine $kept): bool => $kept !== $line));
    }

    #[Override]
    public function receiptsOf(string $claimId): array
    {
        return array_values(array_filter($this->receipts, static fn (Receipt $receipt): bool => $receipt->claimId === $claimId));
    }

    #[Override]
    public function addReceipt(Receipt $receipt): void
    {
        $this->receipts[] = $receipt;
    }

    #[Override]
    public function removeReceipt(Receipt $receipt): void
    {
        $this->receipts = array_values(array_filter($this->receipts, static fn (Receipt $kept): bool => $kept !== $receipt));
    }

    #[Override]
    public function journalOf(string $claimId): array
    {
        return array_values(array_filter($this->journal, static fn (JournalEntry $entry): bool => $entry->claimId === $claimId));
    }

    #[Override]
    public function record(JournalEntry $entry): void
    {
        $this->journal[] = $entry;
    }

    #[Override]
    public function approvedBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $approved = array_values(array_filter($this->claims, static fn (ExpenseClaim $claim): bool => $claim->approvedAt() instanceof DateTimeImmutable && $claim->approvedAt() >= $from && $claim->approvedAt() < $until));
        usort($approved, static fn (ExpenseClaim $a, ExpenseClaim $b): int => $a->approvedAt() <=> $b->approvedAt());

        return $approved;
    }

    #[Override]
    public function dueToRepeat(DateTimeImmutable $at, int $limit): array
    {
        $due = array_values(array_filter($this->claims, static fn (ExpenseClaim $claim): bool => $claim->nextOccurrence() instanceof DateTimeImmutable && $claim->nextOccurrence() <= $at));
        usort($due, static fn (ExpenseClaim $a, ExpenseClaim $b): int => $a->nextOccurrence() <=> $b->nextOccurrence());

        return \array_slice($due, 0, $limit);
    }
}
