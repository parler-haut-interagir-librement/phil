<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\ExpensesBundle\Domain\Claim\ClaimStatus;
use Phil\ExpensesBundle\Domain\Claim\ExpenseRepository;
use Phil\ExpensesBundle\Domain\Model\ExpenseClaim;
use Phil\ExpensesBundle\Domain\Model\ExpenseLine;
use Phil\ExpensesBundle\Domain\Model\JournalEntry;
use Phil\ExpensesBundle\Domain\Model\Receipt;

/**
 * `ExpenseRepository` on the Doctrine ORM, over `phil_expense_claim`, `phil_expense_line`, `phil_expense_receipt` and
 * `phil_expense_journal`.
 *
 * A claim's lines, receipts and journal are read as the unit of work will leave them: with those staged and not flushed
 * yet, which no query sees, and without those removed. A line added then the total counted in one request counts it.
 *
 * A requester is compared with the length of the identifier too: `utf8mb4_bin` ignores final spaces, which PHP does
 * not.
 */
final readonly class DoctrineExpenseRepository implements ExpenseRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $id): ?ExpenseClaim
    {
        return $this->entityManager->find(ExpenseClaim::class, $id);
    }

    #[Override]
    public function add(ExpenseClaim $claim): void
    {
        $this->entityManager->persist($claim);
    }

    #[Override]
    public function ofRequester(string $requester): array
    {
        /** @var list<ExpenseClaim> */
        return $this->entityManager->createQueryBuilder()
            ->select('claim')
            ->from(ExpenseClaim::class, 'claim')
            ->where('claim.requester = :requester AND LENGTH(claim.requester) = LENGTH(:requester)')
            ->setParameter('requester', $requester)
            ->orderBy('claim.createdAt', 'ASC')
            ->addOrderBy('claim.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function withStatus(ClaimStatus $status, int $limit): array
    {
        /** @var list<ExpenseClaim> */
        return $this->entityManager->getRepository(ExpenseClaim::class)->findBy(['status' => $status], ['createdAt' => 'ASC', 'id' => 'ASC'], $limit);
    }

    #[Override]
    public function linesOf(string $claimId): array
    {
        $lines = $this->pending(ExpenseLine::class, $claimId);
        usort($lines, static fn (ExpenseLine $a, ExpenseLine $b): int => $a->position <=> $b->position);

        return $lines;
    }

    #[Override]
    public function addLine(ExpenseLine $line): void
    {
        $this->entityManager->persist($line);
    }

    #[Override]
    public function removeLine(ExpenseLine $line): void
    {
        $this->entityManager->remove($line);
    }

    #[Override]
    public function receiptsOf(string $claimId): array
    {
        $receipts = $this->pending(Receipt::class, $claimId);
        usort($receipts, static function (Receipt $a, Receipt $b): int {
            $byDate = $a->attachedAt <=> $b->attachedAt;

            return 0 === $byDate ? strcmp($a->id, $b->id) : $byDate;
        });

        return $receipts;
    }

    #[Override]
    public function addReceipt(Receipt $receipt): void
    {
        $this->entityManager->persist($receipt);
    }

    #[Override]
    public function removeReceipt(Receipt $receipt): void
    {
        $this->entityManager->remove($receipt);
    }

    #[Override]
    public function journalOf(string $claimId): array
    {
        $journal = $this->pending(JournalEntry::class, $claimId);
        usort($journal, static fn (JournalEntry $a, JournalEntry $b): int => $a->line <=> $b->line);

        return $journal;
    }

    #[Override]
    public function record(JournalEntry $entry): void
    {
        $this->entityManager->persist($entry);
    }

    #[Override]
    public function approvedBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        /** @var list<ExpenseClaim> */
        return $this->entityManager->createQueryBuilder()
            ->select('claim')
            ->from(ExpenseClaim::class, 'claim')
            ->where('claim.approvedAt >= :from AND claim.approvedAt < :until')
            ->setParameter('from', $from, 'datetime_utc_immutable')
            ->setParameter('until', $until, 'datetime_utc_immutable')
            ->orderBy('claim.approvedAt', 'ASC')
            ->addOrderBy('claim.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function dueToRepeat(DateTimeImmutable $at, int $limit): array
    {
        /** @var list<ExpenseClaim> */
        return $this->entityManager->createQueryBuilder()
            ->select('claim')
            ->from(ExpenseClaim::class, 'claim')
            ->where('claim.nextOccurrence <= :at')
            ->setParameter('at', $at, 'datetime_utc_immutable')
            ->orderBy('claim.nextOccurrence', 'ASC')
            ->addOrderBy('claim.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * The claim's entities of a class as the next flush leaves them: stored and staged, less those removed.
     *
     * @template T of ExpenseLine|Receipt|JournalEntry
     *
     * @param class-string<T> $class
     *
     * @return array<int, T>
     */
    private function pending(string $class, string $claimId): array
    {
        $unitOfWork = $this->entityManager->getUnitOfWork();
        $entities = $this->entityManager->getRepository($class)->findBy(['claimId' => $claimId]);

        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof $class && $entity->claimId === $claimId) {
                $entities[] = $entity;
            }
        }

        // Every caller sorts what it gets, which numbers it again.
        return array_filter($entities, static fn (object $entity): bool => !$unitOfWork->isScheduledForDelete($entity));
    }
}
