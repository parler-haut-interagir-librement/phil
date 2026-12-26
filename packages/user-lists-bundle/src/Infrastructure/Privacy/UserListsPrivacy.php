<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Infrastructure\Privacy;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\UserLists\Dbal\DbalUserListsStore;
use Phil\UserLists\Exception\UserListsExceptionInterface;
use Phil\UserLists\UserLists;
use Phil\UserListsBundle\Infrastructure\Doctrine\ListPresence;

/**
 * The lists' part of an access or erasure request of phil/privacy-bundle, the data subject being the member's
 * identifier.
 *
 * The export gives the lists the member keeps, with their members, and on how many lists of other members they are:
 * never which ones nor whose, since a list is its owner's. The erasure deletes the member's lists with their
 * members, and takes the member off everyone's lists; run again, it finds nothing more and reports the same.
 */
final readonly class UserListsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'user_lists';

    public function __construct(
        private UserLists $lists,
        private string $table = DbalUserListsStore::TABLE,
        private ?ListPresence $presence = null,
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
            $lists = $this->lists->exportOf($subject->value);
        } catch (UserListsExceptionInterface) {
            return [];
        }

        $elsewhere = $this->presence?->countOf($subject->value) ?? 0;

        return ([] === $lists ? [] : ['lists' => $lists]) + (0 === $elsewhere ? [] : ['on_lists_of_others' => $elsewhere]);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->lists->forgetMember($subject->value);
        } catch (UserListsExceptionInterface) {
            // No member can have this identifier: there is nothing of theirs to erase.
        }

        return ErasureReport::of(self::MODULE, [
            $this->table => ErasureEffect::Deleted,
            $this->table.'_member' => ErasureEffect::Deleted,
            $this->table.'_owner' => ErasureEffect::Deleted,
        ]);
    }
}
