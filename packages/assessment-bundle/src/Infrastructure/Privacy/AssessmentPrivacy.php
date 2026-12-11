<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Infrastructure\Privacy;

use Override;
use Phil\Assessment\Format\AssessmentFormat;
use Phil\Assessment\Format\AttemptFormat;
use Phil\AssessmentBundle\Domain\Repository\AssessmentRepository;
use Phil\AssessmentBundle\Domain\Repository\AttemptRepository;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * A person's assessment data in the export and the erasure of phil/privacy-bundle: their attempts — each answer, its
 * instant, its certainty and the marks given by hand — and their accommodations. The erasure deletes them; the
 * statistics of the questions read only the attempts that remain.
 */
final readonly class AssessmentPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'assessment';

    public function __construct(
        private AttemptRepository $attempts,
        private AssessmentRepository $assessments,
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
        $export = [];
        $attempts = $this->attempts->ofPerson($subject->value);
        $accommodations = $this->assessments->accommodationsOf($subject->value);

        if ([] !== $attempts) {
            $export['attempts'] = array_map(AttemptFormat::toArray(...), $attempts);
        }

        foreach ($accommodations as $assessment => $accommodation) {
            $export['accommodations'][] = ['assessment' => $assessment, ...AssessmentFormat::accommodationToArray($accommodation)];
        }

        return $export;
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->attempts->eraseOfPerson($subject->value);
        $this->assessments->eraseAccommodationsOf($subject->value);

        return ErasureReport::of(self::MODULE, [
            'phil_assessment_attempts' => ErasureEffect::Deleted,
            'phil_assessment_accommodations' => ErasureEffect::Deleted,
        ]);
    }
}
