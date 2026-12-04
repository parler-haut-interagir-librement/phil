<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Privacy;

use Override;
use Phil\IdentityProviderBundle\Application\AccountErasure;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The provider's part of an access or erasure request of phil/privacy-bundle, the data subject being the identifier of
 * an account, the one `AccountUser::getUserIdentifier()` gives: `AccountErasure` gives out and erases what the provider
 * holds of it. The account's row is pseudonymised, its identifier kept for the journal and the other bundles; every
 * other row of the account is deleted. Running it again finds nothing more and reports the same.
 */
final readonly class IdentityPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'identity_provider';

    public function __construct(
        private AccountErasure $erasure,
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
        return $this->names($subject) ? $this->erasure->export($subject->value) : [];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        if ($this->names($subject)) {
            $this->erasure->erase($subject->value);
        }

        return ErasureReport::of(self::MODULE, [Account::TABLE => ErasureEffect::Pseudonymised] + array_fill_keys($this->erasure->deletedTables(), ErasureEffect::Deleted));
    }

    /**
     * Whether the subject can be the identifier of an account.
     */
    private function names(DataSubject $subject): bool
    {
        return 1 === preg_match(Account::ID_PATTERN, $subject->value);
    }
}
