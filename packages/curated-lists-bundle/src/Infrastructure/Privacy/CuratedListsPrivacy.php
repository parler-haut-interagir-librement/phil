<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Infrastructure\Privacy;

use Override;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;
use Phil\CuratedLists\Exception\CuratedListsExceptionInterface;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The curated lists' part of an access or erasure request of phil/privacy-bundle, the data subject being the member's
 * identifier.
 *
 * The export gives the lists the member owns, with their entries, the entries they added to the lists of others, without
 * a note someone else wrote, and the identifiers of the lists they curate as a collaborator and of those they are
 * invited to. The erasure deletes the member's lists with their entries, their place among the collaborators of others'
 * lists, the invitations made to them and every entry they added, and empties the notes they wrote on the entries of others,
 * so that nothing they wrote stays under another's name; run again, it finds nothing more and reports the same.
 */
final readonly class CuratedListsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'curated_lists';

    public function __construct(
        private CuratedLists $lists,
        private string $table = DbalCuratedListsStore::TABLE,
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
        $id = static fn (CuratedList $list): string => $list->id;

        try {
            $export = $this->lists->exportOf($subject->value) + [
                'collaborations' => array_map($id, $this->lists->listsCuratedBy($subject->value)),
                'invitations' => array_map($id, $this->lists->invitationsOf($subject->value)),
            ];
        } catch (CuratedListsExceptionInterface) {
            return [];
        }

        return array_filter($export, static fn (array $part): bool => [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->lists->forgetMember($subject->value);
        } catch (CuratedListsExceptionInterface) {
            // No member can have this identifier: there is nothing of theirs to erase.
        }

        return ErasureReport::of(self::MODULE, [
            $this->table => ErasureEffect::Deleted,
            $this->table.'_collaborator' => ErasureEffect::Deleted,
            $this->table.'_entry' => ErasureEffect::Deleted,
            $this->table.'_owner' => ErasureEffect::Deleted,
        ]);
    }
}
