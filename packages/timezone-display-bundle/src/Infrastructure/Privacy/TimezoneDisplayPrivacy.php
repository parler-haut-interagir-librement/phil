<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Privacy;

use DateTimeZone;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;
use Phil\TimezoneDisplayBundle\Infrastructure\Doctrine\TimezoneDisplayTables;

/**
 * The account's zone in an access or erasure request of phil/privacy-bundle, the data subject being the account's
 * identifier: the export gives the zone and whether the offer was declined, the erasure deletes both. Running it again
 * finds nothing more and reports the same.
 */
final readonly class TimezoneDisplayPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'timezone_display';

    public function __construct(
        private AccountTimeZoneStoreInterface $store,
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
        $zone = $this->store->zoneOf($subject->value);
        $declined = $this->store->hasDeclined($subject->value);

        if (!$zone instanceof DateTimeZone && !$declined) {
            return [];
        }

        return ['time_zone' => $zone?->getName(), 'offer_declined' => $declined];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->store->forget($subject->value);

        return ErasureReport::of(self::MODULE, [TimezoneDisplayTables::ACCOUNTS => ErasureEffect::Deleted]);
    }
}
