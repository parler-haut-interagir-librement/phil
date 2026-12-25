<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Privacy;

use Override;
use Phil\GroupsBundle\Application\Groups;
use Phil\GroupsBundle\Domain\Exception\InvalidGroup;
use Phil\GroupsBundle\Domain\Model\Attendance;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Meeting;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The groups' part of an access or erasure request, the data subject being the member: the export gives their
 * memberships and their attendance; the erasure deletes both and names `deleted-member` where they created, invited or
 * recorded. A subject that cannot be a member has nothing here. Run twice, it reports the same.
 */
final readonly class GroupsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'groups';

    public function __construct(
        private Groups $groups,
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
            $data = $this->groups->export($subject->value);
        } catch (InvalidGroup) {
            return [];
        }

        return array_filter($data, static fn (array $rows): bool => [] !== $rows);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->groups->forgetMember($subject->value);
        } catch (InvalidGroup) {
            // Not a member identifier: the bundle never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [
            Membership::TABLE => ErasureEffect::Deleted,
            Attendance::TABLE => ErasureEffect::Deleted,
            Membership::TABLE.'.invited_by' => ErasureEffect::Pseudonymised,
            Attendance::TABLE.'.recorded_by' => ErasureEffect::Pseudonymised,
            Group::TABLE.'.created_by' => ErasureEffect::Pseudonymised,
            Meeting::TABLE.'.created_by' => ErasureEffect::Pseudonymised,
        ]);
    }
}
