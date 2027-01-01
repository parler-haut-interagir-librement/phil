<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\Exception\GuardianConsentException;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\Minor;
use Phil\GuardianConsentBundle\Domain\Exception\UnreadableRecord;

/**
 * A member below the age of consent, as phil/guardian-consent keeps them: the day they reach it, never their date of
 * birth. The day is kept as `YYYY-MM-DD`, which sorts as text in every database.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_guardian_consent_minor_due', columns: ['handover_noticed_at', 'consent_age_on'])]
final class MinorRecord
{
    public const string TABLE = 'phil_guardian_consent_minor';

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'member_id', length: 255)]
        public readonly string $member,
        #[ORM\Column(name: 'jurisdiction', length: 8)]
        private string $jurisdiction,
        #[ORM\Column(name: 'consent_age_on', length: 10)]
        private string $consentAgeOn,
        #[ORM\Column(name: 'registered_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $registeredAt,
        #[ORM\Column(name: 'handover_noticed_at', type: 'datetime_utc_immutable', nullable: true)]
        private ?DateTimeImmutable $handoverNoticedAt,
        #[ORM\Column(name: 'handed_over_at', type: 'datetime_utc_immutable', nullable: true)]
        private ?DateTimeImmutable $handedOverAt,
        #[ORM\Column(name: 'handover_tried_at', type: 'datetime_utc_immutable', nullable: true)]
        private ?DateTimeImmutable $handoverTriedAt,
    ) {
    }

    public static function of(Minor $minor): self
    {
        return new self($minor->member->value, $minor->jurisdiction, $minor->consentAgeOn->toString(), $minor->registeredAt, $minor->handoverNoticedAt, $minor->handedOverAt, $minor->handoverTriedAt);
    }

    /**
     * Takes the state of the same member's record, as the library saves it again.
     */
    public function update(Minor $minor): void
    {
        $this->jurisdiction = $minor->jurisdiction;
        $this->consentAgeOn = $minor->consentAgeOn->toString();
        $this->registeredAt = $minor->registeredAt;
        $this->handoverNoticedAt = $minor->handoverNoticedAt;
        $this->handedOverAt = $minor->handedOverAt;
        $this->handoverTriedAt = $minor->handoverTriedAt;
    }

    /**
     * @throws UnreadableRecord when the row no longer reads as a minor
     */
    public function toMinor(): Minor
    {
        try {
            return new Minor(new MemberId($this->member), $this->jurisdiction, CalendarDate::fromString($this->consentAgeOn), $this->registeredAt, $this->handoverNoticedAt, $this->handedOverAt, $this->handoverTriedAt);
        } catch (GuardianConsentException $guardianConsentException) {
            throw UnreadableRecord::in(self::TABLE, $guardianConsentException);
        }
    }
}
