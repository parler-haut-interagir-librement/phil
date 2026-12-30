<?php

declare(strict_types=1);

namespace Phil\CertificatesBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\CertificatesBundle\Domain\Contract\MemberRecords;
use Phil\CertificatesBundle\Domain\Exception\InvalidValue;
use Phil\CertificatesBundle\Domain\Model\Certificate;
use Phil\CertificatesBundle\Domain\Model\LearningActivity;
use Phil\CertificatesBundle\Domain\ValueObject\MemberId;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The certificates' part of an access or erasure request, the data subject being the holder: the export gives their
 * certificates, with the signed credentials, and their activities of continuing education; the erasure closes the
 * certificates' pages, empties their rows and deletes the activities. A certificate awarded without a holder is found
 * by no request. Run twice, the erasure reports the same.
 */
final readonly class CertificatesPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'certificates';

    public function __construct(
        private MemberRecords $records,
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
        $member = $this->member($subject);

        if (!$member instanceof MemberId) {
            return [];
        }

        return array_filter([
            'certificates' => array_map(static fn (Certificate $certificate): array => [
                'code' => $certificate->code->formatted(),
                'course' => $certificate->course->name,
                'name' => $certificate->recipientName,
                'awarded_at' => $certificate->awardedAt->format(DateTimeInterface::ATOM),
                'valid_until' => $certificate->validUntil?->format(DateTimeInterface::ATOM),
                'revoked_at' => $certificate->revokedAt?->format(DateTimeInterface::ATOM),
                'revocation_reason' => $certificate->revocationReason,
                'listed' => $certificate->listed,
                'credential' => $certificate->credential,
            ], $this->records->certificatesOf($member)),
            'activities' => array_map(static fn (LearningActivity $activity): array => [
                'title' => $activity->title,
                'credits' => $activity->credits->formatted(),
                'completed_at' => $activity->completedAt->format(DateTimeInterface::ATOM),
                'course' => $activity->course?->name,
                'source' => $activity->source,
            ], $this->records->activitiesOf($member)),
        ]);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->member($subject);

        if ($member instanceof MemberId) {
            $this->records->erase($member);
        }

        return ErasureReport::of(self::MODULE, [
            Certificate::TABLE => ErasureEffect::Redacted,
            LearningActivity::TABLE => ErasureEffect::Deleted,
        ]);
    }

    private function member(DataSubject $subject): ?MemberId
    {
        try {
            return MemberId::fromString($subject->value);
        } catch (InvalidValue) {
            return null;
        }
    }
}
