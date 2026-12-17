<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Infrastructure\Privacy;

use DateTimeImmutable;
use DateTimeInterface;
use Override;
use Phil\MembershipBundle\Domain\Contract\MembershipRepository;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Domain\Model\Membership;
use Phil\MembershipBundle\Domain\Model\MembershipUse;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The memberships' part of an access request, the data subject being the member's identifier: the memberships they
 * hold, with their attached members and uses, and those they are attached to. The card code is left out: it is a
 * bearer token, not information about the person.
 */
final readonly class MembershipPrivacy implements PersonalDataExporter
{
    public const string MODULE = 'membership';

    public function __construct(
        private MembershipRepository $memberships,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $held = array_map($this->held(...), $this->memberships->heldBy($subject->value));
        $attached = array_map(static fn (Membership $membership): array => [
            'membership' => $membership->id,
            'level' => $membership->level(),
            'ends_at' => self::date($membership->endsAt()),
        ], $this->memberships->attaching($subject->value));

        if ([] === $held && [] === $attached) {
            return [];
        }

        return ['memberships' => $held, 'attached_to' => $attached];
    }

    /**
     * @return array<string, mixed>
     */
    private function held(Membership $membership): array
    {
        return [
            'membership' => $membership->id,
            'level' => $membership->level(),
            'source' => $membership->sourceKind->value,
            'source_reference' => $membership->sourceReference,
            'member_since' => self::date($membership->memberSince),
            'continuous_since' => self::date($membership->continuousSince()),
            'ends_at' => self::date($membership->endsAt()),
            'cancelled_at' => self::date($membership->cancelledAt()),
            'attached_members' => array_map(static fn (AttachedMember $attached): string => $attached->member, $this->memberships->attachedTo($membership->id)),
            'uses' => array_map(static fn (MembershipUse $use): array => [
                'usage' => $use->usage,
                'beneficiary' => $use->beneficiary,
                'used_at' => self::date($use->usedAt),
            ], $this->memberships->usesOf($membership->id)),
        ];
    }

    private static function date(?DateTimeImmutable $date): ?string
    {
        return $date?->format(DateTimeInterface::ATOM);
    }
}
