<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Privacy;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\VerificationMarks\Exception\VerificationMarksExceptionInterface;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarks\VerificationMarks;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksTables;

/**
 * The marks' part of an access or erasure request of phil/privacy-bundle, the data subject being the member's
 * identifier and the member's own subject of the configured type.
 *
 * The export gives every mark the member held, revoked ones included, and every mark they issued or revoked as a
 * verifier, as `Mark::toArray()` writes them. The erasure deletes the member's marks and pending domain challenges, then
 * takes their name off the marks they issued or revoked: those marks stay with their subjects. Running it again finds
 * nothing more and reports the same.
 */
final readonly class VerificationMarksPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'verification_marks';

    public function __construct(
        private VerificationMarks $marks,
        private string $subjectType,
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
        $member = $this->subject($subject);

        if (!$member instanceof SubjectRef) {
            return [];
        }

        return array_filter([
            'marks' => array_map(static fn (Mark $mark): array => $mark->toArray(), $this->marks->historyOf($member)),
            'issued_or_revoked' => array_map(static fn (Mark $mark): array => $mark->toArray(), $this->marks->exportOf($member->id)),
        ]);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->subject($subject);

        if ($member instanceof SubjectRef) {
            $this->marks->forgetSubject($member);
            $this->marks->forgetMember($member->id);
        }

        return ErasureReport::of(self::MODULE, [
            VerificationMarksTables::MARKS => ErasureEffect::Deleted,
            VerificationMarksTables::CHALLENGES => ErasureEffect::Deleted,
            VerificationMarksTables::MARKS.'.issuer' => ErasureEffect::Anonymised,
        ]);
    }

    /**
     * The member's subject, or null for an identifier no member can have.
     */
    private function subject(DataSubject $subject): ?SubjectRef
    {
        try {
            return new SubjectRef($this->subjectType, $subject->value);
        } catch (VerificationMarksExceptionInterface) {
            return null;
        }
    }
}
