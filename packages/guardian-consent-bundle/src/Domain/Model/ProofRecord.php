<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\GuardianConsent\Actor;
use Phil\GuardianConsent\ConsentProof;
use Phil\GuardianConsent\Decision;
use Phil\GuardianConsent\Exception\GuardianConsentException;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Domain\Exception\UnreadableRecord;
use ValueError;

/**
 * A dated proof of one decision on one feature. Proofs are only added; the sequence keeps the order they were added
 * in, which decides the latest one of a feature when several share an instant, as one answer's proofs do.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_guardian_consent_proof_id', columns: ['id'])]
#[ORM\Index(name: 'phil_guardian_consent_proof_member', columns: ['member_id'])]
#[ORM\Index(name: 'phil_guardian_consent_proof_guardian', columns: ['guardian_id'])]
final class ProofRecord
{
    public const string TABLE = 'phil_guardian_consent_proof';

    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    #[ORM\Column(name: 'sequence', type: 'bigint')]
    public private(set) int|string|null $sequence = null;

    private function __construct(
        #[ORM\Column(name: 'id', length: 22)]
        public readonly string $id,
        #[ORM\Column(name: 'member_id', length: 255)]
        public readonly string $member,
        #[ORM\Column(name: 'feature', length: 64)]
        public readonly string $feature,
        #[ORM\Column(name: 'decision', length: 16)]
        public readonly string $decision,
        #[ORM\Column(name: 'actor', length: 16)]
        public readonly string $actor,
        #[ORM\Column(name: 'guardian_id', length: 255, nullable: true)]
        public readonly ?string $guardian,
        #[ORM\Column(name: 'notice', length: 64, nullable: true)]
        public readonly ?string $notice,
        #[ORM\Column(name: 'request_id', length: 22, nullable: true)]
        public readonly ?string $request,
        #[ORM\Column(name: 'recorded_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $recordedAt,
    ) {
    }

    public static function of(ConsentProof $proof): self
    {
        return new self(
            $proof->id,
            $proof->member->value,
            $proof->feature->name,
            $proof->decision->value,
            $proof->actor->value,
            $proof->guardian?->value,
            $proof->notice?->value,
            $proof->requestId,
            $proof->recordedAt,
        );
    }

    /**
     * @throws UnreadableRecord when the row no longer reads as a proof
     */
    public function toProof(): ConsentProof
    {
        try {
            return new ConsentProof(
                $this->id,
                new MemberId($this->member),
                new Feature($this->feature),
                Decision::from($this->decision),
                Actor::from($this->actor),
                null === $this->guardian ? null : new GuardianId($this->guardian),
                null === $this->notice ? null : new NoticeVersion($this->notice),
                $this->request,
                $this->recordedAt,
            );
        } catch (GuardianConsentException|ValueError $error) {
            throw UnreadableRecord::in(self::TABLE, $error);
        }
    }
}
