<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Infrastructure\Privacy;

use Override;
use Phil\CommentsBundle\Application\MemberComments;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Domain\Model\Thread;
use Phil\DoctrineBehaviours\Version\RecordVersion;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\Resource\InvalidResource;
use Phil\Resource\ResourceReference;

/**
 * The comments' part of an access or erasure request, the data subject being the reference the `AuthorProvider` gives,
 * `user:42`. A subject that is no reference has nothing here. Run twice, the erasure reports the same.
 */
final readonly class CommentsPrivacy implements PersonalDataEraser, PersonalDataExporter
{
    public const string MODULE = 'comments';

    public function __construct(
        private MemberComments $members,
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

        return $member instanceof ResourceReference ? array_filter($this->members->export($member)) : [];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->member($subject);

        if ($member instanceof ResourceReference) {
            $this->members->forget($member);
        }

        return ErasureReport::of(self::MODULE, [
            Comment::TABLE.'.author' => ErasureEffect::Pseudonymised,
            Thread::TABLE.'.author' => ErasureEffect::Pseudonymised,
            RecordVersion::TABLE => ErasureEffect::Deleted,
        ]);
    }

    private function member(DataSubject $subject): ?ResourceReference
    {
        try {
            return ResourceReference::fromString($subject->value);
        } catch (InvalidResource) {
            return null;
        }
    }
}
