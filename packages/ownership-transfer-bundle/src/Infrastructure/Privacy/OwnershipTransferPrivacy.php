<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Privacy;

use Override;
use Phil\OwnershipTransfer\Exception\OwnershipTransferExceptionInterface;
use Phil\OwnershipTransfer\Identifier;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferTables;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The transfers' part of an access or erasure request of phil/privacy-bundle, the data subject being the member's
 * identifier.
 *
 * The export gives every transfer the member gave, received or settled, as `Transfer::toArray()` writes it. The erasure
 * cancels the offers the member made or received, then takes their name off every transfer: the transfers stay, so the
 * history of each resource keeps its dates and statuses for its other owners. Running it again finds nothing more and
 * reports the same.
 */
final readonly class OwnershipTransferPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'ownership_transfer';

    public function __construct(
        private OwnershipTransfers $transfers,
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
        $member = $this->member($subject);
        $transfers = null === $member ? [] : $this->transfers->exportOf($member);

        return [] === $transfers ? [] : ['transfers' => $transfers];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->member($subject);

        if (null !== $member) {
            $this->transfers->forgetMember($member);
        }

        return ErasureReport::of(self::MODULE, [OwnershipTransferTables::TRANSFERS => ErasureEffect::Anonymised]);
    }

    /**
     * The member a subject names, or null for an identifier no member can have.
     */
    private function member(DataSubject $subject): ?string
    {
        try {
            return Identifier::member($subject->value);
        } catch (OwnershipTransferExceptionInterface) {
            return null;
        }
    }
}
