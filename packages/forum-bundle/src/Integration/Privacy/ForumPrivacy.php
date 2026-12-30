<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Integration\Privacy;

use Override;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\ForumBundle\Application\ForumMaintenance;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\ReadMark;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Domain\Model\Vote;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The forums' part of an access or erasure request, the data subject being the member: the export gives their threads
 * and replies with the former texts, the erasure is `ForumMaintenance::forgetMember()`. A subject that cannot be a
 * member — an email address, an empty string — has nothing here. Run twice, the erasure reports the same.
 */
final readonly class ForumPrivacy implements PersonalDataEraser, PersonalDataExporter
{
    public const string MODULE = 'forum';

    public function __construct(
        private ForumMaintenance $maintenance,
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
            return array_filter($this->maintenance->exportMember($subject->value));
        } catch (InvalidForum) {
            return [];
        }
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->maintenance->forgetMember($subject->value);
        } catch (InvalidForum) {
            // Not a member identifier: the forums never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [
            Thread::TABLE.'.author' => ErasureEffect::Pseudonymised,
            Post::TABLE.'.author' => ErasureEffect::Pseudonymised,
            RecordVersion::TABLE => ErasureEffect::Deleted,
            Vote::TABLE => ErasureEffect::Deleted,
            ReadMark::TABLE => ErasureEffect::Deleted,
        ]);
    }
}
