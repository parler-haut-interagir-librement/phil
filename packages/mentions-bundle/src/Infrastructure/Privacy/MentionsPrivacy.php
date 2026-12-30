<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\MentionsBundle\Domain\Contract\MemberMentions;
use Phil\MentionsBundle\Domain\Model\RecordedMention;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\Resource\InvalidResource;
use Phil\Resource\ResourceReference;

/**
 * The mentions' part of an access or erasure request, the data subject being the member, by their reference, `user:42`,
 * or by the identifier alone, `42`, of the account kind. The export gives where they are mentioned, without who wrote
 * it, and whom they mentioned; the erasure deletes the mentions of the member and gives those they wrote to a stand-in.
 * Run twice, it reports the same.
 */
final readonly class MentionsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'mentions';

    /** Who the mentions an erased member wrote are given to. */
    public const string STAND_IN = 'member:deleted-member';

    public function __construct(
        private MemberMentions $mentions,
        private string $accountKind = 'user',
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
        $export = ['received' => [], 'written' => []];

        foreach ($this->members($subject) as $member) {
            foreach ($this->mentions->naming($member) as $mention) {
                $at = $mention->createdAt()->format(DateTimeInterface::ATOM);

                if ($mention->author()->equals($member)) {
                    $export['written'][] = ['subject' => $mention->subject()->toString(), 'member' => $mention->member()->toString(), 'at' => $at];
                } elseif ($mention->member()->equals($member)) {
                    $export['received'][] = ['subject' => $mention->subject()->toString(), 'at' => $at];
                }
            }
        }

        return array_filter($export);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        foreach ($this->members($subject) as $member) {
            $this->mentions->eraseMember($member, ResourceReference::fromString(self::STAND_IN));
        }

        return ErasureReport::of(self::MODULE, [
            RecordedMention::TABLE.'.member' => ErasureEffect::Deleted,
            RecordedMention::TABLE.'.author' => ErasureEffect::Pseudonymised,
        ]);
    }

    /**
     * @return non-empty-list<ResourceReference>
     */
    private function members(DataSubject $subject): array
    {
        $members = [ResourceReference::of($this->accountKind, $subject->value)];

        try {
            $members[] = ResourceReference::fromString($subject->value);
        } catch (InvalidResource) {
        }

        return $members;
    }
}
