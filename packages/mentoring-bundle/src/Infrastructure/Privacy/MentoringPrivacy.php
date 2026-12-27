<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Infrastructure\Privacy;

use Override;
use Phil\MentoringBundle\Application\Mentoring;
use Phil\MentoringBundle\Domain\Model\Meeting;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Note;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The mentoring's part of an access or erasure request, the data subject being the participant: the export gives their
 * profiles, their mentorships, the meetings of these and the notes they wrote; the erasure deletes the profiles and
 * the notes and withdraws the live mentorships. The closed ones and the meetings survive, being the other person's
 * record too. Run twice, it reports the same.
 */
final readonly class MentoringPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'mentoring';

    public function __construct(
        private Mentoring $mentoring,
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
        return array_filter($this->mentoring->export($subject->value), static fn (array $rows): bool => [] !== $rows);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->mentoring->forget($subject->value);

        return ErasureReport::of(self::MODULE, [
            Profile::TABLE => ErasureEffect::Deleted,
            Note::TABLE => ErasureEffect::Deleted,
            Mentorship::TABLE => ErasureEffect::Survives,
            Meeting::TABLE => ErasureEffect::Survives,
        ]);
    }
}
