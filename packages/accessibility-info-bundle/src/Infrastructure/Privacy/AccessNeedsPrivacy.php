<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Infrastructure\Privacy;

use Override;
use Phil\AccessibilityInfoBundle\Application\AccessNeedsVault;
use Phil\AccessibilityInfoBundle\Domain\Exception\InvalidAccessNeeds;
use Phil\AccessibilityInfoBundle\Infrastructure\Doctrine\AccessibilityInfoTables;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The access needs' part of an access or erasure request, the data subject being the participant: the export opens the
 * needs they declared for every venue and event, and says which no longer open; the erasure deletes them all, sealed.
 * Run twice, it reports the same.
 */
final readonly class AccessNeedsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'accessibility_info';

    public function __construct(
        private AccessNeedsVault $vault,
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
        try {
            $declared = $this->vault->everythingOf($subject->value);
        } catch (InvalidAccessNeeds) {
            return [];
        }

        $rows = [];

        foreach ($declared as $key => $needs) {
            $rows[] = ['key' => (string) $key, 'readable' => null !== $needs, ...($needs?->toArray() ?? [])];
        }

        return [] === $rows ? [] : ['access_needs' => $rows];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->vault->forget($subject->value);
        } catch (InvalidAccessNeeds) {
            // Too long for a participant: the bundle never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [AccessibilityInfoTables::ACCESS_NEEDS => ErasureEffect::Deleted]);
    }
}
