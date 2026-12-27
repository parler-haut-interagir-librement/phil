<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Infrastructure\Privacy;

use Override;
use Phil\LocaleBundle\Domain\Repository\AccountLocaleRepository;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The account's language in an access or erasure request of phil/privacy-bundle, the data subject being the account's
 * identifier. Erasing twice reports the same.
 */
final readonly class LocalePrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'locale';

    public function __construct(
        private AccountLocaleRepository $locales,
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
        $locale = $this->locales->localeOf($subject->value);

        return null === $locale ? [] : ['language' => $locale];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->locales->forget($subject->value);

        return ErasureReport::of(self::MODULE, ['phil_locale_account' => ErasureEffect::Deleted]);
    }
}
