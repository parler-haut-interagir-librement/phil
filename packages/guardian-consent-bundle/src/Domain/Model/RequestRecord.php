<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Exception\GuardianConsentException;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Domain\Exception\UnreadableRecord;

/**
 * A request sent to a guardian, kept until it is answered, withdrawn or erased. It is the only record that holds the
 * guardian's address, and the hash of its token, never the token.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_guardian_consent_request_member', columns: ['member_id'])]
#[ORM\Index(name: 'phil_guardian_consent_request_guardian', columns: ['guardian_id'])]
#[ORM\Index(name: 'phil_guardian_consent_request_expiry', columns: ['expires_at'])]
final class RequestRecord
{
    public const string TABLE = 'phil_guardian_consent_request';

    /**
     * @param array<array-key, mixed> $features the names of the features, as the JSON column gives them back
     */
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 22)]
        public readonly string $id,
        #[ORM\Column(name: 'member_id', length: 255)]
        public readonly string $member,
        #[ORM\Column(name: 'guardian_id', length: 255)]
        public readonly string $guardian,
        #[ORM\Column(name: 'guardian_email', length: 254)]
        public readonly string $guardianEmail,
        #[ORM\Column(name: 'features', type: 'json')]
        public readonly array $features,
        #[ORM\Column(name: 'notice', length: 64)]
        public readonly string $notice,
        #[ORM\Column(name: 'requested_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $requestedAt,
        #[ORM\Column(name: 'expires_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $expiresAt,
        #[ORM\Column(name: 'token_hash', length: 81)]
        public readonly string $tokenHash,
    ) {
    }

    public static function of(ConsentRequest $request): self
    {
        return new self(
            $request->id,
            $request->member->value,
            $request->guardian->id->value,
            $request->guardian->email,
            array_map(static fn (Feature $feature): string => $feature->name, $request->features),
            $request->notice->value,
            $request->requestedAt,
            $request->expiresAt,
            $request->tokenHash,
        );
    }

    /**
     * @throws UnreadableRecord when the row no longer reads as a request
     */
    public function toRequest(): ConsentRequest
    {
        try {
            return new ConsentRequest(
                $this->id,
                new MemberId($this->member),
                new Guardian(new GuardianId($this->guardian), $this->guardianEmail),
                array_map(static fn (mixed $name): Feature => new Feature(\is_string($name) ? $name : ''), array_values($this->features)),
                new NoticeVersion($this->notice),
                $this->requestedAt,
                $this->expiresAt,
                $this->tokenHash,
            );
        } catch (GuardianConsentException $guardianConsentException) {
            throw UnreadableRecord::in(self::TABLE, $guardianConsentException);
        }
    }
}
