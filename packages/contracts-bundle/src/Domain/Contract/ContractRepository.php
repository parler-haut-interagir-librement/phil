<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\JournalEntry;
use Phil\ContractsBundle\Domain\Model\Signer;

/**
 * The contracts, their signers and their journals. Adding stages a change; the application flushes its unit of work.
 */
interface ContractRepository
{
    public function find(string $id): ?Contract;

    public function add(Contract $contract): void;

    /**
     * @return list<Contract> the party's contracts, oldest first
     */
    public function ofParty(string $party): array;

    /**
     * @return list<Signer> the contract's signers, in the signing order
     */
    public function signersOf(string $contractId): array;

    public function addSigner(Signer $signer): void;

    public function signerByTokenHash(string $tokenHash): ?Signer;

    /**
     * @return list<Signer> the signers the application knows by this reference, whatever their contract, in no order
     */
    public function signersWithReference(string $reference): array;

    /**
     * @return list<JournalEntry> the contract's journal, in the order it was written
     */
    public function journalOf(string $contractId): array;

    public function record(JournalEntry $entry): void;

    /**
     * The signers holding a link sent at or before `$requestedBefore`, whose contract's deadline is after `$at`, the
     * longest waiting first.
     *
     * @return list<Signer>
     */
    public function signersToRemind(DateTimeImmutable $requestedBefore, DateTimeImmutable $at, int $limit): array;

    /**
     * The contracts whose deadline passed at `$at` before every signature, and whose expiry is not recorded yet.
     *
     * @return list<Contract>
     */
    public function pastDeadline(DateTimeImmutable $at, int $limit): array;

    /**
     * The contracts in force whose end falls in `[$from, $until)` and whose parties were not reminded of that end yet,
     * by their end.
     *
     * @return list<Contract>
     */
    public function endingBetween(DateTimeImmutable $from, DateTimeImmutable $until, int $limit): array;
}
