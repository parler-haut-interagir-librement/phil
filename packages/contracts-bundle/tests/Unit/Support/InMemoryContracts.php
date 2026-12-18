<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Tests\Unit\Support;

use DateTimeImmutable;
use Override;
use Phil\ContractsBundle\Domain\Contract\ContractRepository;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\JournalEntry;
use Phil\ContractsBundle\Domain\Model\Signer;
use ReflectionProperty;

/**
 * The repository in memory, with the selections of the Doctrine adapter.
 */
final class InMemoryContracts implements ContractRepository
{
    /** @var array<string, Contract> */
    public array $contracts = [];

    /** @var list<Signer> */
    public array $signers = [];

    /** @var list<JournalEntry> */
    public array $journal = [];

    #[Override]
    public function find(string $id): ?Contract
    {
        return $this->contracts[$id] ?? null;
    }

    #[Override]
    public function add(Contract $contract): void
    {
        $this->contracts[$contract->id] = $contract;
    }

    #[Override]
    public function ofParty(string $party): array
    {
        return array_values(array_filter($this->contracts, static fn (Contract $contract): bool => $contract->party === $party));
    }

    #[Override]
    public function signersOf(string $contractId): array
    {
        return array_values(array_filter($this->signers, static fn (Signer $signer): bool => $signer->contractId === $contractId));
    }

    #[Override]
    public function addSigner(Signer $signer): void
    {
        $this->signers[] = $signer;
    }

    #[Override]
    public function signerByTokenHash(string $tokenHash): ?Signer
    {
        foreach ($this->signers as $signer) {
            if ($this->tokenHash($signer) === $tokenHash) {
                return $signer;
            }
        }

        return null;
    }

    #[Override]
    public function signersWithReference(string $reference): array
    {
        return array_values(array_filter($this->signers, static fn (Signer $signer): bool => $signer->reference === $reference));
    }

    #[Override]
    public function journalOf(string $contractId): array
    {
        return array_values(array_filter($this->journal, static fn (JournalEntry $entry): bool => $entry->contractId === $contractId));
    }

    #[Override]
    public function record(JournalEntry $entry): void
    {
        $this->journal[] = $entry;
    }

    #[Override]
    public function signersToRemind(DateTimeImmutable $requestedBefore, DateTimeImmutable $at, int $limit): array
    {
        $due = array_filter($this->signers, fn (Signer $signer): bool => $signer->hasLink() && $signer->requestedAt() <= $requestedBefore && $this->contracts[$signer->contractId]->signingDeadline() > $at);

        return \array_slice(array_values($due), 0, $limit);
    }

    #[Override]
    public function pastDeadline(DateTimeImmutable $at, int $limit): array
    {
        $past = array_filter($this->contracts, static fn (Contract $contract): bool => $contract->signingDeadline() instanceof DateTimeImmutable && $contract->signingDeadline() <= $at && !$contract->completedAt() instanceof DateTimeImmutable && !$contract->declinedAt() instanceof DateTimeImmutable && !$contract->terminatedAt() instanceof DateTimeImmutable && !$contract->expiredAt() instanceof DateTimeImmutable);

        return \array_slice(array_values($past), 0, $limit);
    }

    #[Override]
    public function endingBetween(DateTimeImmutable $from, DateTimeImmutable $until, int $limit): array
    {
        $ending = array_filter($this->contracts, static fn (Contract $contract): bool => $contract->endsAt() instanceof DateTimeImmutable && $contract->endsAt() >= $from && $contract->endsAt() < $until && !$contract->terminatedAt() instanceof DateTimeImmutable && !$contract->remindedForCurrentEnd());

        return \array_slice(array_values($ending), 0, $limit);
    }

    private function tokenHash(Signer $signer): ?string
    {
        $hash = new ReflectionProperty(Signer::class, 'tokenHash')->getValue($signer);
        \assert(null === $hash || \is_string($hash));

        return $hash;
    }
}
