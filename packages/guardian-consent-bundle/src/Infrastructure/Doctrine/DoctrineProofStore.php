<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\GuardianConsent\ConsentProof;
use Phil\GuardianConsent\Contract\ProofStore;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsentBundle\Domain\Model\ProofRecord;

/**
 * The proofs in the table `phil_guardian_consent_proof`, read in the order of their sequence. Forgetting a guardian is
 * the one change made to a proof, by an `UPDATE` that leaves every other column as it was.
 */
final readonly class DoctrineProofStore implements ProofStore
{
    public function __construct(
        private EntityManagerInterface $entities,
    ) {
    }

    #[Override]
    public function append(ConsentProof $proof): void
    {
        $record = ProofRecord::of($proof);
        $this->entities->persist($record);

        // A flush that fails closes the entity manager, which forgets the record with the rest.
        $this->entities->flush();
        $this->entities->detach($record);
    }

    #[Override]
    public function ofMember(MemberId $member): array
    {
        return $this->list('proof.member', $member->value);
    }

    #[Override]
    public function ofGuardian(GuardianId $guardian): array
    {
        return $this->list('proof.guardian', $guardian->value);
    }

    #[Override]
    public function removeMember(MemberId $member): int
    {
        /** @var int $removed */
        $removed = $this->entities->createQuery(\sprintf('DELETE FROM %s proof WHERE proof.member = :member', ProofRecord::class))
            ->setParameter('member', $member->value)
            ->execute();

        return $removed;
    }

    #[Override]
    public function forgetGuardian(GuardianId $guardian): int
    {
        /** @var int $forgotten */
        $forgotten = $this->entities->createQuery(\sprintf('UPDATE %s proof SET proof.guardian = NULL WHERE proof.guardian = :guardian', ProofRecord::class))
            ->setParameter('guardian', $guardian->value)
            ->execute();

        return $forgotten;
    }

    /**
     * @return list<ConsentProof>
     */
    private function list(string $field, string $subject): array
    {
        /** @var list<ProofRecord> $records */
        $records = $this->entities->createQuery(\sprintf('SELECT proof FROM %s proof WHERE %s = :subject ORDER BY proof.sequence ASC', ProofRecord::class, $field))
            ->setParameter('subject', $subject)
            ->getResult();

        return array_map(function (ProofRecord $record): ConsentProof {
            $this->entities->detach($record);

            return $record->toProof();
        }, $records);
    }
}
