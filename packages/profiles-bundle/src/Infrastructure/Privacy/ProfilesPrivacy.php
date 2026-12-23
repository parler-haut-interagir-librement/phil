<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Infrastructure\Privacy;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Exception\InvalidProfile;
use Phil\ProfilesBundle\Domain\Model\DisplayNameChange;
use Phil\ProfilesBundle\Domain\Model\Profile;
use Phil\ProfilesBundle\Domain\Model\ProfileField;

/**
 * The profiles' part of an access or erasure request, the data subject being the member: the export gives their
 * profile, their fields and the names they left; the erasure deletes all three. A subject that cannot be a member has
 * nothing here. Run twice, it reports the same.
 */
final readonly class ProfilesPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'profiles';

    public function __construct(
        private Profiles $profiles,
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
            $data = $this->profiles->export($subject->value);
        } catch (InvalidProfile) {
            return [];
        }

        return array_filter($data, static fn (?array $part): bool => null !== $part && [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->profiles->erase($subject->value);
        } catch (InvalidProfile) {
            // Not a member identifier: the bundle never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [
            Profile::TABLE => ErasureEffect::Deleted,
            ProfileField::TABLE => ErasureEffect::Deleted,
            DisplayNameChange::TABLE => ErasureEffect::Deleted,
        ]);
    }
}
