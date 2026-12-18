<?php

declare(strict_types=1);

namespace Phil\ContractsBundle\Infrastructure\Privacy;

use DateTimeImmutable;
use DateTimeInterface;
use Override;
use Phil\ContractsBundle\Domain\Contract\ContractRepository;
use Phil\ContractsBundle\Domain\Model\Contract;
use Phil\ContractsBundle\Domain\Model\Signer;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The contracts' part of an access request, the data subject being the application's identifier of the person: the
 * contracts they are the party to, and each signature they gave or refused, with where it came from. Links are left
 * out: only their hash is kept, and it is not information about the person.
 */
final readonly class ContractPrivacy implements PersonalDataExporter
{
    public const string MODULE = 'contracts';

    public function __construct(
        private ContractRepository $contracts,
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
        $party = array_map(static fn (Contract $contract): array => [
            'contract' => $contract->id,
            'title' => $contract->title,
            'drafted_at' => self::date($contract->draftedAt),
            'completed_at' => self::date($contract->completedAt()),
            'ends_at' => self::date($contract->endsAt()),
        ], $this->contracts->ofParty($subject->value));
        $signatures = array_map(static fn (Signer $signer): array => [
            'contract' => $signer->contractId,
            'role' => $signer->role,
            'name' => $signer->name,
            'email' => $signer->email,
            'opened_at' => self::date($signer->openedAt()),
            'signed_at' => self::date($signer->signedAt()),
            'signed_name' => $signer->signedName(),
            'declined_at' => self::date($signer->declinedAt()),
            'decline_reason' => $signer->declineReason(),
            'ip' => $signer->ip(),
            'user_agent' => $signer->userAgent(),
        ], $this->contracts->signersWithReference($subject->value));

        if ([] === $party && [] === $signatures) {
            return [];
        }

        return ['party_to' => $party, 'signatures' => $signatures];
    }

    private static function date(?DateTimeImmutable $date): ?string
    {
        return $date?->format(DateTimeInterface::ATOM);
    }
}
