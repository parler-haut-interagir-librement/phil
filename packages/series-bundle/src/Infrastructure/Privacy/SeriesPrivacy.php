<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Infrastructure\Privacy;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\SeriesBundle\Application\ReaderPrivacy;
use Phil\SeriesBundle\Domain\Exception\InvalidSeries;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\SeriesStart;

/**
 * The series' part of an access or erasure request, the data subject being the member: the export lists the series
 * they started and the targets they read; the erasure deletes both. A subject that cannot be a member has nothing
 * here. Run twice, it reports the same.
 */
final readonly class SeriesPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'series';

    public function __construct(
        private ReaderPrivacy $readers,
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
            $data = $this->readers->export($subject->value);
        } catch (InvalidSeries) {
            return [];
        }

        return array_filter($data, static fn (array $rows): bool => [] !== $rows);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->readers->forget($subject->value);
        } catch (InvalidSeries) {
            // Not a member identifier: the package never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [
            SeriesStart::TABLE => ErasureEffect::Deleted,
            Reading::TABLE => ErasureEffect::Deleted,
        ]);
    }
}
