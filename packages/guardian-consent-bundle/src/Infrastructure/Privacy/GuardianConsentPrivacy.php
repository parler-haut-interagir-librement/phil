<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Infrastructure\Privacy;

use Override;
use Phil\GuardianConsent\Contract\SubjectRights;
use Phil\GuardianConsent\Contract\Transactions;
use Phil\GuardianConsentBundle\Application\Contract\GuardianIdentifiers;
use Phil\GuardianConsentBundle\Domain\Model\MinorRecord;
use Phil\GuardianConsentBundle\Domain\Model\ProofRecord;
use Phil\GuardianConsentBundle\Domain\Model\RequestRecord;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The parental consents' part of an access or erasure request of phil/privacy-bundle.
 *
 * A data subject is read as the library reads it, a member and a guardian alike; a subject that is an address, as a
 * person without an account is, is read as the guardian that address names. As a member, everything about them is
 * erased; as a guardian, the requests sent to them go, and the proofs of their decisions stay, the member's, without
 * their name. Running it again finds nothing more and reports the same.
 */
final readonly class GuardianConsentPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'guardian_consent';

    public function __construct(
        private SubjectRights $rights,
        private GuardianIdentifiers $guardians,
        private Transactions $transactions,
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
        return $this->rights->export($this->subject($subject));
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->transactions->run(fn (): int => $this->rights->erase($this->subject($subject)));

        return ErasureReport::of(self::MODULE, [
            MinorRecord::TABLE => ErasureEffect::Deleted,
            RequestRecord::TABLE => ErasureEffect::Deleted,
            ProofRecord::TABLE => ErasureEffect::Redacted,
        ]);
    }

    private function subject(DataSubject $subject): string
    {
        return str_contains($subject->value, '@') ? $this->guardians->of($subject->value)->value : $subject->value;
    }
}
