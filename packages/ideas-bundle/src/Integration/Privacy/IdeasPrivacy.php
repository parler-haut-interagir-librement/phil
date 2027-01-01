<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Integration\Privacy;

use Override;
use Phil\IdeasBundle\Application\IdeasMaintenance;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Model\Consultation;
use Phil\IdeasBundle\Domain\Model\Idea;
use Phil\IdeasBundle\Domain\Model\IdeaUpdate;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The ideas' part of an access or erasure request, the data subject being the member. The export gives the ideas they
 * wrote, those they support, and their status changes, responses and consultations as a moderator. The erasure: their
 * supports are deleted and the counts read again; the rest stays on the board, given to the stand-in. A subject that
 * cannot be a member — an email address, an empty string — has nothing here. Run twice, it reports the same.
 */
final readonly class IdeasPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'ideas';

    public function __construct(
        private IdeasMaintenance $maintenance,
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
            $data = $this->maintenance->export($subject->value);
        } catch (InvalidIdea) {
            return [];
        }

        return array_filter($data, static fn (array $rows): bool => [] !== $rows);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->maintenance->forgetMember($subject->value);
        } catch (InvalidIdea) {
            // Not a member identifier: the package never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [
            Support::TABLE => ErasureEffect::Deleted,
            Idea::TABLE.'.author' => ErasureEffect::Pseudonymised,
            IdeaUpdate::TABLE.'.author' => ErasureEffect::Pseudonymised,
            Idea::TABLE.'.responded_by' => ErasureEffect::Pseudonymised,
            Consultation::TABLE.'.opened_by' => ErasureEffect::Pseudonymised,
            Consultation::TABLE.'.closed_by' => ErasureEffect::Pseudonymised,
        ]);
    }
}
