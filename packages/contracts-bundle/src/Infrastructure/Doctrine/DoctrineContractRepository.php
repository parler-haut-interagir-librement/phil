<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Override;
use Phil\ContractsBundle\Domain\Contract\ContractRepository;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\JournalEntry;
use Phil\ContractsBundle\Domain\Model\Signer;

/**
 * `ContractRepository` on the Doctrine ORM, over `phil_contract`, `phil_contract_signer` and `phil_contract_journal`.
 *
 * A contract's signers and journal are read with those staged and not flushed yet, which no query sees: a contract
 * drafted and sent in the same request asks its first signer.
 *
 * A party is compared with the length of the identifier too: `utf8mb4_bin` ignores final spaces, which PHP does not.
 */
final readonly class DoctrineContractRepository implements ContractRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function find(string $id): ?Contract
    {
        return $this->entityManager->find(Contract::class, $id);
    }

    #[Override]
    public function add(Contract $contract): void
    {
        $this->entityManager->persist($contract);
    }

    #[Override]
    public function ofParty(string $party): array
    {
        /** @var list<Contract> */
        return $this->contracts()
            ->where('contract.party = :party AND LENGTH(contract.party) = LENGTH(:party)')
            ->setParameter('party', $party)
            ->orderBy('contract.draftedAt', 'ASC')
            ->addOrderBy('contract.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function signersOf(string $contractId): array
    {
        /** @var list<Signer> $stored */
        $stored = $this->entityManager->getRepository(Signer::class)->findBy(['contractId' => $contractId]);
        $signers = [...$stored, ...$this->staged(Signer::class, static fn (Signer $signer): bool => $signer->contractId === $contractId)];
        usort($signers, static fn (Signer $a, Signer $b): int => $a->position <=> $b->position);

        return $signers;
    }

    #[Override]
    public function addSigner(Signer $signer): void
    {
        $this->entityManager->persist($signer);
    }

    #[Override]
    public function signerByTokenHash(string $tokenHash): ?Signer
    {
        return $this->entityManager->getRepository(Signer::class)->findOneBy(['tokenHash' => $tokenHash]);
    }

    #[Override]
    public function signersWithReference(string $reference): array
    {
        /** @var list<Signer> */
        return $this->entityManager->createQueryBuilder()
            ->select('signer')
            ->from(Signer::class, 'signer')
            ->where('signer.reference = :reference AND LENGTH(signer.reference) = LENGTH(:reference)')
            ->setParameter('reference', $reference)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function journalOf(string $contractId): array
    {
        /** @var list<JournalEntry> $stored */
        $stored = $this->entityManager->getRepository(JournalEntry::class)->findBy(['contractId' => $contractId]);
        $journal = [...$stored, ...$this->staged(JournalEntry::class, static fn (JournalEntry $entry): bool => $entry->contractId === $contractId)];
        usort($journal, static fn (JournalEntry $a, JournalEntry $b): int => $a->line <=> $b->line);

        return $journal;
    }

    #[Override]
    public function record(JournalEntry $entry): void
    {
        $this->entityManager->persist($entry);
    }

    #[Override]
    public function signersToRemind(DateTimeImmutable $requestedBefore, DateTimeImmutable $at, int $limit): array
    {
        // A signer holds a link only while their contract awaits signatures: signing, declining, withdrawing and the
        // recorded expiry revoke every link. The deadline leaves out a contract whose expiry is not recorded yet.
        /** @var list<Signer> */
        return $this->entityManager->createQueryBuilder()
            ->select('signer')
            ->from(Signer::class, 'signer')
            ->innerJoin(Contract::class, 'contract', 'WITH', 'contract.id = signer.contractId')
            ->where('signer.tokenHash IS NOT NULL')
            ->andWhere('signer.requestedAt <= :before')
            ->andWhere('contract.signingDeadline > :at')
            ->setParameter('before', $requestedBefore, 'datetime_utc_immutable')
            ->setParameter('at', $at, 'datetime_utc_immutable')
            ->orderBy('signer.requestedAt', 'ASC')
            ->addOrderBy('signer.contractId', 'ASC')
            ->addOrderBy('signer.position', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function pastDeadline(DateTimeImmutable $at, int $limit): array
    {
        /** @var list<Contract> */
        return $this->contracts()
            ->where('contract.signingDeadline <= :at')
            ->andWhere('contract.completedAt IS NULL')
            ->andWhere('contract.declinedAt IS NULL')
            ->andWhere('contract.terminatedAt IS NULL')
            ->andWhere('contract.expiredAt IS NULL')
            ->setParameter('at', $at, 'datetime_utc_immutable')
            ->orderBy('contract.signingDeadline', 'ASC')
            ->addOrderBy('contract.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    #[Override]
    public function endingBetween(DateTimeImmutable $from, DateTimeImmutable $until, int $limit): array
    {
        // Only a completed contract has an end.
        /** @var list<Contract> */
        return $this->contracts()
            ->where('contract.endsAt >= :from AND contract.endsAt < :until')
            ->andWhere('contract.terminatedAt IS NULL')
            ->andWhere('contract.remindedFor IS NULL OR contract.remindedFor <> contract.endsAt')
            ->setParameter('from', $from, 'datetime_utc_immutable')
            ->setParameter('until', $until, 'datetime_utc_immutable')
            ->orderBy('contract.endsAt', 'ASC')
            ->addOrderBy('contract.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @template T of object
     *
     * @param class-string<T>   $class
     * @param callable(T): bool $belongs
     *
     * @return list<T>
     */
    private function staged(string $class, callable $belongs): array
    {
        $staged = [];

        foreach ($this->entityManager->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof $class && $belongs($entity)) {
                $staged[] = $entity;
            }
        }

        return $staged;
    }

    private function contracts(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('contract')->from(Contract::class, 'contract');
    }
}
