<?php

declare(strict_types=1);

namespace Phil\Invitations;

use DateTimeImmutable;
use Phil\Invitations\Exception\InvalidInvitation;

/**
 * An invitation as the store holds it: who sent it, to what scope, what accepting gives, until when, and how often it
 * was used. A personal invitation keeps the keyed hash of its address, never the address; a shared one keeps the
 * domains it allows.
 *
 * Moments compare by order, never by equality.
 */
final readonly class Invitation
{
    public const int MAX_USES = 10_000;

    public const int MAX_DOMAINS = 16;

    /**
     * @var list<string>
     */
    public array $allowedDomains;

    /**
     * @param list<string> $allowedDomains
     */
    public function __construct(
        public string $id,
        public InvitationKind $kind,
        public string $scope,
        public string $inviter,
        public Grant $grant,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $expiresAt,
        public ?string $addressHash = null,
        public int $maxUses = 1,
        array $allowedDomains = [],
        public int $uses = 0,
        public int $resends = 0,
        public ?DateTimeImmutable $revokedAt = null,
        public ?DateTimeImmutable $declinedAt = null,
    ) {
        Identifier::invitation($id);
        Identifier::scope($scope);
        Identifier::member($inviter);

        if ($expiresAt <= $createdAt) {
            throw InvalidInvitation::because('An invitation expires after it is created.');
        }

        if (InvitationKind::Personal === $kind && (null === $addressHash || 1 !== $maxUses || [] !== $allowedDomains)) {
            throw InvalidInvitation::because('A personal invitation holds the hash of its address, one use and no domain.');
        }

        if (InvitationKind::Shared === $kind && null !== $addressHash) {
            throw InvalidInvitation::because('A shared invitation holds no address.');
        }

        if ($maxUses < 1 || $maxUses > self::MAX_USES) {
            throw InvalidInvitation::because(\sprintf('An invitation is used 1 to %d times.', self::MAX_USES));
        }

        if ($uses < 0 || $uses > $maxUses || $resends < 0) {
            throw InvalidInvitation::because('An invitation is used from zero up to its number of uses, and sent again zero times or more.');
        }

        if (\count($allowedDomains) > self::MAX_DOMAINS) {
            throw InvalidInvitation::because(\sprintf('A shared invitation allows %d domains at the most.', self::MAX_DOMAINS));
        }

        $domains = [];

        foreach ($allowedDomains as $domain) {
            $domains[EmailAddress::domain($domain)] = true;
        }

        $this->allowedDomains = array_keys($domains);
    }

    public function statusAt(DateTimeImmutable $now): InvitationStatus
    {
        return match (true) {
            $this->revokedAt instanceof DateTimeImmutable => InvitationStatus::Revoked,
            $this->declinedAt instanceof DateTimeImmutable => InvitationStatus::Declined,
            InvitationKind::Personal === $this->kind && 0 < $this->uses => InvitationStatus::Accepted,
            $this->uses >= $this->maxUses => InvitationStatus::Full,
            $now >= $this->expiresAt => InvitationStatus::Expired,
            default => InvitationStatus::Pending,
        };
    }

    /**
     * Whether a person with this verified domain may accept: always, when the invitation allows every domain.
     */
    public function allowsDomain(string $domain): bool
    {
        return [] === $this->allowedDomains || \in_array($domain, $this->allowedDomains, true);
    }
}
